<?php

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

require_once __DIR__ . '/lib/settings.php';
require_once __DIR__ . '/lib/taxonomy.php';
require_once __DIR__ . '/lib/lifecycle.php';

\RunthingsWCOrderDepartments\Lifecycle::uninstall();
