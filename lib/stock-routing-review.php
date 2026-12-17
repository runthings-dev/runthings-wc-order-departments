<?php

namespace RunthingsWCOrderDepartments;

if (!defined('WPINC')) {
    exit;
}

class StockRoutingReview
{
    private const PAGE_SLUG = 'runthings-wc-order-departments-stock-routing';
    private const SAVE_ACTION = 'runthings_wc_od_save_stock_routing';
    private const DISMISS_ACTION = 'runthings_wc_od_dismiss_stock_routing_notice';
    private const DISMISSED_META = 'runthings_wc_od_stock_routing_notice_dismissed';

    private Settings $settings;

    public function __construct(Settings $settings)
    {
        $this->settings = $settings;

        add_action('admin_menu', [$this, 'register_page']);
        add_action('admin_notices', [$this, 'render_notice']);
        add_action('admin_post_' . self::SAVE_ACTION, [$this, 'save_choice']);
        add_action('admin_post_' . self::DISMISS_ACTION, [$this, 'dismiss_notice']);
    }

    public static function get_url(): string
    {
        return admin_url('options-general.php?page=' . self::PAGE_SLUG);
    }

    public function register_page(): void
    {
        if ($this->settings->has_stock_routing_choice()) {
            return;
        }

        add_options_page(
            __('Review Stock Level Alerts', 'runthings-wc-order-departments'),
            __('Review Stock Level Alerts', 'runthings-wc-order-departments'),
            'manage_options',
            self::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    public function render_notice(): void
    {
        if (!current_user_can('manage_options') || $this->settings->has_stock_routing_choice()
            || get_user_meta(get_current_user_id(), self::DISMISSED_META, true)) {
            return;
        }

        $screen = get_current_screen();
        if ($screen && $screen->id === 'settings_page_' . self::PAGE_SLUG) {
            return;
        }

        ?>
        <div class="notice notice-info is-dismissible">
            <p><strong><?php esc_html_e('Who should get stock level alerts?', 'runthings-wc-order-departments'); ?></strong></p>
            <p><?php esc_html_e('Order Departments can now send stock alerts directly to the departments responsible for each product. Your existing site-wide WooCommerce settings remain in effect unless you choose to switch.', 'runthings-wc-order-departments'); ?></p>
            <p>
                <a class="button" href="<?php echo esc_url(self::get_url()); ?>"><?php esc_html_e('Review my options', 'runthings-wc-order-departments'); ?></a>
            </p>
            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::DISMISS_ACTION); ?>" />
                <?php wp_nonce_field(self::DISMISS_ACTION); ?>
                <button type="submit" class="notice-dismiss">
                    <span class="screen-reader-text"><?php esc_html_e('Dismiss this stock alert notice.', 'runthings-wc-order-departments'); ?></span>
                </button>
            </form>
        </div>
        <?php
    }

    public function render_page(): void
    {
        $stock_recipients = array_filter(array_map('trim', explode(',', (string) get_option('woocommerce_stock_email_recipient', ''))));
        $show_selection_error = isset($_GET['select_alerts']);

        ?>
        <div class="wrap" style="max-width: 760px;">
            <h1><?php esc_html_e('Order Departments', 'runthings-wc-order-departments'); ?></h1>
            <div class="card" style="max-width: 100%; padding: 20px 24px;">
                <h2 style="margin: 0 0 10px;"><?php esc_html_e('New in this update: stock level alerts by department', 'runthings-wc-order-departments'); ?></h2>
                <p><?php esc_html_e('You can now send low stock, out of stock and backorder alerts directly to the teams that manage each product.', 'runthings-wc-order-departments'); ?></p>
                <?php if ($stock_recipients) { ?>
                    <p><?php esc_html_e('WooCommerce currently sends alerts for all products to the addresses listed below:', 'runthings-wc-order-departments'); ?></p>
                    <ul style="overflow-wrap: anywhere; margin-bottom: 0;">
                        <?php foreach ($stock_recipients as $recipient) { ?>
                            <li><code><?php echo esc_html($recipient); ?></code></li>
                        <?php } ?>
                    </ul>
                <?php } else { ?>
                    <p><?php esc_html_e('WooCommerce has no stock alert recipients listed in its inventory settings.', 'runthings-wc-order-departments'); ?></p>
                <?php } ?>
            </div>

            <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
                <input type="hidden" name="action" value="<?php echo esc_attr(self::SAVE_ACTION); ?>" />
                <?php wp_nonce_field(self::SAVE_ACTION); ?>

                <section style="margin: 28px 0;">
                    <h2><?php esc_html_e('Keep your current setup', 'runthings-wc-order-departments'); ?></h2>
                    <p><?php esc_html_e('If one team handles stock across the store, you can keep sending all alerts to the same place.', 'runthings-wc-order-departments'); ?></p>
                    <p style="margin: 18px 0 0;">
                        <button class="button button-secondary" type="submit" name="routing_choice" value="keep"><?php esc_html_e('Keep my current stock alert settings', 'runthings-wc-order-departments'); ?></button>
                    </p>
                </section>

                <hr />

                <section style="margin: 28px 0;">
                    <h2><?php esc_html_e('Send stock alerts to departments', 'runthings-wc-order-departments'); ?></h2>
                    <p><?php esc_html_e('Each department will receive alerts for the products it manages.', 'runthings-wc-order-departments'); ?></p>
                    <?php if ($show_selection_error) { ?>
                        <div class="notice notice-error inline">
                            <p><?php esc_html_e('Select at least one alert to send to departments.', 'runthings-wc-order-departments'); ?></p>
                        </div>
                    <?php } ?>
                    <fieldset style="display: flex; flex-wrap: wrap; gap: 16px 24px; margin: 18px 0 22px;">
                        <legend class="screen-reader-text"><?php esc_html_e('Stock alerts to send to departments', 'runthings-wc-order-departments'); ?></legend>
                        <?php foreach ($this->settings->get_stock_notification_labels() as $email_id => $label) { ?>
                            <label>
                                <input type="checkbox"
                                       name="<?php echo esc_attr(Settings::OPTION_NAME . '[stock_notifications][' . $email_id . ']'); ?>"
                                       value="1"
                                       <?php checked(!$show_selection_error); ?> />
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php } ?>
                    </fieldset>
                    <button class="button button-primary" type="submit" name="routing_choice" value="route"><?php esc_html_e('Send selected alerts to departments', 'runthings-wc-order-departments'); ?></button>
                </section>
            </form>
            <p class="description"><?php esc_html_e('You can change your choice later in Settings → Order Departments.', 'runthings-wc-order-departments'); ?></p>
        </div>
        <?php
    }

    public function save_choice(): void
    {
        $this->authorize_action(self::SAVE_ACTION);

        $choice = isset($_POST['routing_choice']) ? wp_unslash($_POST['routing_choice']) : '';
        if (!$this->settings->has_stock_routing_choice() && in_array($choice, ['keep', 'route'], true)) {
            $notifications = [];
            if ($choice === 'route') {
                $input = wp_unslash($_POST[Settings::OPTION_NAME]['stock_notifications'] ?? []);
                $notifications = $this->settings->sanitize_stock_notifications($input);
                if (empty($notifications)) {
                    wp_safe_redirect(add_query_arg('select_alerts', '1', self::get_url()));
                    exit;
                }
            }

            $settings = $this->settings->get_settings();
            $settings['stock_notifications'] = $notifications;
            update_option(Settings::OPTION_NAME, $settings);
        }

        wp_safe_redirect($this->settings->get_url());
        exit;
    }

    public function dismiss_notice(): void
    {
        $this->authorize_action(self::DISMISS_ACTION);
        update_user_meta(get_current_user_id(), self::DISMISSED_META, '1');

        wp_safe_redirect(wp_get_referer() ?: admin_url());
        exit;
    }

    private function authorize_action(string $action): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to manage these settings.', 'runthings-wc-order-departments'), '', ['response' => 403]);
        }

        check_admin_referer($action);
    }
}
