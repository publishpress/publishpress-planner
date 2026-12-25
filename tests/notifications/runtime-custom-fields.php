<?php
/**
 * WordPress runtime coverage for custom-field notifications.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-custom-fields.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\Notifications\Shortcodes;
use PublishPress\Notifications\Workflow\Step\Channel\Email;
use PublishPress\Notifications\Workflow\Step\Event\Filter\User_Custom_Field_Change;
use PublishPress\Notifications\Workflow\Step\Event\User_Meta_Change;
use PublishPress\Notifications\Workflow\Step\Event_Content\System;
use PublishPress\Notifications\Workflow\Step\Receiver\Custom_Field_Email;

function psppno_runtime_custom_field_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$existingUser = get_user_by('login', 'psppno-custom-field-user');
if ($existingUser instanceof WP_User) {
    wp_delete_user($existingUser->ID);
}
$existingTerm = get_term_by('name', 'Custom Field Runtime Term', 'category');
if ($existingTerm instanceof WP_Term) {
    wp_delete_term($existingTerm->term_id, 'category');
}
foreach (
    get_posts(
        [
            'post_type' => ['post', PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW],
            'post_status' => 'any',
            'posts_per_page' => -1,
            's' => 'Custom Field Runtime',
        ]
    )
    as $existingPost
) {
    wp_delete_post($existingPost->ID, true);
}

$userId = wp_insert_user(
    [
        'user_login' => 'psppno-custom-field-user',
        'user_pass' => wp_generate_password(24),
        'user_email' => 'psppno-custom-field@example.com',
        'display_name' => 'Custom Field User',
        'role' => 'subscriber',
    ]
);
psppno_runtime_custom_field_assert(! is_wp_error($userId), 'Could not create test user.');

$postId = wp_insert_post(
    [
        'post_title' => 'Custom Field Runtime Test',
        'post_status' => 'publish',
        'post_type' => 'post',
    ]
);
psppno_runtime_custom_field_assert($postId > 0, 'Could not create test post.');

$term = wp_insert_term('Custom Field Runtime Term', 'category');
psppno_runtime_custom_field_assert(! is_wp_error($term), 'Could not create test term.');
$termId = (int) $term['term_id'];

update_post_meta($postId, 'project_status', 'Approved');
update_post_meta(
    $postId,
    'notification_contacts',
    ['first@example.com', 'second@example.com; invalid-address']
);
update_user_meta($userId, 'department', ['Editorial', 'Legal']);
update_term_meta($termId, 'term_owner', 'Taxonomy Team');

$workflowId = wp_insert_post(
    [
        'post_title' => 'Custom Field Runtime Workflow',
        'post_status' => 'draft',
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
    ]
);
psppno_runtime_custom_field_assert($workflowId > 0, 'Could not create test workflow.');
$workflowPost = get_post($workflowId);

$shortcodes = new Shortcodes();
$shortcodes->register(
    $workflowPost,
    [
        'user_id' => $userId,
        'params' => [
            'post_id' => $postId,
            'term_id' => $termId,
            'object_id' => $termId,
            'object_type' => 'term',
            'affected_user_id' => $userId,
        ],
    ]
);
$shortcodes->setReceiverForShortcode('', $userId);

psppno_runtime_custom_field_assert(
    '' === $shortcodes->handle_psppno_custom_field(['key' => 'project_status'])
        && '' === $shortcodes->handle_psppno_custom_field(['key' => 'department', 'object' => 'user']),
    'A custom field that is not allowed in the settings must stay blank.'
);
$allowMetaKeys = static function () {
    return ['project_status', 'department', 'term_owner', 'notification_contacts', 'contact_email'];
};
add_filter('publishpress_notif_shortcode_meta_keys', $allowMetaKeys);

psppno_runtime_custom_field_assert(
    'Approved' === $shortcodes->handle_psppno_custom_field(
        ['key' => 'project_status']
    ),
    'Post custom-field shortcode did not resolve.'
);
psppno_runtime_custom_field_assert(
    'Editorial | Legal' === $shortcodes->handle_psppno_custom_field(
        [
            'key' => 'department',
            'object' => 'user',
            'type' => 'array',
            'separator' => ' | ',
        ]
    ),
    'User array custom-field shortcode did not format.'
);
psppno_runtime_custom_field_assert(
    'Taxonomy Team' === $shortcodes->handle_psppno_custom_field(
        ['key' => 'term_owner', 'object' => 'term']
    ),
    'Term custom-field shortcode did not resolve.'
);

update_post_meta($workflowId, Email::META_KEY_CUSTOM_SETTINGS, '1');
update_post_meta(
    $workflowId,
    Email::META_KEY_FROM_EMAIL,
    '[psppno_custom_field key="contact_email" object="user"]'
);
update_user_meta($userId, 'contact_email', 'sender@example.com');
$headers = Email::get_workflow_email_headers($workflowId);
psppno_runtime_custom_field_assert(
    false !== strpos(implode("\n", $headers), 'sender@example.com'),
    'Custom-field shortcode did not render in the From email setting.'
);
$shortcodes->unregister();

update_post_meta($workflowId, Custom_Field_Email::META_KEY, '1');
update_post_meta($workflowId, Custom_Field_Email::META_KEY_SOURCE, 'post');
update_post_meta(
    $workflowId,
    Custom_Field_Email::META_KEY_FIELD,
    'notification_contacts'
);
$receivers = apply_filters(
    'publishpress_notif_run_workflow_receivers',
    [],
    $workflowPost,
    ['params' => ['post_id' => $postId], 'user_id' => $userId]
);
$receiverAddresses = [];
foreach ($receivers as $receiver) {
    if (
        isset($receiver['group'], $receiver['receiver'])
        && Custom_Field_Email::META_VALUE === $receiver['group']
    ) {
        $receiverAddresses[] = $receiver['receiver'];
    }
}
sort($receiverAddresses);
psppno_runtime_custom_field_assert(
    ['first@example.com', 'second@example.com'] === $receiverAddresses,
    'Custom-field receiver did not validate and add metadata addresses.'
);

$capturedEvents = [];
$matchedWorkflowIds = [];
$capture = function ($args) use (&$capturedEvents) {
    if (! empty($args['event']) && 'user_meta_change' === $args['event']) {
        $capturedEvents[] = $args;
    }
};
$captureWorkflow = function ($workflow) use (&$matchedWorkflowIds) {
    $matchedWorkflowIds[] = (int) $workflow->workflow_post->ID;
};

wp_update_post(['ID' => $workflowId, 'post_status' => 'publish']);
update_post_meta($workflowId, User_Meta_Change::META_KEY_SELECTED, '1');
update_post_meta($workflowId, System::META_KEY_SELECTED, '1');
update_post_meta(
    $workflowId,
    User_Custom_Field_Change::META_KEY_FIELD,
    'department'
);
delete_post_meta($workflowId, User_Custom_Field_Change::META_KEY_CHANGE_TYPE);
add_post_meta(
    $workflowId,
    User_Custom_Field_Change::META_KEY_CHANGE_TYPE,
    'updated'
);
update_post_meta(
    $workflowId,
    User_Custom_Field_Change::META_KEY_OPERATOR,
    'any'
);

add_action('publishpress_notifications_trigger_workflows', $capture, 1);
add_action('publishpress_notifications_running_for_post', $captureWorkflow, 1);
update_user_meta($userId, 'department', 'Product');
remove_action('publishpress_notifications_trigger_workflows', $capture, 1);
remove_action('publishpress_notifications_running_for_post', $captureWorkflow, 1);

$lastEvent = ! empty($capturedEvents) ? end($capturedEvents) : [];
psppno_runtime_custom_field_assert(
    ! empty($lastEvent['params']['meta_key'])
    && 'department' === $lastEvent['params']['meta_key']
    && 'updated' === $lastEvent['params']['meta_change_type']
    && ['Editorial', 'Legal'] === $lastEvent['params']['meta_old_value']
    && 'Product' === $lastEvent['params']['meta_new_value'],
    'User custom-field updates did not preserve the previous and new values.'
);
psppno_runtime_custom_field_assert(
    in_array($workflowId, $matchedWorkflowIds, true),
    'The saved user custom-field workflow did not match the update event.'
);

$GLOBALS['post'] = get_post($workflowId);
$eventHtml = apply_filters('publishpress_notif_render_metabox_section_event', '');
$receiverHtml = apply_filters(
    'publishpress_notif_render_metabox_section_receiver',
    ''
);
psppno_runtime_custom_field_assert(
    false !== strpos($eventHtml, 'publishpress_notif_event_user_meta_change'),
    'The user custom-field event is missing from the workflow editor.'
);
psppno_runtime_custom_field_assert(
    false !== strpos(
        $receiverHtml,
        'publishpress_notif_custom_field_email_key'
    ),
    'The custom-field email receiver is missing from the workflow editor.'
);

wp_delete_post($workflowId, true);
wp_delete_post($postId, true);
wp_delete_term($termId, 'category');
wp_delete_user($userId);

echo "Custom-field WordPress runtime tests passed.\n";
