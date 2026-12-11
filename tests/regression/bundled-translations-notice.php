<?php
/**
 * Hub notice filters opt in only for the publishpress text domain and append this edition's screens.
 *
 * Usage: php tests/regression/bundled-translations-notice.php
 */

$root = dirname(__DIR__, 2);

function add_action()
{
}

function add_filter($hook, $callback, $priority = 10, $acceptedArgs = 1)
{
    $GLOBALS['planner_filters'][$hook][] = $callback;
}

function register_activation_hook()
{
}

function is_admin()
{
    return false;
}

function wp_doing_ajax()
{
    return false;
}

function wp_doing_cron()
{
    return false;
}

$wp_version = '6.7';

require $root . '/publishpress.php';

$enabledFilters = $GLOBALS['planner_filters']['publishpress_bundled_translations_hub_notice_enabled'] ?? [];
$screenFilters = $GLOBALS['planner_filters']['publishpress_bundled_translations_hub_notice_screens'] ?? [];

if (count($enabledFilters) !== 1 || count($screenFilters) !== 1) {
    fwrite(STDERR, "FAIL: expected one callback on each Hub notice filter\n");
    exit(1);
}

$enable = $enabledFilters[0];
$screensFor = $screenFilters[0];

$failures = [];

if ($enable(false, 'publishpress') !== true) {
    $failures[] = 'publishpress domain must enable the notice';
}

if ($enable(false, 'other-domain') !== false) {
    $failures[] = 'another domain must keep a false incoming value';
}

if ($enable(true, 'other-domain') !== true) {
    $failures[] = 'another domain must keep a true incoming value';
}

$incoming = ['other-plugin_page_settings'];
$unchanged = $screensFor($incoming, 'other-domain');
if ($unchanged !== $incoming) {
    $failures[] = 'another domain must get the incoming screen list unchanged';
}

if ($screensFor('not-a-list', 'other-domain') !== 'not-a-list') {
    $failures[] = 'another domain must get a non-array incoming value unchanged';
}

$appended = $screensFor($incoming, 'publishpress');
$expected = [
    'toplevel_page_pp-calendar',
    'planner_page_pp-calendar',
    'toplevel_page_pp-content-overview',
    'planner_page_pp-content-overview',
    'toplevel_page_pp-content-board',
    'planner_page_pp-content-board',
    'toplevel_page_pp-modules-settings',
    'planner_page_pp-modules-settings',
    'planner_page_pp-manage-roles',
    'planner_page_pp-editorial-metadata',
    'planner_page_pp-editorial-comments',
    'planner_page_publishpress_debug_log',
    'admin_page_pp-notif-log',
    'admin_page_pp-efmigration',
    'edit-psppnotif_workflow',
    'psppnotif_workflow',
];

if ($appended !== array_merge($incoming, $expected)) {
    $failures[] = 'publishpress screens must be appended to the incoming list';
}

$fromEmpty = $screensFor(null, 'publishpress');
if ($fromEmpty !== $expected) {
    $failures[] = 'a non-array incoming list must be replaced with this edition\'s screens only';
}

if ($failures !== []) {
    fwrite(STDERR, "FAIL:\n- " . implode("\n- ", $failures) . "\n");
    exit(1);
}

echo "PASS: Hub notice filters\n";
