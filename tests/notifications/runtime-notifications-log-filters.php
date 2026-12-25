<?php
/**
 * WordPress runtime coverage for Notifications Log status filtering.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-notifications-log-filters.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\NotificationsLog\NotificationsLogHandler;
use PublishPress\NotificationsLog\NotificationsLogTable;

function psppno_runtime_log_filter_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

class PSPPNO_Runtime_Notifications_Log_Table extends NotificationsLogTable
{
    public function render_top_filters()
    {
        ob_start();
        $this->extra_tablenav('top');

        return ob_get_clean();
    }
}

$_GET['status'] = 'error';
$table = new PSPPNO_Runtime_Notifications_Log_Table(
    new NotificationsLogHandler()
);
$filters = $table->render_top_filters();

psppno_runtime_log_filter_assert(
    false !== strpos($filters, 'class="filter-statuses" name="status"'),
    'The Notifications Log did not render its Status dropdown.'
);
psppno_runtime_log_filter_assert(
    1 === preg_match(
        "/<option\\s+selected=(['\"])selected\\1\\s+value=\"error\"/",
        $filters
    ),
    'The runtime Status dropdown did not retain the current filter.'
);
psppno_runtime_log_filter_assert(
    ['all', 'success', 'skipped', 'scheduled', 'error']
    === array_keys(NotificationsLogTable::get_status_filter_options()),
    'The runtime Status dropdown did not retain every former status view.'
);
psppno_runtime_log_filter_assert(
    'all' === NotificationsLogTable::sanitize_status_filter('not-valid'),
    'The runtime status sanitizer did not fail safely.'
);

unset($_GET['status']);

echo "Notifications Log filter runtime tests passed.\n";
