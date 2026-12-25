<?php
/**
 * WordPress runtime coverage for advanced workflow conditions.
 *
 * Run inside a disposable WordPress installation with:
 * wp eval-file wp-content/plugins/publishpress/tests/notifications/runtime-advanced-conditions.php
 */

if (! defined('ABSPATH')) {
    exit(1);
}

use PublishPress\Notifications\Workflow\Advanced_Conditions;

function psppno_runtime_advanced_condition_assert($condition, $message)
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$existingUser = get_user_by('login', 'psppno-condition-actor');
if ($existingUser instanceof WP_User) {
    wp_delete_user($existingUser->ID);
}

foreach (
    get_posts(
        [
            'post_type' => ['post', PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW],
            'post_status' => 'any',
            'posts_per_page' => -1,
            's' => 'Advanced Condition Runtime',
        ]
    )
    as $existingPost
) {
    wp_delete_post($existingPost->ID, true);
}

$userId = wp_insert_user(
    [
        'user_login' => 'psppno-condition-actor',
        'user_pass' => wp_generate_password(24),
        'user_email' => 'psppno-condition-actor@example.com',
        'display_name' => 'Condition Actor',
        'role' => 'editor',
    ]
);
psppno_runtime_advanced_condition_assert(
    ! is_wp_error($userId),
    'Could not create the condition actor.'
);

$postId = wp_insert_post(
    [
        'post_title' => 'Advanced Condition Runtime Content',
        'post_status' => 'publish',
        'post_type' => 'post',
        'post_author' => $userId,
    ]
);
psppno_runtime_advanced_condition_assert(
    $postId > 0,
    'Could not create the condition content.'
);

$workflowId = wp_insert_post(
    [
        'post_title' => 'Advanced Condition Runtime Workflow',
        'post_status' => 'publish',
        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
    ]
);
psppno_runtime_advanced_condition_assert(
    $workflowId > 0,
    'Could not create the condition workflow.'
);
// Private user fields, such as the login, resolve only when the last editor can list users.
update_post_meta($workflowId, '_edit_last', 1);

$settings = [
    'enabled' => 1,
    'relation' => 'all',
    'groups' => [
        [
            'relation' => 'all',
            'rules' => [
                [
                    'left' => '[psppno_post id]',
                    'operator' => 'greater_than',
                    'right' => '0',
                ],
                [
                    'left' => '[psppno_actor login]',
                    'operator' => 'equals',
                    'right' => 'psppno-condition-actor',
                ],
            ],
        ],
    ],
];
$manager = new Advanced_Conditions();
$workflow = get_post($workflowId);

wp_set_current_user(1);
$_POST['publishpress_notif']['advanced_conditions'] = $settings;
$manager->save_settings($workflowId, $workflow);
unset($_POST['publishpress_notif']['advanced_conditions']);
$savedSettings = get_post_meta(
    $workflowId,
    Advanced_Conditions::META_KEY,
    true
);
psppno_runtime_advanced_condition_assert(
    isset($savedSettings['groups'][0]['rules'][0]['operator'])
    && 'greater_than' === $savedSettings['groups'][0]['rules'][0]['operator'],
    'The workflow editor settings were not persisted.'
);

ob_start();
$manager->render_metabox($workflow);
$metabox = ob_get_clean();
psppno_runtime_advanced_condition_assert(
    false !== strpos($metabox, 'data-ppnotif-condition-builder')
    && false !== strpos(
        $metabox,
        'publishpress_notif[advanced_conditions][groups][0][rules][0][left]'
    ),
    'The condition builder did not render its persisted rule.'
);

$eventArgs = [
    'event' => 'post_update',
    'user_id' => $userId,
    'params' => [
        'post_id' => $postId,
        'new_status' => 'publish',
        'old_status' => 'draft',
    ],
];

psppno_runtime_advanced_condition_assert(
    $manager->filter_should_run_workflow(true, $workflow, $eventArgs),
    'Shortcode-backed ALL conditions should pass.'
);

$settings['groups'][0]['rules'][1]['right'] = 'another-user';
update_post_meta($workflowId, Advanced_Conditions::META_KEY, $settings);
psppno_runtime_advanced_condition_assert(
    ! $manager->filter_should_run_workflow(true, $workflow, $eventArgs),
    'A failed rule in an ALL group should stop the workflow.'
);

$settings['relation'] = 'any';
$settings['groups'][] = [
    'relation' => 'all',
    'rules' => [
        [
            'left' => '[psppno_post title]',
            'operator' => 'starts_with',
            'right' => 'Advanced Condition',
        ],
    ],
];
update_post_meta($workflowId, Advanced_Conditions::META_KEY, $settings);
psppno_runtime_advanced_condition_assert(
    $manager->filter_should_run_workflow(true, $workflow, $eventArgs),
    'ANY group logic should pass when a later shortcode-backed group passes.'
);

$settings['enabled'] = 0;
update_post_meta($workflowId, Advanced_Conditions::META_KEY, $settings);
psppno_runtime_advanced_condition_assert(
    $manager->filter_should_run_workflow(true, $workflow, $eventArgs),
    'Disabled conditions should preserve the prior workflow decision.'
);

wp_delete_post($workflowId, true);
wp_delete_post($postId, true);
wp_delete_user($userId);

echo "Advanced-condition runtime tests passed.\n";
