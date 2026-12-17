<?php

namespace RunthingsWCOrderDepartments\Email;

use RunthingsWCOrderDepartments\Settings;
use RunthingsWCOrderDepartments\Utils\DepartmentMatcher;

if (!defined('WPINC')) {
    die;
}

/**
 * Routes admin order and stock emails to matching departments.
 */
class AdminEmailInterceptor
{
    private DepartmentMatcher $department_matcher;

    /**
     * Admin email IDs that carry an order.
     * @var string[]
     */
    private array $admin_email_ids = [
        'new_order',
        'cancelled_order',
        'failed_order',
    ];

    public function __construct(DepartmentMatcher $department_matcher, ?Settings $settings = null)
    {
        $this->department_matcher = $department_matcher;

        // Apply filters to allow customization of email ID arrays
        $this->admin_email_ids = apply_filters('runthings_wc_order_departments_admin_email_ids', $this->admin_email_ids);

        // Hook into WooCommerce email recipient filters for admin notifications
        foreach ($this->admin_email_ids as $email_id) {
            add_filter("woocommerce_email_recipient_{$email_id}", [$this, 'modify_admin_email_recipient'], 10, 2);
        }

        if ($settings) {
            $enabled_stock_notifications = $settings->get_settings()['stock_notifications'] ?? [];
            $stock_handlers = [
                'low_stock' => 'modify_stock_email_recipient',
                'no_stock' => 'modify_stock_email_recipient',
                'backorder' => 'modify_backorder_email_recipient',
            ];

            foreach ($stock_handlers as $email_id => $handler) {
                if (!empty($enabled_stock_notifications[$email_id])) {
                    add_filter("woocommerce_email_recipient_{$email_id}", [$this, $handler], 10, 2);
                }
            }
        }
    }
    
    /**
     * Modify admin email recipients based on order department
     *
     * @param string|string[]|false $recipient Default recipient email(s)
     * @param mixed $order The email's order or other payload
     * @return string|string[]|false Modified recipient email(s)
     */
    public function modify_admin_email_recipient($recipient, $order)
    {
        // Make sure we have a valid order
        if (!$order instanceof \WC_Order) {
            return $recipient;
        }

        // Get unique department email addresses
        $unique_emails = $this->department_matcher->get_unique_department_emails($order);

        // If department emails were found, use them instead (format as CSV for admin emails)
        if (!empty($unique_emails)) {
            return implode(', ', $unique_emails);
        }

        // Otherwise return the original recipient
        return $recipient;
    }

    /**
     * @param string|string[]|false $recipient
     * @param mixed $product
     * @return string|string[]|false
     */
    public function modify_stock_email_recipient($recipient, $product)
    {
        if (!$product instanceof \WC_Product) {
            return $recipient;
        }

        $department_emails = $this->department_matcher->get_unique_product_department_emails($product);
        if (empty($department_emails)) {
            return $recipient;
        }

        return implode(', ', $department_emails);
    }

    /**
     * @param string|string[]|false $recipient
     * @param array{product?: \WC_Product, quantity?: int, order_id?: int} $args
     * @return string|string[]|false
     */
    public function modify_backorder_email_recipient($recipient, $args)
    {
        return $this->modify_stock_email_recipient($recipient, $args['product'] ?? null);
    }
}
