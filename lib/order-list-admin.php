<?php

namespace RunthingsWCOrderDepartments;

class OrderListAdmin
{
    private string $taxonomy;

    public function __construct(string $taxonomy)
    {
        $this->taxonomy = $taxonomy;

        add_action('admin_init', [$this, 'setup_order_filters']);
        add_action('admin_menu', [$this, 'add_department_quick_access_menus']);
        add_action('admin_menu', [$this, 'add_departments_management_menu'], 99);
    }

    public function setup_order_filters(): void
    {
        if ($this->is_hpos_enabled()) {
            // HPOS orders page
            add_action('woocommerce_order_list_table_restrict_manage_orders', [$this, 'add_hpos_filter_dropdown']);
            add_filter('woocommerce_order_list_table_prepare_items_query_args', [$this, 'filter_hpos_orders_by_department']);
        } else {
            // Classic post-based orders page
            add_action('restrict_manage_posts', [$this, 'add_admin_filter_dropdown']);
        }
    }

    private function is_hpos_enabled(): bool
    {
        // Check if WooCommerce is loaded and HPOS classes exist
        if (!class_exists('Automattic\WooCommerce\Utilities\OrderUtil')) {
            return false;
        }

        // Check if HPOS is actually enabled
        return \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
    }

    public function add_admin_filter_dropdown(string $post_type): void
    {
        if ($post_type !== 'shop_order') {
            return;
        }

        $this->render_department_dropdown();
    }

    public function add_hpos_filter_dropdown(): void
    {
        $this->render_department_dropdown();
    }

    private function render_department_dropdown(): void
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is for admin filtering, not form submission
        $selected = isset($_GET[$this->taxonomy]) ? sanitize_text_field(wp_unslash($_GET[$this->taxonomy])) : '';

        wp_dropdown_categories([
            'show_option_all' => 'All Departments',
            'taxonomy' => $this->taxonomy,
            'name' => $this->taxonomy,
            'orderby' => 'name',
            'selected' => $selected,
            'hierarchical' => false,
            'depth' => 1,
            'show_count' => false,
            'hide_empty' => false,
            'value_field' => 'slug', // use slug so wp built in taxonomy filter works with it
        ]);
    }

    public function filter_hpos_orders_by_department(array $query_args): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is for admin filtering, not form submission
        if (isset($_GET[$this->taxonomy]) && !empty($_GET[$this->taxonomy])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This is for admin filtering, not form submission
            $department_slug = sanitize_text_field(wp_unslash($_GET[$this->taxonomy]));

            // Get the term by slug
            $term = get_term_by('slug', $department_slug, $this->taxonomy);
            if ($term && !is_wp_error($term)) {
                // Get order IDs that have this department taxonomy term
                $order_ids = get_objects_in_term($term->term_id, $this->taxonomy);

                if (!empty($order_ids)) {
                    // For HPOS queries, use 'id' instead of 'post__in'
                    $query_args['id'] = $order_ids;
                } else {
                    // No orders found with this department, return empty result
                    $query_args['id'] = [0]; // This will return no results
                }
            }
        }

        return $query_args;
    }

    public function add_department_quick_access_menus(): void
    {
        // Get all departments
        $departments = get_terms([
            'taxonomy' => $this->taxonomy,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC',
        ]);

        if (is_wp_error($departments) || empty($departments)) {
            return;
        }

        // Determine the correct URL based on HPOS status
        $base_url = $this->is_hpos_enabled()
            ? 'admin.php?page=wc-orders&'
            : 'edit.php?post_type=shop_order&';

        // Loop through each department and add a submenu link
        foreach ($departments as $department) {
            add_submenu_page(
                'woocommerce', // Parent slug
                'Orders - ' . $department->name, // Page title
                'Orders - ' . $department->name, // Menu title
                'manage_woocommerce', // Capability
                $base_url . $this->taxonomy . '=' . $department->slug, // URL with filter
                null // Callback function (null because we're just linking)
            );
        }
    }

    public function add_departments_management_menu(): void
    {
        add_submenu_page(
            'woocommerce',
            'Order Departments',
            'Order Departments',
            'manage_woocommerce',
            'edit-tags.php?taxonomy='.$this->taxonomy.'&post_type=shop_order'
        );
    }
}
