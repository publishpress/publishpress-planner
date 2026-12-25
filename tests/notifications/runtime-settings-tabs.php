<?php
/**
 * WordPress runtime coverage for the Notifications Settings tabs.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-settings-tabs.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

function psppno_runtime_settings_tabs_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function psppno_runtime_render_settings_tab($tab)
{
    global $publishpress;

    $_GET['page'] = 'pp-modules-settings';
    $_GET['settings_module'] = 'pp-notifications-settings';
    $_GET['tab'] = $tab;

    ob_start();
    $publishpress->notifications->print_configure_view();
    return ob_get_clean();
}

global $publishpress;

wp_set_current_user(1);

if (! function_exists('set_current_screen')) {
    require_once ABSPATH . 'wp-admin/includes/screen.php';
}

set_current_screen(
    'planner_page_pp-modules-settings'
);

$publishpress->notifications->register_settings();
$publishpress->improved_notifications->register_settings();

$subscriptionManager = new PublishPress\Notifications\Subscriptions\Manager();
$subscriptionManager->register_settings();

$notificationsHtml = psppno_runtime_render_settings_tab('notifications');

psppno_runtime_settings_tabs_assert(
    1 === preg_match(
        '/<a[^>]*class="current"[^>]*>\s*Notifications\s*<\/a>/',
        $notificationsHtml
    ),
    'The Notifications tab is not active by default.'
);
psppno_runtime_settings_tabs_assert(
    1 === preg_match(
        '/<a[^>]*>\s*User subscriptions\s*<\/a>/',
        $notificationsHtml
    ),
    'The User subscriptions tab was not rendered.'
);
psppno_runtime_settings_tabs_assert(
    false !== strpos(
        $notificationsHtml,
        'publishpress_notifications_options[email_from]'
    ),
    'The Notifications tab does not contain the general notification fields.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos($notificationsHtml, 'psppno-subscription-default'),
    'The Notifications tab contains fields from the inactive subscriptions tab.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos($notificationsHtml, '<h2>User subscriptions</h2>'),
    'The obsolete User subscriptions section heading is still rendered.'
);

// Every tab link and the form must reach the Settings screen: an escaped base URL
// once turned "&page=" into a "#038;page=" fragment, sending them to the Workflows list.
// WordPress 7.2 sorts the attributes, so the href is not always first.
preg_match_all('#<li><a\b[^>]*\shref="([^"]*)"#', $notificationsHtml, $tabLinks);
preg_match('/<form class="basic-settings"\s+action="([^"]*)"/', $notificationsHtml, $formAction);
psppno_runtime_settings_tabs_assert(
    count($tabLinks[1]) >= 2 && ! empty($formAction[1]),
    'The tab links or the Settings form action were not found.'
);
foreach (array_merge($tabLinks[1], [$formAction[1]]) as $settingsUrl) {
    $settingsUrl = html_entity_decode($settingsUrl);
    parse_str((string) wp_parse_url($settingsUrl, PHP_URL_QUERY), $query);
    psppno_runtime_settings_tabs_assert(
        false === strpos($settingsUrl, '#')
            && isset($query['page'], $query['tab'])
            && 'pp-modules-settings' === $query['page']
            && 'pp-notifications-settings' === $query['settings_module'],
        'A Settings link does not reach the Settings screen: ' . $settingsUrl
    );
}

$subscriptionsHtml = psppno_runtime_render_settings_tab('subscriptions');

psppno_runtime_settings_tabs_assert(
    false !== strpos(
        $subscriptionsHtml,
        'tab=subscriptions'
    ),
    'The subscriptions form does not preserve its active tab.'
);
psppno_runtime_settings_tabs_assert(
    false !== strpos($subscriptionsHtml, 'psppno-subscription-default')
        && false !== strpos($subscriptionsHtml, 'psppno-subscription-page-id'),
    'The User subscriptions tab does not contain its settings.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos(
        $subscriptionsHtml,
        'publishpress_notifications_options[email_from]'
    ),
    'The User subscriptions tab contains fields from the inactive Notifications tab.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos($subscriptionsHtml, '<h2>User subscriptions</h2>'),
    'The User subscriptions tab repeats its label as a section heading.'
);

$subscriptionOnly = $publishpress->notifications->settings_validate(
    [
        'subscription_default' => 'opt_in',
        'subscription_page_id' => 0,
    ]
);
psppno_runtime_settings_tabs_assert(
    ! isset($subscriptionOnly['post_types'])
        && ! isset($subscriptionOnly['notify_author_by_default'])
        && ! isset($subscriptionOnly['notify_current_user_by_default']),
    'Saving subscriptions would overwrite inactive notification settings.'
);

$generalOnly = $subscriptionManager->validate_settings(
    ['email_from' => 'notifications@example.com'],
    'notifications'
);
psppno_runtime_settings_tabs_assert(
    ! isset($generalOnly['subscription_default'])
        && ! isset($generalOnly['subscription_page_id']),
    'Saving notification settings would overwrite inactive subscription settings.'
);

$fallbackHtml = psppno_runtime_render_settings_tab('not-a-real-tab');
psppno_runtime_settings_tabs_assert(
    false !== strpos($fallbackHtml, 'value="notifications"'),
    'An invalid Settings tab did not fall back to Notifications.'
);

// An add-on tab is listed after this plugin's own and drawn by the add-on.
$addOnTabs = function ($tabs) {
    $tabs['runtime-addon'] = 'Runtime add-on';
    $tabs['notifications'] = 'Hijacked';
    return $tabs;
};
$addOnRender = function ($tab) {
    if ('runtime-addon' === $tab) {
        echo '<p id="psppno-runtime-addon-tab">Add-on settings</p>';
    }
};
add_filter('publishpress_notifications_settings_tabs', $addOnTabs);
add_action('publishpress_notifications_render_settings_tab', $addOnRender);

$addOnHtml = psppno_runtime_render_settings_tab('runtime-addon');
psppno_runtime_settings_tabs_assert(
    1 === preg_match(
        '/<a[^>]*class="current"[^>]*>\s*Runtime add-on\s*<\/a>/',
        $addOnHtml
    ),
    'The add-on tab is not listed as the active tab.'
);
psppno_runtime_settings_tabs_assert(
    false !== strpos($addOnHtml, 'psppno-runtime-addon-tab'),
    'The add-on did not draw its tab.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos($addOnHtml, 'publishpress_notifications_options[email_from]'),
    'The add-on tab contains this plugin\'s Notifications fields.'
);
psppno_runtime_settings_tabs_assert(
    false === strpos($addOnHtml, 'Hijacked'),
    'An add-on replaced this plugin\'s Notifications tab.'
);

$notificationsWithAddOn = psppno_runtime_render_settings_tab('notifications');
psppno_runtime_settings_tabs_assert(
    false === strpos($notificationsWithAddOn, 'psppno-runtime-addon-tab'),
    'The add-on drew its tab on the Notifications tab.'
);

remove_filter('publishpress_notifications_settings_tabs', $addOnTabs);
remove_action('publishpress_notifications_render_settings_tab', $addOnRender);

echo "Notification Settings tab runtime tests passed.\n";
