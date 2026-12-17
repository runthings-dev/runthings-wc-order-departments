<?php

/*
 * Plugin Name: Order Departments for WooCommerce
 * Plugin URI: https://runthings.dev/wordpress-plugins/runthings-wc-order-departments/
 * Description: Split WooCommerce orders by departments, with AutomateWoo support
 * Version: 1.2.0
 * Author: runthingsdev
 * Author URI: https://runthings.dev/
 * Requires at least: 6.3
 * Tested up to: 7.2
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.2
 * Text Domain: runthings-wc-order-departments
 * Domain Path: /languages
 * License: GPLv3 or later
 * License URI: http://www.gnu.org/licenses/gpl-3.0.html
*/
/*
Copyright 2025 Matthew Harris

This program is free software; you can redistribute it and/or modify
it under the terms of the GNU General Public License, version 2, as
published by the Free Software Foundation.

This program is distributed in the hope that it will be useful,
but WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
GNU General Public License for more details.

You should have received a copy of the GNU General Public License
along with this program; if not, write to the Free Software
Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
*/

namespace RunthingsWCOrderDepartments;

if (!defined('WPINC')) {
    die;
}

define('RUNTHINGS_WC_ORDER_DEPARTMENTS_VERSION', '1.2.0');
define('RUNTHINGS_WC_ORDER_DEPARTMENTS_URL', plugin_dir_url(__FILE__));
define('RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR', plugin_dir_path(__FILE__));

require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/taxonomy.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/utils/department-matcher.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/email-interceptor.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/order-department-assigner.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/order-list-admin.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/automatewoo-integration.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/settings.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/stock-routing-review.php';
require_once RUNTHINGS_WC_ORDER_DEPARTMENTS_DIR . 'lib/lifecycle.php';

class RunthingsWCOrderDepartments
{
    public string $taxonomy = Taxonomy::NAME;

    private Settings $settings;

    public function __construct()
    {
        // Declare HPOS compatibility
        add_action('before_woocommerce_init', [$this, 'declare_hpos_compatibility']);

        new OrderListAdmin($this->taxonomy);

        // Initialize settings first
        $this->settings = new Settings();
        add_filter('plugin_action_links_' . plugin_basename(__FILE__), [$this, 'add_settings_link']);
        new StockRoutingReview($this->settings);

        // Initialize other components, passing settings where needed
        new Taxonomy($this->taxonomy);
        new EmailInterceptor($this->taxonomy, $this->settings);
        new OrderDepartmentAssigner($this->taxonomy);
        new AutomateWooIntegration();
    }

    public function add_settings_link(array $links): array
    {
        if (!current_user_can('manage_options')) {
            return $links;
        }

        $settings_link = sprintf(
            '<a href="%s">%s</a>',
            esc_url($this->settings->get_url()),
            esc_html__('Settings', 'runthings-wc-order-departments')
        );

        array_unshift($links, $settings_link);
        return $links;
    }

    public function declare_hpos_compatibility(): void
    {
        if (class_exists('\Automattic\WooCommerce\Utilities\FeaturesUtil')) {
            \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, true);
        }
    }
}

// Initialize
register_activation_hook(__FILE__, [Lifecycle::class, 'activate']);
new RunthingsWCOrderDepartments();
