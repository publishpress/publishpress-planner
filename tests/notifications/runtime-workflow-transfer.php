<?php
/**
 * Disposable WordPress runtime test for workflow transfers.
 *
 * Run inside a WordPress installation with:
 * wp eval-file tests/runtime-workflow-transfer.php
 */

if (! defined('ABSPATH')) {
    exit;
}

function ppnotif_runtime_assert($condition, $message)
{
    if (! $condition) {
        WP_CLI::error($message);
    }
}

function ppnotif_private_method($object, $method)
{
    $reflection = new ReflectionMethod($object, $method);
    if (PHP_VERSION_ID < 80100) {
        $reflection->setAccessible(true);
    }

    return $reflection;
}

wp_set_current_user(1);

$sourceId = wp_insert_post(
    [
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
        'post_status' => 'publish',
        'post_title' => 'Runtime transfer test',
    ],
    true
);
ppnotif_runtime_assert(! is_wp_error($sourceId), 'Could not create the source notification.');

add_post_meta($sourceId, '_psppno_contsubject', 'Updated: [psppno_post title]');
add_post_meta($sourceId, '_psppno_torolelist', ['editor', 'administrator']);
add_post_meta($sourceId, '_psppno_is_default_workflow', 1);
add_post_meta($sourceId, '_psppno_runtime_object', ['nested' => new ArrayObject(['unsafe'])]);

// Store a cut-off serialized value directly, as add_post_meta() would serialize it again.
$GLOBALS['wpdb']->insert(
    $GLOBALS['wpdb']->postmeta,
    [
        'post_id' => $sourceId,
        'meta_key' => '_psppno_runtime_damaged',
        'meta_value' => 'a:1:{i:0;s:99:"editor";}',
    ]
);
wp_cache_delete($sourceId, 'post_meta');

$transfer = new PublishPress\Notifications\Admin\Workflow_Transfer();
$duplicateMethod = ppnotif_private_method($transfer, 'duplicate_workflow');
$duplicateId = $duplicateMethod->invoke($transfer, get_post($sourceId));

ppnotif_runtime_assert(! is_wp_error($duplicateId), 'Duplication returned an error.');
ppnotif_runtime_assert('draft' === get_post_status($duplicateId), 'A duplicate must be a draft.');
ppnotif_runtime_assert(
    'Runtime transfer test (Copy)' === get_the_title($duplicateId),
    'The duplicate title was not generated correctly.'
);
ppnotif_runtime_assert(
    'Updated: [psppno_post title]' === get_post_meta($duplicateId, '_psppno_contsubject', true),
    'The duplicate did not retain scalar notification metadata.'
);
ppnotif_runtime_assert(
    ['editor', 'administrator'] === get_post_meta($duplicateId, '_psppno_torolelist', true),
    'The duplicate did not retain array notification metadata.'
);
ppnotif_runtime_assert(
    '' === get_post_meta($duplicateId, '_psppno_is_default_workflow', true),
    'A duplicate must not inherit the internal default-workflow marker.'
);

foreach (['_psppno_runtime_object', '_psppno_runtime_damaged'] as $skippedKey) {
    ppnotif_runtime_assert(
        ! metadata_exists('post', $duplicateId, $skippedKey),
        'The duplicate copied unsafe or damaged metadata: ' . $skippedKey
    );
}

$exportMethod = ppnotif_private_method($transfer, 'export_workflow');
$record = $exportMethod->invoke($transfer, get_post($sourceId));
ppnotif_runtime_assert(
    [['editor', 'administrator']] === $record['meta']['_psppno_torolelist'],
    'The export did not retain array notification metadata.'
);
foreach (['_psppno_runtime_object', '_psppno_runtime_damaged'] as $skippedKey) {
    ppnotif_runtime_assert(
        ! isset($record['meta'][$skippedKey]),
        'The export contained unsafe or damaged metadata: ' . $skippedKey
    );
}
ppnotif_runtime_assert(
    ! isset($record['meta']['_psppno_is_default_workflow']),
    'The export contained the internal default-workflow marker.'
);

$payload = wp_json_encode(
    [
        'schema' => PublishPress\Notifications\Admin\Workflow_Transfer::SCHEMA,
        'schema_version' => PublishPress\Notifications\Admin\Workflow_Transfer::SCHEMA_VERSION,
        'workflows' => [$record],
    ]
);
$validateMethod = ppnotif_private_method($transfer, 'validate_import_json');
$validated = $validateMethod->invoke($transfer, $payload);
ppnotif_runtime_assert(! is_wp_error($validated), 'The exported JSON failed its own validation.');

$importMethod = ppnotif_private_method($transfer, 'import_workflows');
$importedIds = $importMethod->invoke($transfer, $validated);
ppnotif_runtime_assert(! is_wp_error($importedIds), 'The validated export could not be imported.');
ppnotif_runtime_assert(1 === count($importedIds), 'The import created an unexpected number of notifications.');
ppnotif_runtime_assert('draft' === get_post_status($importedIds[0]), 'An import must be a draft.');
ppnotif_runtime_assert(
    ['editor', 'administrator'] === get_post_meta($importedIds[0], '_psppno_torolelist', true),
    'The import did not retain array notification metadata.'
);

$unsafePayload = wp_json_encode(
    [
        'schema' => PublishPress\Notifications\Admin\Workflow_Transfer::SCHEMA,
        'schema_version' => PublishPress\Notifications\Admin\Workflow_Transfer::SCHEMA_VERSION,
        'workflows' => [
            [
                'title' => 'Unsafe notification',
                'meta' => [
                    '_psppno_contsubject' => ['O:8:"stdClass":0:{}'],
                ],
            ],
        ],
    ]
);
$unsafeResult = $validateMethod->invoke($transfer, $unsafePayload);
ppnotif_runtime_assert(
    is_wp_error($unsafeResult) && 'import_invalid_workflows' === $unsafeResult->get_error_code(),
    'The importer accepted a serialized object value.'
);

WP_CLI::success('Workflow duplication and JSON transfer runtime tests passed.');
