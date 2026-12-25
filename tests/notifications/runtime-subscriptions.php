<?php
/**
 * WordPress runtime coverage for subscription preferences and privacy tools.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-subscriptions.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\Notifications\Subscriptions\Manager;

function psppno_runtime_subscription_assert($condition, $message)
{
    if (! $condition) {
        WP_CLI::error($message);
    }
}

wp_set_current_user(1);

$originalOptions = get_option(
    'publishpress_notifications_options',
    new stdClass()
);
$options = is_array($originalOptions)
    ? (object) $originalOptions
    : clone $originalOptions;
$options->subscription_default = 'opt_out';
$options->subscription_page_id = 0;
update_option('publishpress_notifications_options', $options);

$userId = wp_insert_user(
    [
        'user_login' => 'psppno_subscription_'
            . strtolower(wp_generate_password(8, false)),
        'user_pass' => wp_generate_password(24, true),
        'user_email' => 'psppno-subscription-'
            . strtolower(wp_generate_password(8, false))
            . '@example.com',
        'display_name' => 'Subscription Runtime User',
        'role' => 'subscriber',
    ]
);
psppno_runtime_subscription_assert(
    ! is_wp_error($userId),
    'Could not create the subscription test user.'
);
$user = get_userdata($userId);

$firstWorkflowId = wp_insert_post(
    [
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
        'post_status' => 'publish',
        'post_title' => 'Runtime Optional Updates',
    ],
    true
);
$secondWorkflowId = wp_insert_post(
    [
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
        'post_status' => 'publish',
        'post_title' => 'Runtime Optional Reviews',
    ],
    true
);
psppno_runtime_subscription_assert(
    ! is_wp_error($firstWorkflowId) && ! is_wp_error($secondWorkflowId),
    'Could not create subscription test notifications.'
);

$manager = new Manager();
$_POST[Manager::WORKFLOW_NONCE_NAME] = wp_create_nonce(
    Manager::WORKFLOW_NONCE_ACTION
);
$_POST['publishpress_notif'] = [
    'user_subscriptions_enabled' => '1',
];
$manager->save_workflow_settings(
    $firstWorkflowId,
    get_post($firstWorkflowId)
);
unset(
    $_POST[Manager::WORKFLOW_NONCE_NAME],
    $_POST['publishpress_notif']
);
psppno_runtime_subscription_assert(
    '1' === get_post_meta(
        $firstWorkflowId,
        Manager::META_WORKFLOW_ENABLED,
        true
    ),
    'The protected notification subscription setting was not saved.'
);
update_post_meta(
    $secondWorkflowId,
    Manager::META_WORKFLOW_ENABLED,
    '1'
);

psppno_runtime_subscription_assert(
    false === $manager->is_user_subscribed($userId, $firstWorkflowId),
    'The site opt-out default was not applied.'
);

$saved = $manager->save_preferences(
    $userId,
    [$firstWorkflowId],
    'unsubscribed',
    'runtime'
);
psppno_runtime_subscription_assert(
    $saved
        && $manager->is_user_subscribed($userId, $firstWorkflowId)
        && ! $manager->is_user_subscribed($userId, $secondWorkflowId),
    'Explicit subscription choices were not saved or resolved correctly.'
);

$receivers = $manager->filter_workflow_receivers(
    [
        ['receiver' => $userId, 'group' => 'user'],
        [
            'receiver' => 'external@example.com',
            'group' => 'email',
            'channel' => 'email',
        ],
        [
            'receiver' => $user->user_email,
            'group' => 'email',
            'channel' => 'email',
        ],
    ],
    get_post($secondWorkflowId),
    []
);
psppno_runtime_subscription_assert(
    1 === count($receivers)
        && 'external@example.com' === $receivers[0]['receiver'],
    'Opted-out registered receivers were not removed by ID and email.'
);

wp_set_current_user($userId);
$form = $manager->shortcode_user_subscriptions();
psppno_runtime_subscription_assert(
    false !== strpos($form, 'Runtime Optional Updates')
        && false !== strpos($form, 'psppno_subscription_preferences[]')
        && false !== strpos($form, 'Save notification preferences'),
    "The front-end shortcode did not render the user's preference form."
);

$contentId = wp_insert_post(
    [
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_title' => 'Runtime Followed Content',
    ],
    true
);
psppno_runtime_subscription_assert(
    ! is_wp_error($contentId),
    'Could not create followed content.'
);
$termResult = wp_set_object_terms(
    $contentId,
    $user->user_login,
    'pp_notify_user'
);
psppno_runtime_subscription_assert(
    ! is_wp_error($termResult),
    'Could not create a legacy content subscription.'
);

$export = $manager->export_personal_data($user->user_email, 1);
$exportJson = wp_json_encode($export['data']);
psppno_runtime_subscription_assert(
    false !== strpos($exportJson, 'Runtime Optional Updates')
        && false !== strpos($exportJson, 'Runtime Followed Content'),
    'The privacy exporter omitted workflow or per-content subscriptions.'
);

$erasure = $manager->erase_personal_data($user->user_email, 1);
psppno_runtime_subscription_assert(
    $erasure['items_removed'] && ! $erasure['items_retained'],
    'The privacy eraser did not remove subscription data.'
);
$preferenceKey = Manager::USER_META_PREFERENCES
    . get_current_blog_id();
psppno_runtime_subscription_assert(
    ! metadata_exists('user', $userId, $preferenceKey)
        && ! get_term_by('name', $user->user_login, 'pp_notify_user'),
    'Subscription user meta or content-follow terms remained after erasure.'
);

wp_set_current_user(1);
wp_delete_post($contentId, true);
wp_delete_post($firstWorkflowId, true);
wp_delete_post($secondWorkflowId, true);
wp_delete_user($userId);
update_option('publishpress_notifications_options', $originalOptions);

WP_CLI::success('Subscription and privacy runtime tests passed.');
