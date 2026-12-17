<?php

namespace RunthingsWCOrderDepartments;

if (!defined('WPINC')) {
    die;
}

/**
 * Handles the plugin settings page and options
 */
class Settings
{
    public const OPTION_NAME = 'runthings_wc_order_departments_settings';

    public const DEFAULT_ADMIN_ORDER_NOTIFICATIONS = [
        'new_order' => '1',
        'cancelled_order' => '1',
        'failed_order' => '1',
    ];

    private string $option_group = 'runthings_wc_order_departments';

    private string $page_slug = 'runthings-wc-order-departments-settings';

    public function __construct()
    {
        add_action('admin_menu', [$this, 'add_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
    }

    /**
     * Add settings page to WordPress admin menu
     */
    public function add_settings_page(): void
    {
        add_options_page(
            __('Order Departments Settings', 'runthings-wc-order-departments'),
            __('Order Departments', 'runthings-wc-order-departments'),
            'manage_options',
            $this->page_slug,
            [$this, 'render_settings_page']
        );
    }

    /**
     * Register settings, sections, and fields
     */
    public function register_settings(): void
    {
        // Register the main settings option
        register_setting(
            $this->option_group,
            self::OPTION_NAME,
            [
                'type' => 'array',
                'sanitize_callback' => [$this, 'sanitize_settings'],
                'default' => $this->get_default_settings(),
            ]
        );

        add_settings_section(
            'admin_order_email_section',
            __('Admin Order Email Routing', 'runthings-wc-order-departments'),
            '__return_empty_string',
            $this->page_slug
        );

        add_settings_field(
            'admin_order_notifications',
            __('Route admin order emails to departments', 'runthings-wc-order-departments'),
            [$this, 'render_admin_order_notifications'],
            $this->page_slug,
            'admin_order_email_section'
        );

        // Add main settings section
        add_settings_section(
            'email_reply_to_section',
            __('Customer Email Reply-To Settings', 'runthings-wc-order-departments'),
            [$this, 'render_email_reply_to_section'],
            $this->page_slug
        );

        // Enable/disable checkbox
        add_settings_field(
            'enable_reply_to_override',
            __('Override Reply-To with Department Emails', 'runthings-wc-order-departments'),
            [$this, 'render_enable_checkbox'],
            $this->page_slug,
            'email_reply_to_section'
        );

        // Multi-department handling radio buttons
        add_settings_field(
            'multi_dept_mode',
            __('For Multi-Department Orders', 'runthings-wc-order-departments'),
            [$this, 'render_multi_dept_mode'],
            $this->page_slug,
            'email_reply_to_section'
        );

        add_settings_section(
            'stock_email_section',
            __('Stock Email Routing', 'runthings-wc-order-departments'),
            '__return_empty_string',
            $this->page_slug
        );

        add_settings_field(
            'stock_notifications',
            __('Route by Product Department', 'runthings-wc-order-departments'),
            [$this, 'render_stock_notification_field'],
            $this->page_slug,
            'stock_email_section'
        );

        add_settings_section(
            'uninstall_section',
            __('Uninstall', 'runthings-wc-order-departments'),
            '__return_empty_string',
            $this->page_slug
        );

        add_settings_field(
            'keep_data_on_uninstall',
            __('Plugin Data', 'runthings-wc-order-departments'),
            [$this, 'render_keep_data_on_uninstall'],
            $this->page_slug,
            'uninstall_section'
        );
    }

    /**
     * Get default settings
     */
    private function get_default_settings(): array
    {
        return [
            'admin_order_notifications' => self::DEFAULT_ADMIN_ORDER_NOTIFICATIONS,
            'enable_reply_to_override' => true,
            'multi_dept_mode' => 'use_all_emails',
            'keep_data_on_uninstall' => false,
        ];
    }

    /** @return array<string, string> */
    public function get_stock_notification_labels(): array
    {
        return [
            'low_stock' => __('Low stock', 'runthings-wc-order-departments'),
            'no_stock' => __('Out of stock', 'runthings-wc-order-departments'),
            'backorder' => __('Backorder', 'runthings-wc-order-departments'),
        ];
    }

    /**
     * Get current settings with defaults
     */
    public function get_settings(): array
    {
        $settings = get_option(self::OPTION_NAME, []);
        return wp_parse_args($settings, $this->get_default_settings());
    }

    public function get_url(): string
    {
        return admin_url('options-general.php?page=' . $this->page_slug);
    }

    public function has_stock_routing_choice(): bool
    {
        return array_key_exists('stock_notifications', $this->get_settings());
    }

    /**
     * Sanitize settings before saving
     * @param mixed $input
     */
    public function sanitize_settings($input): array
    {
        $sanitized = [];
        $saved = $this->get_settings();

        $admin_order_notifications = $input['admin_order_notifications'] ?? null;
        $sanitized['admin_order_notifications'] = $saved['admin_order_notifications'];
        if (is_array($admin_order_notifications)) {
            $sanitized['admin_order_notifications'] = $this->sanitize_notification_choices(
                $admin_order_notifications,
                array_keys(self::DEFAULT_ADMIN_ORDER_NOTIFICATIONS)
            );
        }

        // Enable checkbox
        $sanitized['enable_reply_to_override'] = !empty($input['enable_reply_to_override']);

        // Multi-department mode
        $valid_modes = ['use_all_emails', 'fallback_to_wc'];
        $multi_dept_mode = $input['multi_dept_mode'] ?? '';
        $sanitized['multi_dept_mode'] = in_array($multi_dept_mode, $valid_modes, true)
            ? $multi_dept_mode
            : 'use_all_emails';

        if (isset($input['stock_notifications'])) {
            $sanitized['stock_notifications'] = $this->sanitize_stock_notifications($input['stock_notifications']);
        } else {
            if (array_key_exists('stock_notifications', $saved)) {
                $sanitized['stock_notifications'] = $saved['stock_notifications'];
            }
        }

        $sanitized['keep_data_on_uninstall'] = !empty($input['keep_data_on_uninstall']);

        return $sanitized;
    }

    /**
     * @param mixed $input
     * @return array<string, string>
     */
    public function sanitize_stock_notifications($input): array
    {
        return $this->sanitize_notification_choices($input, array_keys($this->get_stock_notification_labels()));
    }

    /**
     * @param mixed $input
     * @param string[] $email_ids
     * @return array<string, string>
     */
    private function sanitize_notification_choices($input, array $email_ids): array
    {
        $notifications = [];
        foreach ($email_ids as $email_id) {
            if (($input[$email_id] ?? '') === '1') {
                $notifications[$email_id] = '1';
            }
        }

        return $notifications;
    }

    public function render_admin_order_notifications(): void
    {
        $enabled = $this->get_settings()['admin_order_notifications'];
        $labels = [
            'new_order' => __('New order', 'runthings-wc-order-departments'),
            'cancelled_order' => __('Cancelled order', 'runthings-wc-order-departments'),
            'failed_order' => __('Failed order', 'runthings-wc-order-departments'),
        ];
        ?>
        <fieldset aria-describedby="runthings-wc-od-admin-order-notifications-description">
            <legend class="screen-reader-text"><?php esc_html_e('Route admin order emails to departments', 'runthings-wc-order-departments'); ?></legend>
            <input type="hidden" name="<?php echo esc_attr(self::OPTION_NAME); ?>[admin_order_notifications][_present]" value="1" />
            <?php foreach ($labels as $email_id => $label) { ?>
                <label>
                    <input type="checkbox"
                           name="<?php echo esc_attr(self::OPTION_NAME . '[admin_order_notifications][' . $email_id . ']'); ?>"
                           value="1"
                           <?php checked(!empty($enabled[$email_id])); ?> />
                    <?php echo esc_html($label); ?>
                </label>
                <br>
            <?php } ?>
            <p class="description" id="runthings-wc-od-admin-order-notifications-description">
                <?php esc_html_e('Selected emails go to the order’s department addresses. Unchecked emails and emails for orders without a department address use the recipients in WooCommerce email settings.', 'runthings-wc-order-departments'); ?>
            </p>
        </fieldset>
        <?php
    }

    public function render_stock_notification_field(): void
    {
        if ($this->has_stock_routing_choice()) {
            $this->render_stock_notifications();
            return;
        }

        ?>
        <a href="<?php echo esc_url(StockRoutingReview::get_url()); ?>">
            <?php esc_html_e('Review stock alert settings', 'runthings-wc-order-departments'); ?>
        </a>
        <?php
    }

    public function render_stock_notifications(): void
    {
        $settings = $this->get_settings();
        ?>
        <fieldset aria-describedby="runthings-wc-od-stock-notifications-description">
            <legend class="screen-reader-text"><?php esc_html_e('Stock alerts to send to departments', 'runthings-wc-order-departments'); ?></legend>
            <input type="hidden" name="<?php echo esc_attr(self::OPTION_NAME); ?>[stock_notifications][_present]" value="1" />
            <?php foreach ($this->get_stock_notification_labels() as $email_id => $label) { ?>
                <label>
                    <input type="checkbox"
                           name="<?php echo esc_attr(self::OPTION_NAME . '[stock_notifications][' . $email_id . ']'); ?>"
                           value="1"
                           <?php checked(!empty($settings['stock_notifications'][$email_id])); ?> />
                    <?php echo esc_html($label); ?>
                </label>
                <br>
            <?php } ?>
            <p class="description" id="runthings-wc-od-stock-notifications-description">
                <?php esc_html_e('Selected alerts go to the email addresses of departments that match the product. Alerts you leave unchecked, or alerts with no matching department address, go to the recipients in your WooCommerce inventory settings.', 'runthings-wc-order-departments'); ?>
            </p>
        </fieldset>
        <?php
    }

    public function render_keep_data_on_uninstall(): void
    {
        $settings = $this->get_settings();
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr(self::OPTION_NAME); ?>[keep_data_on_uninstall]"
                   value="1"
                   <?php checked($settings['keep_data_on_uninstall']); ?> />
            <?php esc_html_e('Keep plugin data when deleting the plugin', 'runthings-wc-order-departments'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('Retain settings, departments, and order assignments for a future reinstall.', 'runthings-wc-order-departments'); ?>
        </p>
        <?php
    }

    /**
     * Render the main settings page
     */
    public function render_settings_page(): void
    {
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form method="post" action="options.php">
                <?php
                settings_fields($this->option_group);
                do_settings_sections($this->page_slug);
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    /**
     * Render the email reply-to section description
     */
    public function render_email_reply_to_section(): void
    {
        $wc_settings_url = admin_url('admin.php?page=wc-settings&tab=email');
        echo '<p>' . sprintf(
            /* translators: %s: Link to WooCommerce email settings */
            esc_html__('Configure how customer email replies are routed based on order departments. When disabled, emails use the %s.', 'runthings-wc-order-departments'),
            '<a href="' . esc_url($wc_settings_url) . '">' . esc_html__('WooCommerce email settings', 'runthings-wc-order-departments') . '</a>'
        ) . '</p>';
    }

    /**
     * Render the enable checkbox
     */
    public function render_enable_checkbox(): void
    {
        $settings = $this->get_settings();
        $checked = $settings['enable_reply_to_override'];
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr(self::OPTION_NAME); ?>[enable_reply_to_override]"
                   value="1"
                   <?php checked($checked); ?> />
            <?php esc_html_e('Override reply-to with department email addresses', 'runthings-wc-order-departments'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('When enabled, customer emails will use department email addresses in the reply-to field instead of the default WooCommerce setting.', 'runthings-wc-order-departments'); ?>
        </p>
        <?php
    }

    /**
     * Render the multi-department mode radio buttons
     */
    public function render_multi_dept_mode(): void
    {
        $settings = $this->get_settings();
        $current_mode = $settings['multi_dept_mode'];
        $wc_settings_url = admin_url('admin.php?page=wc-settings&tab=email');
        ?>
        <fieldset id="multi-dept-mode-fieldset">
            <legend class="screen-reader-text"><?php esc_html_e('Multi-Department Mode', 'runthings-wc-order-departments'); ?></legend>

            <label>
                <input type="radio"
                       name="<?php echo esc_attr(self::OPTION_NAME); ?>[multi_dept_mode]"
                       value="use_all_emails"
                       <?php checked($current_mode, 'use_all_emails'); ?> />
                <?php esc_html_e('Use all department emails', 'runthings-wc-order-departments'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Add all unique department email addresses to the reply-to field. All departments will receive customer replies and need to coordinate who responds.', 'runthings-wc-order-departments'); ?>
            </p>
            <br>

            <label>
                <input type="radio"
                       name="<?php echo esc_attr(self::OPTION_NAME); ?>[multi_dept_mode]"
                       value="fallback_to_wc"
                       <?php checked($current_mode, 'fallback_to_wc'); ?> />
                <?php esc_html_e('Skip override - fall back to WooCommerce default', 'runthings-wc-order-departments'); ?>
            </label>
            <p class="description">
                <?php
                printf(
                    /* translators: %s: Link to WooCommerce email settings */
                    esc_html__('Use the default reply-to address from %s instead of department emails when multiple unique email addresses are involved.', 'runthings-wc-order-departments'),
                    '<a href="' . esc_url($wc_settings_url) . '">' . esc_html__('WooCommerce email settings', 'runthings-wc-order-departments') . '</a>'
                );
                ?>
            </p>
        </fieldset>
        <p class="description" id="multi-dept-note">
            <strong><?php esc_html_e('Note:', 'runthings-wc-order-departments'); ?></strong>
            <?php esc_html_e('Multi-department is determined by the number of unique email addresses, not the number of departments. If multiple departments share the same email address, they are treated as a single department.', 'runthings-wc-order-departments'); ?>
        </p>
        <?php
    }

    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts(string $hook): void
    {
        // Only load on our settings page
        if ($hook !== 'settings_page_' . $this->page_slug) {
            return;
        }

        wp_enqueue_script(
            'runthings-wc-order-departments-settings',
            RUNTHINGS_WC_ORDER_DEPARTMENTS_URL . 'assets/js/settings.js',
            ['jquery'],
            RUNTHINGS_WC_ORDER_DEPARTMENTS_VERSION,
            true
        );
    }
}
