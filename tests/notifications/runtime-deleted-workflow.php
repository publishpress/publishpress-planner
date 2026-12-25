<?php
/**
 * The Notifications Log must open when a queued notification outlives its workflow.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-deleted-workflow.php --user=admin
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\Notifications\Workflow\Workflow;

$errors = [];
set_error_handler(static function ($level, $message, $file, $line) use (&$errors) {
    $errors[] = $message . ' in ' . $file . ':' . $line;

    return true;
});

$workflow = new Workflow(get_post(PHP_INT_MAX));
$workflow->event_args = ['event' => 'transition_post_status', 'user_id' => 1, 'params' => ['post_id' => 1]];

$byChannel = $workflow->get_receivers_by_channel();
$byGroup = $workflow->get_receivers_by_group();
restore_error_handler();

if ([] !== $byChannel || [] !== $byGroup) {
    throw new RuntimeException('A deleted workflow returned receivers.');
}

if ($errors) {
    throw new RuntimeException('A deleted workflow raised errors: ' . implode('; ', $errors));
}

echo "Deleted workflow runtime tests passed.\n";
