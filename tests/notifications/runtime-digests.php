<?php
/**
 * WordPress runtime coverage for digest queueing and manual delivery.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-digests.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\Notifications\Scheduling\Delivery_Scheduler;

function psppno_runtime_digest_assert($condition, $message)
{
    if (! $condition) {
        WP_CLI::error($message);
    }
}

function psppno_runtime_digest_private_method($object, $method)
{
    $reflection = new ReflectionMethod($object, $method);
    if (PHP_VERSION_ID < 80100) {
        $reflection->setAccessible(true);
    }

    return $reflection;
}

wp_set_current_user(1);

$postId = wp_insert_post(
    [
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_title' => 'Digest Runtime Content',
    ],
    true
);
psppno_runtime_digest_assert(! is_wp_error($postId), 'Could not create digest test content.');

$workflowId = wp_insert_post(
    [
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
        'post_status' => 'publish',
        'post_title' => 'Digest Runtime Notification',
    ],
    true
);
psppno_runtime_digest_assert(! is_wp_error($workflowId), 'Could not create digest test notification.');

update_post_meta($workflowId, Delivery_Scheduler::META_DIGEST_FREQUENCY, 'hourly');
update_post_meta(
    $workflowId,
    Delivery_Scheduler::META_DIGEST_SUBJECT,
    '[{site_name}] {notification}: {count}'
);
update_post_meta($workflowId, Delivery_Scheduler::META_DIGEST_UNIQUE_CONTENT, '1');
update_post_meta(
    $workflowId,
    '_psppno_contsubject',
    'Digest runtime source ' . $workflowId
);
update_post_meta(
    $workflowId,
    '_psppno_contbody',
    '<p>Digest runtime source body ' . $workflowId . '.</p>'
);

$fakeWorkflow = new class(get_post($workflowId), $postId) {
    public $workflow_post;

    public $event_args;

    public $content;

    public function __construct($workflowPost, $postId)
    {
        $this->workflow_post = $workflowPost;
        $this->event_args = [
            'event' => 'post_update',
            'user_id' => 1,
            'params' => [
                'post_id' => (int) $postId,
                'old_status' => 'publish',
                'new_status' => 'publish',
            ],
        ];
        $this->content = [
            'subject' => 'First queued version ' . $workflowPost->ID,
            'body' => '<p>First queued body ' . $workflowPost->ID . '.</p>',
        ];
    }

    public function get_receivers_by_channel()
    {
        return [
            'email' => [
                [
                    'receiver' => 1,
                    'group' => 'digest-runtime',
                ],
            ],
        ];
    }

    public function get_content()
    {
        return $this->content;
    }

    public function do_shortcodes_in_content($content, $receiver, $channel)
    {
        return $this->content;
    }

    public function unregister_shortcodes()
    {
    }
};

$scheduler = new Delivery_Scheduler();
$queueMethod = psppno_runtime_digest_private_method($scheduler, 'queue_digest');
$settings = Delivery_Scheduler::get_delivery_settings($workflowId);
$queueMethod->invoke($scheduler, $fakeWorkflow, $settings);

$queuedItemIds = get_posts(
    [
        'post_type' => Delivery_Scheduler::QUEUE_POST_TYPE,
        'post_status' => 'publish',
        'post_parent' => $workflowId,
        'posts_per_page' => -1,
        'fields' => 'ids',
    ]
);
psppno_runtime_digest_assert(
    1 === count($queuedItemIds),
    'The first notification did not create one digest queue item.'
);

$fakeWorkflow->content = [
    'subject' => 'Latest queued version ' . $workflowId,
    'body' => '<p>Latest queued body ' . $workflowId . '.</p>',
];
$queueMethod->invoke($scheduler, $fakeWorkflow, $settings);

$queuedItemIds = get_posts(
    [
        'post_type' => Delivery_Scheduler::QUEUE_POST_TYPE,
        'post_status' => 'publish',
        'post_parent' => $workflowId,
        'posts_per_page' => -1,
        'fields' => 'ids',
    ]
);
psppno_runtime_digest_assert(
    1 === count($queuedItemIds),
    'Repeated updates to one post should remain one digest item.'
);
$queuedContent = get_post_meta(
    $queuedItemIds[0],
    Delivery_Scheduler::META_QUEUE_CONTENT,
    true
);
psppno_runtime_digest_assert(
    'Latest queued version ' . $workflowId === $queuedContent['subject']
        && false !== strpos(
            $queuedContent['body'],
            'Latest queued body ' . $workflowId
        ),
    'The latest repeated update did not replace the earlier queued content.'
);

$summary = $scheduler->get_workflow_queue_summary($workflowId);
psppno_runtime_digest_assert(
    1 === $summary['item_count']
        && 1 === $summary['delivery_count']
        && $summary['next_timestamp'] > time(),
    'The workflow queue summary does not match the scheduled digest.'
);

$capturedMail = [];
$captureMail = static function ($return, $attributes) use (&$capturedMail) {
    $capturedMail[] = $attributes;

    return true;
};
add_filter('pre_wp_mail', $captureMail, 10, 2);
$result = $scheduler->send_queued_digests_now($workflowId);
remove_filter('pre_wp_mail', $captureMail, 10);

psppno_runtime_digest_assert(
    ! is_wp_error($result)
        && 1 === $result['processed']
        && 0 === $result['failed'],
    'Manual digest delivery did not process the queued recipient digest.'
);
psppno_runtime_digest_assert(
    1 === count($capturedMail),
    sprintf(
        'Manual digest delivery produced %d emails instead of one. Result: %s',
        count($capturedMail),
        wp_json_encode($result)
    )
);
$mail = $capturedMail[0];
psppno_runtime_digest_assert(
    false !== strpos($mail['subject'], 'Digest Runtime Notification: 1'),
    'The delivered digest subject did not resolve the item count.'
);
psppno_runtime_digest_assert(
    false !== strpos(
        $mail['message'],
        'Latest queued body ' . $workflowId
    )
        && false === strpos(
            $mail['message'],
            'First queued body ' . $workflowId
        ),
    'The delivered digest did not use the latest de-duplicated content.'
);

$summary = $scheduler->get_workflow_queue_summary($workflowId);
psppno_runtime_digest_assert(
    0 === $summary['item_count'] && 0 === $summary['delivery_count'],
    'Delivered digest items or cron events remained in the queue.'
);

wp_delete_post($workflowId, true);
wp_delete_post($postId, true);

WP_CLI::success('Digest queue and manual delivery runtime tests passed.');
