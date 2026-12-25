<?php
/**
 * WordPress runtime coverage for Note notifications.
 *
 * Run inside WordPress 6.9 or newer with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-notes.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

function psppno_runtime_note_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

function psppno_runtime_create_note($postId, $content, $parentId = 0, $status = '')
{
    $request = new WP_REST_Request('POST', '/wp/v2/comments');
    $request->set_body_params(
        [
            'post' => absint($postId),
            'parent' => absint($parentId),
            'content' => $content,
            'type' => 'note',
            'meta' => $status
                ? ['_wp_note_status' => $status]
                : [],
        ]
    );

    return rest_do_request($request);
}

global $publishpress;

wp_set_current_user(1);
add_filter('notify_post_author', '__return_false');

$postId = wp_insert_post(
    [
        'post_title' => 'Runtime Note notification',
        'post_content' => '<!-- wp:paragraph --><p>Notes test.</p><!-- /wp:paragraph -->',
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_author' => 1,
    ]
);
psppno_runtime_note_assert(
    ! is_wp_error($postId) && $postId > 0,
    'Could not create the Notes test post.'
);

$capturedEvents = [];
$capture = function ($eventArgs) use (&$capturedEvents) {
    if (! empty($eventArgs['event']) && 'note_added' === $eventArgs['event']) {
        $capturedEvents[] = $eventArgs;
    }
};
add_action('publishpress_notifications_trigger_workflows', $capture, 1);

$rootResponse = psppno_runtime_create_note(
    $postId,
    '<p>Review this paragraph.</p>'
);
psppno_runtime_note_assert(
    ! $rootResponse->is_error(),
    'The WordPress REST API did not create the root Note.'
);
$rootNote = $rootResponse->get_data();

$replyResponse = psppno_runtime_create_note(
    $postId,
    '<p>I have reviewed it.</p>',
    $rootNote['id']
);
psppno_runtime_note_assert(
    ! $replyResponse->is_error(),
    'The WordPress REST API did not create the Note reply.'
);
$replyNote = $replyResponse->get_data();

$resolvedResponse = psppno_runtime_create_note(
    $postId,
    '',
    $rootNote['id'],
    'resolved'
);
psppno_runtime_note_assert(
    ! $resolvedResponse->is_error(),
    'The WordPress REST API did not create the resolution marker.'
);

remove_action('publishpress_notifications_trigger_workflows', $capture, 1);

psppno_runtime_note_assert(
    2 === count($capturedEvents),
    'New Notes and replies should dispatch, while resolution markers should not.'
);

$rootEvent = reset($capturedEvents);
psppno_runtime_note_assert(
    PublishPress\Notifications\Workflow\Step\Event\Note_Added::META_KEY_SELECTED
        === $rootEvent['event_key']
        && $postId === $rootEvent['params']['post_id']
        && $rootNote['id'] === $rootEvent['params']['note_id']
        && 'note' === $rootEvent['params']['comment_type'],
    'The Note event payload is incomplete.'
);

$replyEvent = end($capturedEvents);
psppno_runtime_note_assert(
    $rootNote['id'] === $replyEvent['params']['note_parent_id'],
    'The Note reply does not expose its parent Note.'
);

$workflowController = new PublishPress\Notifications\Workflow\WorkflowsController();
$workflowController->load_workflow_steps();
$workflowId = wp_insert_post(
    [
        'post_title' => 'Runtime Note notification workflow',
        'post_status' => 'draft',
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
    ]
);
update_post_meta(
    $workflowId,
    PublishPress\Notifications\Workflow\Step\Event\Note_Added::META_KEY_SELECTED,
    '1'
);

$GLOBALS['post'] = get_post($workflowId);
$eventHtml = apply_filters('publishpress_notif_render_metabox_section_event', '');
psppno_runtime_note_assert(
    false !== strpos(
        $eventHtml,
        'publishpress_notif_event_note_added'
    )
        && false !== strpos($eventHtml, 'When a note is added'),
    'The Note trigger is missing from the Notification editor.'
);

$preview = new PublishPress\Notifications\Admin\Preview_Test_Delivery();
$availableEventsMethod = new ReflectionMethod(
    $preview,
    'get_available_events'
);
$availableEventsMethod->setAccessible(true);
$availableEvents = $availableEventsMethod->invoke($preview, $workflowId);
psppno_runtime_note_assert(
    isset($availableEvents['note_added'])
        && 'Note added' === $availableEvents['note_added'],
    'The Note trigger is missing from Preview and Test delivery.'
);

$buildEventArgsMethod = new ReflectionMethod($preview, 'build_event_args');
$buildEventArgsMethod->setAccessible(true);
$previewEvent = $buildEventArgsMethod->invoke(
    $preview,
    $workflowId,
    get_post($postId),
    'note_added'
);
psppno_runtime_note_assert(
    in_array(
        $previewEvent['params']['note_id'],
        [$rootNote['id'], $replyNote['id']],
        true
    )
        && 'note' === $previewEvent['params']['comment_type'],
    'Preview and Test delivery did not load representative Note data.'
);

$shortcodes = new PublishPress\Notifications\Shortcodes();
$shortcodes->register(
    get_post($workflowId),
    [
        'event' => 'note_added',
        'params' => [
            'post_id' => $postId,
            'comment_id' => $rootNote['id'],
            'note_id' => $rootNote['id'],
        ],
    ]
);
psppno_runtime_note_assert(
    '<p>Review this paragraph.</p>' === do_shortcode('[psppno_note content]'),
    'The WordPress Note shortcode did not expose the Note content.'
);
$noteEditLink = do_shortcode('[psppno_note edit_link]');
psppno_runtime_note_assert(
    false !== strpos($noteEditLink, 'post.php?post=' . $postId)
        && false !== strpos($noteEditLink, 'action=edit'),
    'The WordPress Note shortcode did not link to the content editor.'
);
$shortcodes->unregister();

wp_delete_post($workflowId, true);
wp_delete_post($postId, true);

echo "WordPress Note notification runtime tests passed.\n";
