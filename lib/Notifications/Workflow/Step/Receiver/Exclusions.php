<?php
/**
 * @package     PublishPress\Notifications
 * @author      PublishPress <help@publishpress.com>
 * @copyright   Copyright (c) 2026 PublishPress. All rights reserved.
 * @license     GPLv2 or later
 * @since       1.0.9
 */

namespace PublishPress\Notifications\Workflow\Step\Receiver;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Workflow\Step\Base as Base_Step;
use PublishPress\Notifications\Workflow\Step\Channel\Email as Email_Channel;

class Exclusions extends Base_Step implements Receiver_Interface
{
    const META_KEY_USERS = '_psppno_excluded_users';

    const META_KEY_ROLES = '_psppno_excluded_roles';

    const META_KEY_EMAILS = '_psppno_excluded_emails';

    /**
     * Register exclusion controls after positive receiver controls.
     */
    public function __construct()
    {
        $this->attr_prefix = 'receiver';
        $this->name = 'exclusions';
        $this->label = __('Except for', 'publishpress');
        $this->view_name = 'workflow_receiver_exclusions_field';

        parent::__construct();

        add_filter(
            'publishpress_notif_workflow_metabox_context_receiver_exclusions',
            [$this, 'filter_workflow_metabox_context']
        );
        add_filter(
            'publishpress_notif_run_workflow_receivers',
            [$this, 'filter_workflow_receivers'],
            1000,
            3
        );
        add_filter(
            'psppno_receivers_column_value',
            [$this, 'filter_receivers_column_value'],
            1000,
            2
        );
    }

    /**
     * Build the exclusion selector context.
     *
     * @param array $templateContext Template context.
     *
     * @return array
     */
    public function filter_workflow_metabox_context($templateContext)
    {
        $selectedUsers = array_map(
            'absint',
            (array) $this->get_metadata(static::META_KEY_USERS)
        );
        $selectedRoles = array_map(
            'sanitize_key',
            (array) $this->get_metadata(static::META_KEY_ROLES)
        );
        $selectedEmails = Email_Channel::sanitize_email_list(
            (array) $this->get_metadata(static::META_KEY_EMAILS)
        );
        $userArgs = [
            'fields' => ['ID', 'display_name', 'user_email'],
            'orderby' => 'display_name',
            'order' => 'ASC',
        ];
        $userArgs = apply_filters(
            'publishpress_notifications_exclusion_users_query_args',
            $userArgs
        );

        $templateContext['users'] = get_users($userArgs);
        $templateContext['roles'] = get_editable_roles();
        $templateContext['selected_users'] = $selectedUsers;
        $templateContext['selected_roles'] = $selectedRoles;
        $templateContext['selected_emails'] = implode("\n", $selectedEmails);
        $templateContext['user_input_name'] = 'publishpress_notif[receiver_excluded_users][]';
        $templateContext['role_input_name'] = 'publishpress_notif[receiver_excluded_roles][]';
        $templateContext['email_input_name'] = 'publishpress_notif[receiver_excluded_emails]';

        return $templateContext;
    }

    /**
     * Save excluded users, roles, and external addresses.
     *
     * @param int      $id Workflow post ID.
     * @param \WP_Post $post Workflow post.
     *
     * @return void
     */
    public function save_metabox_data($id, $post)
    {
        if (! current_user_can('edit_post', $id)) {
            return;
        }

        $settings = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in PP_Improved_Notifications::save_meta_boxes() before publishpress_notif_save_workflow_metadata fires.
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
        ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Unslashed only; the user IDs and roles are sanitised below.
            $settings = wp_unslash($_POST['publishpress_notif']);
        }
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        $users = isset($settings['receiver_excluded_users'])
            ? array_values(
                array_unique(
                    array_filter(
                        array_map('absint', (array) $settings['receiver_excluded_users'])
                    )
                )
            )
            : [];
        $roles = isset($settings['receiver_excluded_roles'])
            ? array_values(
                array_unique(
                    array_filter(
                        array_map('sanitize_key', (array) $settings['receiver_excluded_roles'])
                    )
                )
            )
            : [];
        $emails = Email_Channel::sanitize_email_list(
            isset($settings['receiver_excluded_emails'])
                ? $settings['receiver_excluded_emails']
                : ''
        );

        $this->replace_metadata($id, static::META_KEY_USERS, $users);
        $this->replace_metadata($id, static::META_KEY_ROLES, $roles);
        $this->replace_metadata($id, static::META_KEY_EMAILS, $emails);
    }

    /**
     * Remove excluded receivers after all positive receiver controls run.
     *
     * @param array    $receivers Existing receivers.
     * @param \WP_Post $workflow Workflow post.
     * @param array    $args Event arguments.
     *
     * @return array
     */
    public function filter_workflow_receivers($receivers, $workflow, $args)
    {
        $excludedUserIds = array_map(
            'absint',
            get_post_meta($workflow->ID, static::META_KEY_USERS)
        );
        $excludedRoles = array_map(
            'sanitize_key',
            get_post_meta($workflow->ID, static::META_KEY_ROLES)
        );

        if (! empty($excludedRoles)) {
            $roleUsers = get_users(
                [
                    'role__in' => array_values(array_unique($excludedRoles)),
                    'fields' => 'ID',
                ]
            );

            foreach ((array) $roleUsers as $roleUser) {
                $excludedUserIds[] = is_object($roleUser)
                    ? absint($roleUser->ID)
                    : absint($roleUser);
            }
        }

        $excludedUserIds = array_values(
            array_unique(
                array_filter($excludedUserIds)
            )
        );
        $excludedEmails = array_map(
            'strtolower',
            Email_Channel::sanitize_email_list(
                get_post_meta($workflow->ID, static::META_KEY_EMAILS)
            )
        );

        /**
         * Filters the resolved user IDs excluded from a workflow.
         *
         * @param array    $excludedUserIds User IDs.
         * @param \WP_Post $workflow Workflow post.
         * @param array    $args Event arguments.
         */
        $excludedUserIds = apply_filters(
            'publishpress_notifications_excluded_receiver_user_ids',
            $excludedUserIds,
            $workflow,
            $args
        );
        $excludedUserIds = array_values(
            array_unique(
                array_filter(
                    array_map('absint', (array) $excludedUserIds)
                )
            )
        );

        /**
         * Filters the resolved email addresses excluded from a workflow.
         *
         * @param array    $excludedEmails Lowercase email addresses.
         * @param \WP_Post $workflow Workflow post.
         * @param array    $args Event arguments.
         */
        $excludedEmails = apply_filters(
            'publishpress_notifications_excluded_receiver_emails',
            $excludedEmails,
            $workflow,
            $args
        );
        $excludedEmails = array_map(
            'strtolower',
            Email_Channel::sanitize_email_list($excludedEmails)
        );

        if (empty($excludedUserIds) && empty($excludedEmails)) {
            return $receivers;
        }

        $receivers = array_filter(
            (array) $receivers,
            function ($receiverData) use ($excludedUserIds, $excludedEmails) {
                if (! is_array($receiverData) || ! isset($receiverData['receiver'])) {
                    return true;
                }

                $receiver = $receiverData['receiver'];
                $userId = $this->get_receiver_user_id($receiver);
                if ($userId > 0 && in_array($userId, $excludedUserIds, true)) {
                    return false;
                }

                $email = $this->get_receiver_email($receiver, $userId);
                if ('' !== $email && in_array($email, $excludedEmails, true)) {
                    return false;
                }

                if ('' !== $email) {
                    $emailUserId = email_exists($email);
                    if (
                        $emailUserId
                        && in_array((int) $emailUserId, $excludedUserIds, true)
                    ) {
                        return false;
                    }
                }

                return true;
            }
        );

        /**
         * Filters workflow receivers after exclusions have been applied.
         *
         * @param array    $receivers Remaining receivers.
         * @param \WP_Post $workflow Workflow post.
         * @param array    $args Event arguments.
         */
        return apply_filters(
            'publishpress_notifications_receivers_after_exclusions',
            array_values($receivers),
            $workflow,
            $args
        );
    }

    /**
     * Show exclusion counts in the workflow receiver column.
     *
     * @param array $values Existing column values.
     * @param int   $postId Workflow post ID.
     *
     * @return array
     */
    public function filter_receivers_column_value($values, $postId)
    {
        $userCount = count(get_post_meta($postId, static::META_KEY_USERS));
        $roleCount = count(get_post_meta($postId, static::META_KEY_ROLES));
        $emailCount = count(get_post_meta($postId, static::META_KEY_EMAILS));
        $count = $userCount + $roleCount + $emailCount;

        if ($count > 0) {
            $values[] = sprintf(
                /* translators: %d: number of exclusion rules. */
                _n('Except for %d rule', 'Except for %d rules', $count, 'publishpress'),
                $count
            );
        }

        return $values;
    }

    /**
     * Replace a repeated workflow metadata list.
     *
     * @param int    $postId Workflow post ID.
     * @param string $metaKey Metadata key.
     * @param array  $values Values to save.
     *
     * @return void
     */
    private function replace_metadata($postId, $metaKey, $values)
    {
        delete_post_meta($postId, $metaKey);

        foreach ($values as $value) {
            add_post_meta($postId, $metaKey, $value);
        }
    }

    /**
     * Resolve a user ID from receiver data.
     *
     * @param mixed $receiver Receiver value.
     *
     * @return int
     */
    private function get_receiver_user_id($receiver)
    {
        if (is_numeric($receiver)) {
            return absint($receiver);
        }

        if (is_object($receiver)) {
            if (isset($receiver->ID)) {
                return absint($receiver->ID);
            }
            if (isset($receiver->id)) {
                return absint($receiver->id);
            }
        }

        return 0;
    }

    /**
     * Resolve a lowercase email address from receiver data.
     *
     * @param mixed $receiver Receiver value.
     * @param int   $userId Resolved user ID.
     *
     * @return string
     */
    private function get_receiver_email($receiver, $userId)
    {
        if ($userId > 0) {
            $user = get_userdata($userId);

            return $user && is_email($user->user_email)
                ? strtolower(sanitize_email($user->user_email))
                : '';
        }

        if (! is_scalar($receiver)) {
            return '';
        }

        $email = sanitize_email((string) $receiver);

        return is_email($email) ? strtolower($email) : '';
    }
}
