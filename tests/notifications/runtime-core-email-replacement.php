<?php
/**
 * Disposable WordPress runtime test for core-email replacements.
 *
 * Run inside a WordPress installation with:
 * wp eval-file tests/runtime-core-email-replacement.php
 */

if (! defined('ABSPATH')) {
    exit;
}

use PublishPress\Notifications\Core_Email_Replacement;

function ppnotif_core_email_assert($condition, $message)
{
    if (! $condition) {
        WP_CLI::error($message);
    }
}

function ppnotif_create_core_email_workflow($type, $eventMetaKey, $status = 'publish')
{
    $workflowId = wp_insert_post(
        [
            'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'post_status' => $status,
            'post_title' => 'Runtime core email replacement: ' . $type,
        ],
        true
    );
    ppnotif_core_email_assert(
        ! is_wp_error($workflowId),
        "Could not create the {$type} runtime workflow."
    );

    update_post_meta($workflowId, Core_Email_Replacement::META_KEY_TYPE, $type);
    update_post_meta($workflowId, $eventMetaKey, '1');

    return (int) $workflowId;
}

$workflows = [
    'new_user_admin' => [
        ppnotif_create_core_email_workflow(
            'new_user_admin',
            '_psppno_evtuserregistered'
        ),
        '_psppno_evtuserregistered',
    ],
    'password_changed_user' => [
        ppnotif_create_core_email_workflow(
            'password_changed_user',
            '_psppno_evtuserpasswordchanged'
        ),
        '_psppno_evtuserpasswordchanged',
    ],
    'password_changed_admin' => [
        ppnotif_create_core_email_workflow(
            'password_changed_admin',
            '_psppno_evtuserpasswordchanged'
        ),
        '_psppno_evtuserpasswordchanged',
    ],
    'comment_moderation' => [
        ppnotif_create_core_email_workflow(
            'comment_moderation',
            '_psppno_evtcommentmoderation'
        ),
        '_psppno_evtcommentmoderation',
    ],
    'comment_author' => [
        ppnotif_create_core_email_workflow(
            'comment_author',
            '_psppno_evtcommentadded'
        ),
        '_psppno_evtcommentadded',
    ],
    'plugin_update_success' => [
        ppnotif_create_core_email_workflow(
            'plugin_update_success',
            '_psppno_evtpluginupdated'
        ),
        '_psppno_evtpluginupdated',
    ],
    'core_update_success' => [
        ppnotif_create_core_email_workflow(
            'core_update_success',
            '_psppno_evtcoreupdated'
        ),
        '_psppno_evtcoreupdated',
    ],
    'theme_update_success' => [
        ppnotif_create_core_email_workflow(
            'theme_update_success',
            '_psppno_evtthemeupdated',
            'draft'
        ),
        '_psppno_evtthemeupdated',
    ],
];

$manager = new Core_Email_Replacement();

ppnotif_core_email_assert(
    true === $manager->filter_new_user_admin_email(true, null),
    'A replacement suppressed core email before its workflow matched.'
);

foreach ($workflows as $type => $workflowData) {
    $manager->track_matching_workflow(
        'theme_update_success' !== $type,
        get_post($workflowData[0]),
        ['event_key' => $workflowData[1]]
    );
}

ppnotif_core_email_assert(
    false === $manager->filter_new_user_admin_email(true, null),
    'The matching new-user administrator replacement was not active.'
);
ppnotif_core_email_assert(
    false === $manager->filter_password_change_email(true, [], []),
    'The published user password-change replacement was not active.'
);
ppnotif_core_email_assert(
    false === $manager->filter_comment_moderator_email(true, 0),
    'The published comment-moderation replacement was not active.'
);
ppnotif_core_email_assert(
    false === $manager->filter_comment_author_email(true, 0),
    'The published comment-author replacement was not active.'
);

$successfulUpdate = [(object) ['result' => true]];
$failedUpdate = [(object) ['result' => new WP_Error('runtime_failure')]];
ppnotif_core_email_assert(
    false === $manager->filter_plugin_update_email(true, $successfulUpdate),
    'The successful plugin-update replacement was not active.'
);
ppnotif_core_email_assert(
    true === $manager->filter_plugin_update_email(true, $failedUpdate),
    'A failed plugin update incorrectly suppressed the WordPress email.'
);
ppnotif_core_email_assert(
    false === $manager->filter_core_update_email(
        true,
        'success',
        (object) [],
        true
    ),
    'The successful WordPress core-update replacement was not active.'
);
ppnotif_core_email_assert(
    true === $manager->filter_core_update_email(
        true,
        'critical',
        (object) [],
        new WP_Error('runtime_failure')
    ),
    'A critical WordPress update email was incorrectly suppressed.'
);
ppnotif_core_email_assert(
    true === $manager->filter_theme_update_email(true, $successfulUpdate),
    'A draft replacement workflow incorrectly suppressed WordPress email.'
);

$corePasswordCallbackWasRegistered = (bool) has_action(
    'after_password_reset',
    'wp_password_change_notification'
);
$manager->disable_password_change_admin_email(null, '');
ppnotif_core_email_assert(
    false === has_action('after_password_reset', 'wp_password_change_notification'),
    'The password-change administrator email callback was not disabled.'
);
$manager->restore_password_change_admin_email(null, '');
ppnotif_core_email_assert(
    (bool) has_action('after_password_reset', 'wp_password_change_notification')
        === $corePasswordCallbackWasRegistered,
    'The password-change administrator callback was not restored.'
);

foreach ($workflows as $workflowData) {
    wp_delete_post($workflowData[0], true);
}

WP_CLI::success('Core email replacement runtime tests passed.');
