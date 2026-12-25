<?php
/**
 * Disposable WordPress runtime test for platform event families.
 *
 * Run inside a WordPress installation with:
 * wp eval-file tests/runtime-platform-events.php
 */

if (! defined('ABSPATH')) {
    exit;
}

function ppnotif_event_assert($condition, $message)
{
    if (! $condition) {
        WP_CLI::error($message);
    }
}

$capturedEvents = [];
remove_all_actions('publishpress_notifications_trigger_workflows');
add_action(
    'publishpress_notifications_trigger_workflows',
    function ($eventArgs) use (&$capturedEvents) {
        $capturedEvents[] = $eventArgs;
    },
    10,
    1
);

wp_set_current_user(1);

$existingUser = get_user_by('login', 'ppnotif_event_test');
if ($existingUser instanceof WP_User) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($existingUser->ID);
}

$userId = wp_insert_user(
    [
        'user_login' => 'ppnotif_event_test',
        'user_email' => 'ppnotif-event-test@example.com',
        'user_pass' => 'InitialPassword-123!',
        'role' => 'subscriber',
    ]
);
ppnotif_event_assert(! is_wp_error($userId), 'Could not create the event-test user.');

$user = get_userdata($userId);
$user->set_role('editor');
wp_authenticate($user->user_login, 'Definitely-Wrong-Password');
$resetKey = get_password_reset_key($user);
ppnotif_event_assert(! is_wp_error($resetKey), 'Could not request a password-reset key.');
reset_password($user, 'ChangedPassword-456!');

$attachmentId = wp_insert_attachment(
    [
        'post_title' => 'Runtime media event',
        'post_status' => 'inherit',
        'post_mime_type' => 'text/plain',
    ]
);
ppnotif_event_assert(! is_wp_error($attachmentId), 'Could not create a media item.');
wp_update_post(
    [
        'ID' => $attachmentId,
        'post_title' => 'Updated runtime media event',
    ]
);
wp_trash_post($attachmentId);
wp_delete_attachment($attachmentId, true);

register_taxonomy(
    'ppnotif_event_test',
    'post',
    [
        'public' => true,
        'show_ui' => true,
        'label' => 'Runtime event terms',
    ]
);
$termResult = wp_insert_term('Runtime term event', 'ppnotif_event_test');
ppnotif_event_assert(! is_wp_error($termResult), 'Could not create a taxonomy term.');
wp_update_term(
    $termResult['term_id'],
    'ppnotif_event_test',
    ['name' => 'Updated runtime term event']
);
wp_delete_term($termResult['term_id'], 'ppnotif_event_test');

foreach (
    [
        'category' => 'Runtime category event',
        'post_tag' => 'Runtime tag event',
    ] as $taxonomy => $termName
) {
    $coreTermResult = wp_insert_term($termName, $taxonomy);
    ppnotif_event_assert(
        ! is_wp_error($coreTermResult),
        "Could not create the {$taxonomy} test term."
    );
    wp_update_term(
        $coreTermResult['term_id'],
        $taxonomy,
        ['name' => "Updated {$termName}"]
    );
    wp_delete_term($coreTermResult['term_id'], $taxonomy);
}

$eventManager = new PublishPress\Notifications\Event_Trigger_Manager();
$eventManager->upgrader_process_complete(
    (object) [],
    [
        'action' => 'update',
        'type' => 'plugin',
        'plugin' => plugin_basename(PUBLISHPRESS_FILE_PATH),
    ]
);
$eventManager->upgrader_process_complete(
    (object) [],
    [
        'action' => 'update',
        'type' => 'theme',
        'theme' => wp_get_theme()->get_stylesheet(),
    ]
);
$eventManager->wordpress_core_updated('99.0');

$eventNames = wp_list_pluck($capturedEvents, 'event');
$expectedEvents = [
    'user_registered',
    'user_role_changed',
    'user_login_failed',
    'user_password_reset_requested',
    'user_password_changed',
    'media_uploaded',
    'media_updated',
    'media_trashed',
    'media_deleted',
    'term_created',
    'term_updated',
    'term_deleted',
    'category_created',
    'category_updated',
    'category_deleted',
    'tag_created',
    'tag_updated',
    'tag_deleted',
    'plugin_updated',
    'theme_updated',
    'wordpress_core_updated',
];

foreach ($expectedEvents as $event) {
    ppnotif_event_assert(
        in_array($event, $eventNames, true),
        "The {$event} hook did not dispatch its registered event."
    );
}

$encodedEvents = wp_json_encode($capturedEvents);
ppnotif_event_assert(
    false === strpos($encodedEvents, $resetKey),
    'A password-reset key leaked into event data.'
);
ppnotif_event_assert(
    false === strpos($encodedEvents, 'ChangedPassword-456!'),
    'A plaintext password leaked into event data.'
);
ppnotif_event_assert(
    false === strpos($encodedEvents, (string) get_userdata($userId)->user_pass),
    'A password hash leaked into event data.'
);

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user($userId);

WP_CLI::success('Platform event runtime tests passed.');
