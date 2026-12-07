<?php
/**
 * The revisor receiver notifies the person who submitted a PublishPress revision.
 * Usage: php tests/regression/revisor-receiver.php
 */

$root = dirname(__DIR__, 2);

function expect_revisor($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function __($text, $domain = 'default')
{
    return $text;
}

function get_post($post_id)
{
    return $GLOBALS['revisor_posts'][$post_id] ?? null;
}

function get_post_meta($post_id, $key, $single = false)
{
    return !empty($GLOBALS['revisor_meta'][$post_id][$key]);
}

function is_wp_error($thing)
{
    return false;
}

function apply_filters($hook, $value, ...$extra)
{
    if ($hook === 'publishpress_notifications_receiver_revisor' && array_key_exists('revisor_filter', $GLOBALS)) {
        return $GLOBALS['revisor_filter'];
    }

    return $value;
}

require $root . '/lib/Notifications/Traits/Dependency_Injector.php';
require $root . '/lib/Notifications/Traits/Metadata.php';
require $root . '/lib/Notifications/Workflow/Step/Base.php';
require $root . '/lib/Notifications/Workflow/Step/Receiver/Receiver_Interface.php';
require $root . '/lib/Notifications/Workflow/Step/Receiver/Base.php';
require $root . '/lib/Notifications/Workflow/Step/Receiver/Simple_Checkbox.php';
require $root . '/lib/Notifications/Workflow/Step/Receiver/Revisor.php';

use PublishPress\Notifications\Workflow\Step\Receiver\Revisor;

expect_revisor(Revisor::is_available() === false, 'The revisor option stays unavailable without PublishPress Revisions.');

// A nested declaration is created when this line runs, so the check above sees Revisions as inactive.
if (!function_exists('rvy_in_revision_workflow')) {
    function rvy_in_revision_workflow($post)
    {
        return !empty($post->in_revision_workflow);
    }
}

expect_revisor(Revisor::is_available() === true, 'The revisor option is available when Revisions is active.');

$constantProbe = 'define("PUBLISHPRESS_REVISIONS_VERSION", "1.0");'
    . 'require ' . var_export($root . '/lib/Notifications/Traits/Dependency_Injector.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Traits/Metadata.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Workflow/Step/Base.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Workflow/Step/Receiver/Receiver_Interface.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Workflow/Step/Receiver/Base.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Workflow/Step/Receiver/Simple_Checkbox.php', true) . ';'
    . 'require ' . var_export($root . '/lib/Notifications/Workflow/Step/Receiver/Revisor.php', true) . ';'
    . 'echo \\PublishPress\\Notifications\\Workflow\\Step\\Receiver\\Revisor::is_available() ? "yes" : "no";';
$constantResult = shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($constantProbe));
expect_revisor(trim((string)$constantResult) === 'yes', 'The revisor option is available when the Revisions version constant is defined.');

$controller = file_get_contents($root . '/lib/Notifications/Workflow/WorkflowsController.php');
expect_revisor(strpos($controller, 'Receiver\\Revisor') !== false, 'Workflows must register the revisor receiver.');
expect_revisor(strpos($controller, 'Revisor::is_available()') !== false, 'The revisor receiver must be gated on Revisions.');

$revisor = (new ReflectionClass(Revisor::class))->newInstanceWithoutConstructor();
$workflow = (object)['ID' => 10];
$GLOBALS['revisor_meta'] = [
    10 => ['_psppno_to_revisor' => true],
    11 => ['_psppno_to_revisor' => false],
];
$GLOBALS['revisor_posts'] = [
    20 => (object)['ID' => 20, 'post_author' => 7, 'in_revision_workflow' => false],
    30 => (object)['ID' => 30, 'post_author' => 9, 'in_revision_workflow' => true],
    40 => (object)['ID' => 40, 'post_author' => 4, 'in_revision_workflow' => true],
];

$unchanged = [['receiver' => 1, 'group' => 'author']];
$result = $revisor->filter_workflow_receivers(
    $unchanged,
    (object)['ID' => 11],
    ['params' => ['revision_id' => 30]]
);
expect_revisor($result === $unchanged, 'An unchecked revisor option must not add receivers.');

$result = $revisor->filter_workflow_receivers($unchanged, $workflow, ['params' => ['post_id' => 20]]);
expect_revisor($result === $unchanged, 'A published post without a revision must not notify a revisor.');

$result = $revisor->filter_workflow_receivers([], $workflow, ['params' => ['post_id' => 30]]);
expect_revisor(
    $result === [['receiver' => 9, 'group' => 'revisor']],
    'A revision post must notify the user who submitted it.'
);

$result = $revisor->filter_workflow_receivers(
    [],
    $workflow,
    ['params' => ['post_id' => 20, 'revision_id' => 40]]
);
expect_revisor(
    $result === [['receiver' => 4, 'group' => 'revisor']],
    'revision_id identifies the revisor when post_id is the published post.'
);

$GLOBALS['revisor_filter'] = 'editor@example.com';
$result = $revisor->filter_workflow_receivers([], $workflow, ['params' => ['revision_id' => 40]]);
expect_revisor(
    $result === [['receiver' => 'editor@example.com', 'group' => 'revisor', 'channel' => 'email']],
    'An email address returned for the revisor must use the email channel.'
);
unset($GLOBALS['revisor_filter']);

$values = $revisor->filter_receivers_column_value([], 10);
expect_revisor($values === ['Revisor'], 'A selected revisor must show in the workflow list.');
expect_revisor($revisor->filter_receivers_column_value(['Authors'], 11) === ['Authors'], 'An unselected revisor must stay out of the workflow list.');

echo "PASS: revisor receiver resolves the revision submitter and stays gated on Revisions\n";
