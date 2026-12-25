<?php
/**
 * WordPress runtime coverage for Following.
 *
 * Run inside WordPress with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-following.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

function psppno_runtime_following_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

global $publishpress;

wp_set_current_user(1);
$module = $publishpress->notifications;
$currentUser = wp_get_current_user();

$otherUserId = wp_insert_user(
    [
        'user_login' => 'ppnotif-following-' . strtolower(wp_generate_password(8, false, false)),
        'user_email' => 'ppnotif-following-' . wp_generate_password(8, false, false) . '@example.com',
        'user_pass' => wp_generate_password(24),
        'role' => 'editor',
    ]
);
psppno_runtime_following_assert(
    ! is_wp_error($otherUserId),
    'Could not create the second Following test user.'
);

$followedPostId = wp_insert_post(
    [
        'post_title' => 'Runtime followed post',
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_author' => $currentUser->ID,
    ]
);
$otherPostId = wp_insert_post(
    [
        'post_title' => 'Another user followed this post',
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_author' => $currentUser->ID,
    ]
);
psppno_runtime_following_assert(
    ! is_wp_error($followedPostId)
        && ! is_wp_error($otherPostId)
        && $followedPostId > 0
        && $otherPostId > 0,
    'Could not create the Following test posts.'
);

$actions = $module->filter_post_row_actions([], get_post($followedPostId));
psppno_runtime_following_assert(
    isset($actions['pp_notify_link'])
        && false !== strpos($actions['pp_notify_link'], '>Follow</a>'),
    'A post that is not followed does not show the Follow row action.'
);

$result = $module->follow_post($followedPostId, $currentUser->ID);
psppno_runtime_following_assert(
    true === $result,
    'The current user could not follow the test post.'
);
$result = $module->follow_post($otherPostId, $otherUserId);
psppno_runtime_following_assert(
    true === $result,
    'The second user could not follow the other test post.'
);

$actions = $module->filter_post_row_actions([], get_post($followedPostId));
psppno_runtime_following_assert(
    isset($actions['pp_notify_link'])
        && false !== strpos($actions['pp_notify_link'], '>Unfollow</a>'),
    'A followed post does not show the Unfollow row action.'
);

$following = new PublishPress\Notifications\Admin\Following();
$adminFollowingUrl = $following->get_page_url();
psppno_runtime_following_assert(
    false !== strpos($adminFollowingUrl, 'admin.php')
        && false !== strpos($adminFollowingUrl, 'page=publishpress-notifications-following'),
    'Workflow editors do not receive the Following screen in Notifications.'
);

wp_set_current_user($otherUserId);
psppno_runtime_following_assert(
    current_user_can('edit_post_subscriptions')
        && ! current_user_can('edit_pp_notif_workflows')
        && false !== strpos($following->get_page_url(), 'profile.php'),
    'Content editors cannot reach Following from their Profile menu.'
);
wp_set_current_user($currentUser->ID);

$query = $following->get_following_query($currentUser->ID, 1);
$queryIds = wp_list_pluck($query->posts, 'ID');
psppno_runtime_following_assert(
    in_array($followedPostId, $queryIds, true)
        && ! in_array($otherPostId, $queryIds, true),
    'The Following query is not scoped to the current user.'
);

unset($_GET['ppnotif_following_notice'], $_GET['paged']);
ob_start();
$following->render_page();
$followingHtml = ob_get_clean();
psppno_runtime_following_assert(
    1 === preg_match('#<h1[^>]*>Following</h1>#', $followingHtml)
        && false !== strpos($followingHtml, 'Runtime followed post')
        && false === strpos($followingHtml, 'Another user followed this post')
        && 1 === preg_match('/>\\s*Unfollow\\s*<\\/a>/', $followingHtml),
    'The Following screen did not render the current user’s followed post.'
);

$result = $module->unfollow_post($followedPostId, $currentUser->ID);
psppno_runtime_following_assert(
    true === $result,
    'The current user could not unfollow the test post.'
);

$query = $following->get_following_query($currentUser->ID, 1);
psppno_runtime_following_assert(
    ! in_array($followedPostId, wp_list_pluck($query->posts, 'ID'), true),
    'The unfollowed post remains on the Following screen.'
);

$actions = $module->filter_post_row_actions([], get_post($followedPostId));
psppno_runtime_following_assert(
    isset($actions['pp_notify_link'])
        && false !== strpos($actions['pp_notify_link'], '>Follow</a>'),
    'The row action did not return to Follow after unfollowing.'
);

$module->unfollow_post($otherPostId, $otherUserId);
wp_delete_post($followedPostId, true);
wp_delete_post($otherPostId, true);
wp_delete_user($otherUserId);

echo "Following runtime tests passed.\n";
