<?php
/**
 * WordPress runtime coverage for Notifications Log datepicker assets.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-notifications-log-datepicker.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

function psppno_runtime_log_datepicker_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

global $publishpress;

if (! function_exists('set_current_screen')) {
    require_once ABSPATH . 'wp-admin/includes/screen.php';
}
set_current_screen('psppnotif_workflow_page_pp-notif-log');

$module = $publishpress->notifications_log;
$module->enqueueAdminScripts();

psppno_runtime_log_datepicker_assert(
    wp_script_is('jquery-ui-datepicker', 'enqueued'),
    'The jQuery UI datepicker script was not enqueued.'
);
psppno_runtime_log_datepicker_assert(
    wp_style_is('publishpress-jquery-ui-datepicker', 'enqueued'),
    'The datepicker structural stylesheet was not enqueued.'
);
psppno_runtime_log_datepicker_assert(
    wp_style_is('publishpress-jquery-ui-theme', 'enqueued'),
    'The datepicker theme stylesheet was not enqueued.'
);

$theme = wp_styles()->registered['publishpress-jquery-ui-theme'];
psppno_runtime_log_datepicker_assert(
    false !== strpos($theme->src, 'common/css/jquery.ui.theme.css'),
    'The datepicker theme handle points to the wrong stylesheet.'
);
psppno_runtime_log_datepicker_assert(
    in_array(
        'publishpress-jquery-ui-datepicker',
        $theme->deps,
        true
    ),
    'The datepicker theme does not depend on its structural stylesheet.'
);

$localizedData = wp_scripts()->get_data('publishpress-notifications-log', 'data');
psppno_runtime_log_datepicker_assert(
    is_string($localizedData) && false !== strpos($localizedData, 'All Notifications'),
    'The workflow filter does not use the All Notifications label.'
);
psppno_runtime_log_datepicker_assert(
    false === strpos($localizedData, 'All Workflows'),
    'The obsolete All Workflows label is still localized.'
);

echo "Notifications Log datepicker runtime tests passed.\n";
