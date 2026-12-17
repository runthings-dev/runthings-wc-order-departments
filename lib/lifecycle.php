<?php

namespace RunthingsWCOrderDepartments;

if (!defined('WPINC')) {
    exit;
}

class Lifecycle
{
    public static function activate(bool $network_wide): void
    {
        if ($network_wide || false !== get_option(Settings::OPTION_NAME)) {
            return;
        }

        // A store can have departments from an earlier version without a saved settings option.
        if (self::get_department_ids(1) !== []) {
            return;
        }

        add_option(Settings::OPTION_NAME, [
            'stock_notifications' => [
                'low_stock' => '1',
                'no_stock' => '1',
                'backorder' => '1',
            ],
        ]);
    }

    public static function uninstall(): void
    {
        if (is_multisite()) {
            return;
        }

        if (defined('RUNTHINGS_WC_ORDER_DEPARTMENTS_KEEP_DATA') && RUNTHINGS_WC_ORDER_DEPARTMENTS_KEEP_DATA === true) {
            return;
        }

        $settings = get_option(Settings::OPTION_NAME, []);
        if (!empty($settings['keep_data_on_uninstall'])) {
            return;
        }

        $department_ids = self::get_department_ids(0);
        if (is_wp_error($department_ids)) {
            return;
        }

        foreach ($department_ids as $department_id) {
            wp_delete_term($department_id, Taxonomy::NAME);
        }

        delete_option(Settings::OPTION_NAME);
    }

    /** @return int[]|\WP_Error */
    private static function get_department_ids(int $limit)
    {
        // The plugin's normal init callback may not have run during activation or deletion.
        if (!taxonomy_exists(Taxonomy::NAME)) {
            Taxonomy::register(Taxonomy::NAME);
        }

        return get_terms([
            'taxonomy' => Taxonomy::NAME,
            'hide_empty' => false,
            'fields' => 'ids',
            'number' => $limit,
        ]);
    }
}
