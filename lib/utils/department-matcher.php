<?php

namespace RunthingsWCOrderDepartments\Utils;

if (!defined('WPINC')) {
    die;
}

/**
 * Matches products and orders to departments using product and category rules.
 */
class DepartmentMatcher
{
    private string $taxonomy;

    private string $meta_prefix = 'runthings_wc_od_';

    public function __construct(string $taxonomy = 'order_department')
    {
        $this->taxonomy = $taxonomy;
    }

    /**
     * Get all departments with their metadata
     *
     * @return array<int, array{id: int, name: string, slug: string, emails: string[], categories: array, products: array}>
     */
    public function get_all_departments(): array
    {
        $departments_data = [];
        
        $departments = get_terms([
            'taxonomy' => $this->taxonomy,
            'hide_empty' => false,
        ]);
        
        if (empty($departments) || is_wp_error($departments)) {
            return $departments_data;
        }
        
        foreach ($departments as $department) {
            $emails_raw = get_term_meta($department->term_id, $this->meta_prefix . 'department_emails', true);
            $categories = get_term_meta($department->term_id, $this->meta_prefix . 'department_categories', true);
            $products = get_term_meta($department->term_id, $this->meta_prefix . 'selected_products', true);
            
            // Process email addresses - ensure no newlines or extra whitespace
            $emails = [];
            if (!empty($emails_raw)) {
                $emails_raw = str_replace(["\r\n", "\r", "\n"], ';', $emails_raw);
                $emails_array = explode(';', $emails_raw);
                
                // Trim and filter each email address
                foreach ($emails_array as $email) {
                    $email = trim($email);
                    if (!empty($email)) {
                        $emails[] = $email;
                    }
                }
            }
            
            // Ensure categories and products are arrays
            $categories = is_array($categories) ? $categories : [];
            $products = is_array($products) ? $products : [];
            
            // Add to our data structure if department has routing criteria (either products or categories)
            if (!empty($categories) || !empty($products)) {
                $departments_data[] = [
                    'id' => $department->term_id,
                    'name' => $department->name,
                    'slug' => $department->slug,
                    'emails' => $emails,
                    'categories' => $categories,
                    'products' => $products,
                ];
            }
        }
        
        return $departments_data;
    }

    /**
     * Get product data from an order
     *
     * @param \WC_Order $order
     * @return array{product_ids: int[], category_ids: int[]}
     */
    public function get_order_product_data(\WC_Order $order): array
    {
        $product_data = [
            'product_ids' => [],
            'category_ids' => [],
        ];
        
        // Loop through order items
        foreach ($order->get_items() as $item) {
            // Make sure we're working with a product item
            if (!($item instanceof \WC_Order_Item_Product)) {
                continue;
            }
            
            // Get the product ID from the item
            $product_id = $item->get_product_id();
            
            // Add product ID
            $product_data['product_ids'][] = $product_id;
            
            // Get product categories
            $product_data['category_ids'] = array_merge(
                $product_data['category_ids'],
                $this->get_product_category_ids($product_id)
            );
        }
        
        // Remove duplicates
        $product_data['product_ids'] = array_unique($product_data['product_ids']);
        $product_data['category_ids'] = array_unique($product_data['category_ids']);
        
        return $product_data;
    }

    /** @return int[] */
    private function get_product_category_ids(int $product_id): array
    {
        $categories = get_the_terms($product_id, 'product_cat');
        if (empty($categories) || is_wp_error($categories)) {
            return [];
        }

        return wp_list_pluck($categories, 'term_id');
    }

    /**
     * Check if an order should be routed to a department
     *
     * @param array $department Department data
     * @param array{product_ids: int[], category_ids: int[]} $product_data
     * @return bool Whether the order should be routed to this department
     */
    public function should_route_to_department(array $department, array $product_data): bool
    {
        // Check if any product in the order is directly assigned to the department
        if (!empty($department['products']) && !empty($product_data['product_ids'])) {
            $matching_products = array_intersect($department['products'], $product_data['product_ids']);
            if (!empty($matching_products)) {
                return true;
            }
        }
        
        // Check if any product category in the order is assigned to the department
        if (!empty($department['categories']) && !empty($product_data['category_ids'])) {
            $matching_categories = array_intersect($department['categories'], $product_data['category_ids']);
            if (!empty($matching_categories)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Get all matching departments for an order
     *
     * @param \WC_Order $order Order object
     * @return array<int, array{id: int, name: string, slug: string, emails: string[], categories: array, products: array}>
     */
    public function get_matching_departments(\WC_Order $order): array
    {
        $departments = $this->get_all_departments();
        
        if (empty($departments)) {
            return [];
        }
        
        return $this->match_product_data($departments, $this->get_order_product_data($order));
    }

    private function match_product_data(array $departments, array $product_data): array
    {
        $matching_departments = [];
        
        foreach ($departments as $department) {
            if ($this->should_route_to_department($department, $product_data)) {
                $matching_departments[] = $department;
            }
        }
        
        return $matching_departments;
    }

    /**
     * Get unique department email addresses for an order
     *
     * @param \WC_Order $order Order object
     * @return string[] Clean, unique email addresses
     */
    public function get_unique_department_emails(\WC_Order $order): array
    {
        return $this->get_emails_for_departments($this->get_matching_departments($order));
    }

    /** @return string[] */
    public function get_unique_product_department_emails(\WC_Product $product): array
    {
        $departments = $this->get_all_departments();
        if (empty($departments)) {
            return [];
        }

        // Department rules use the parent product for variations, as order items do.
        $product_id = $product->get_parent_id() ?: $product->get_id();
        $product_data = [
            'product_ids' => [$product_id],
            'category_ids' => $this->get_product_category_ids($product_id),
        ];

        return $this->get_emails_for_departments($this->match_product_data($departments, $product_data));
    }

    /**
     * @param array<int, array{emails: string[]}> $matching_departments
     * @return string[]
     */
    private function get_emails_for_departments(array $matching_departments): array
    {
        // Collect emails from all matching departments
        $destination_emails = [];

        foreach ($matching_departments as $department) {
            if (!empty($department['emails'])) {
                $destination_emails = array_merge($destination_emails, $department['emails']);
            }
        }

        // Clean emails: trim whitespace, remove newlines, validate and filter
        $clean_emails = [];
        foreach ($destination_emails as $email) {
            $clean_email = trim(str_replace(["\r", "\n", "\t"], '', $email));
            if (!empty($clean_email) && filter_var($clean_email, FILTER_VALIDATE_EMAIL)) {
                $clean_emails[] = $clean_email;
            }
        }

        // Remove duplicates and return
        return array_unique($clean_emails);
    }

    /**
     * Get department term IDs for an order
     *
     * @param \WC_Order $order Order object
     * @return int[] Department term IDs
     */
    public function get_department_term_ids(\WC_Order $order): array
    {
        $matching_departments = $this->get_matching_departments($order);
        
        $term_ids = [];
        foreach ($matching_departments as $department) {
            $term_ids[] = $department['id'];
        }
        
        return $term_ids;
    }
}
