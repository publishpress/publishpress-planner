<?php
/**
 * @package PublishPress
 * @author  PublishPress
 *
 * Copyright (c) 2022 PublishPress
 *
 * This file is part of PublishPress
 *
 * PublishPress is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PublishPress is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with PublishPress.  If not, see <http://www.gnu.org/licenses/>.
 */

namespace PublishPress\NotificationsLog;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Event_Data;
use PublishPress\Notifications\Traits\Dependency_Injector;
use WP_List_Table;

global $title;

if (!isset($title)) {
    $title = ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Initialize the admin title only when WordPress has not set it.
}

if (! class_exists('WP_List_Table')) {
    require_once(ABSPATH . 'wp-admin/includes/class-wp-list-table.php');
}

/**
 * Class NotificationsLogTable
 *
 * @package PublishPress\NotificationsLog
 */
class NotificationsLogTable extends WP_List_Table
{
    use Dependency_Injector;

    const POSTS_PER_PAGE = 20;

    const BULK_ACTION_DELETE = 'delete';

    const BULK_ACTION_DELETE_ALL = 'delete_all';

    const BULK_ACTION_TRY_AGAIN = 'try_again';

    /**
     * @var NotificationsLogHandler
     */
    private $logHandler;

    /**
     * NotificationsLogTable constructor.
     *
     * @param $logHandler
     */
    public function __construct($logHandler)
    {
        global $status, $page;

        //Set parent defaults
        parent::__construct(
            [
                'singular' => 'notification_log',     //singular name of the listed records
                'plural' => 'notifications_log',    //plural name of the listed records
                'ajax' => false        //does this table support ajax?
            ]
        );

        $this->logHandler = $logHandler;
        $this->logHandler = $logHandler;
    }

    private function wrapInALink($text, $url, $blankTarget = true)
    {
        if (! $blankTarget) {
            return sprintf('<a href="%s">%s</a>', $url, $text);
        }

        return sprintf(
            '<a target="_blank" rel="noopener noreferrer" href="%s">%s <span class="screen-reader-text">%s</span></a>',
            esc_url($url),
            esc_html($text),
            esc_html__('(opens in a new tab)', 'publishpress')
        );
    }

    /**
     * @param object $item
     * @param string $column_name
     *
     * @return mixed|string|void
     */
    public function column_default($item, $column_name)
    {
        $log = new NotificationsLogModel($item);
        $output = '';

        $log->switchToTheBlog();

        switch ($column_name) {
            case 'event':
                if ($log->workflowId !== null) {
                    $user = get_user_by('id', $log->userId);
                    $userNicename = (! is_wp_error($user) && is_object($user)) ? $user->user_nicename : '';
                    $actionParams = apply_filters('publishpress_notifications_action_params_for_log', '', $log);

                    $output .= apply_filters('publishpress_notifications_event_label', $log->event, $log->event);
                    $output .= '<div class="muted">';
                    $output .= '<div>' . sprintf(
                            /* translators: %s: link to the notification workflow */
                            __('Workflow: %s', 'publishpress'),
                            $this->wrapInALink(
                                $log->workflowTitle,
                                admin_url('post.php?post=' . esc_attr($log->workflowId) . '&action=edit')
                            )
                        ) . '</div>';

                    if (! empty($actionParams)) {
                        $output .= '<div>' . $actionParams . '</div>';
                    }

                    $output .= '<div>' . sprintf(
                            /* translators: 1: link to the user profile, 2: user ID */
                            __('User: %1$s (%2$d)', 'publishpress'),
                            $this->wrapInALink(
                                $userNicename,
                                admin_url('user-edit.php?user_id=' . $log->userId)
                            ),
                            $log->userId
                        ) . '</div>';


                    $output .= '</div>';
                } else {
                    $output .= '-';
                }

                break;

            case 'content':
                if ($log->workflowId !== null) {
                    $summary = Event_Data::get_summary(
                        is_array($log->eventArgs) ? $log->eventArgs : [],
                        $log->postId
                    );
                    $label = isset($summary['label']) ? $summary['label'] : $log->postTitle;
                    $url = isset($summary['url']) ? $summary['url'] : '';

                    $output .= $url
                        ? $this->wrapInALink($label, $url)
                        : esc_html($label);

                    $output .= '<div class="muted">';
                    $output .= '<div>' . sprintf(
                            /* translators: %s: type of the notified content, e.g. Post */
                            __('Object type: %s', 'publishpress'),
                            esc_html(isset($summary['type']) ? $summary['type'] : '')
                        ) . '</div>';
                    if (! empty($summary['id'])) {
                        $output .= '<div>' . sprintf(
                            /* translators: %d: ID of the notified content */
                            __('Object ID: %d', 'publishpress'),
                            absint($summary['id'])
                        ) . '</div>';
                    }

                    if ($log->isFromAnotherBlog()) {
                        /* translators: %d: ID of the site in the network */
                        $output .= '<div>' . sprintf(__('Blog ID: %d', 'publishpress'), $log->blogId) . '</div>';
                    }

                    $output .= '</div>';
                } else {
                    $output .= '-';
                }
                break;

            case 'receiver':
                $privacySettings = LogPrivacy::settings();
                if (! empty($privacySettings['redact_recipient'])) {
                    $output = esc_html__('Recipients redacted', 'publishpress');
                    break;
                }

                if ($log->workflowId !== null) {
                    $receivers = $log->getReceiversByGroup();
                    $receiversCount = 0;

                    $output .= '<ul class="publishpress-notifications-receivers">';
                    foreach ($receivers as $group => $groupReceivers) {
                        $output .= sprintf(
                            '<li class="receiver-title">%s:</li>',
                            apply_filters('publishpress_notifications_receiver_group_label', $group)
                        );

                        $lastSubgroup = null;

                        foreach ($groupReceivers as $receiverData) {
                            $receiver = $receiverData['receiver'];

                            // Do not repeat the same subgroup
                            if (
                                isset($receiverData['subgroup'])
                                && $receiverData['subgroup'] !== $lastSubgroup
                                && ! empty($receiverData['subgroup'])
                            ) {
                                $output .= sprintf(
                                    '<li class="receiver-subgroup"><span>%s</span></li>',
                                    esc_html($receiverData['subgroup'])
                                );

                                $lastSubgroup = $receiverData['subgroup'];
                            }

                            $receiverText = apply_filters(
                                'publishpress_notifications_log_receiver_text',
                                $receiver,
                                $receiverData,
                                $log->workflowId
                            );
                            if (LogPrivacy::REDACTED === (string) $receiverText) {
                                $receiverText = esc_html__('Recipient details unavailable', 'publishpress');
                            }

                            $output .= '<li><span class="receiver-icons">';
                            $messageHasViewableDetails = LogPrivacy::message_content_has_viewable_details($log->content);
                            if (LogPrivacy::current_user_can_view_content() && $messageHasViewableDetails) {
                                $viewAction = $log->status === 'scheduled'
                                    ? __('Preview the message', 'publishpress')
                                    : __('View the message', 'publishpress');
                                $output .= sprintf(
                                    '<button type="button" class="view-log" aria-label="%s" data-id="%d" data-receiver-text="%s" data-receiver="%s" data-channel="%s"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>',
                                    esc_attr(sprintf('%1$s: %2$s', $viewAction, wp_strip_all_tags($receiverText))),
                                    $log->id,
                                    esc_attr(wp_strip_all_tags($receiverText)),
                                    esc_attr($receiverData['receiver']),
                                    esc_attr($receiverData['channel'])
                                );
                            }
                            $output .= sprintf(
                                '<i class="channel-icon %s" aria-hidden="true"></i>',
                                esc_attr(apply_filters('publishpress_notifications_channel_icon_class', $receiverData['channel']))
                            );

                            $output .= '</span><span class="receiver-text">' . wp_kses(
                                $receiverText,
                                [
                                    'span' => [
                                        'class' => true,
                                    ],
                                ]
                            ) . '</span>';
                            $output .= '</li>';

                            $receiversCount++;
                        }
                    }
                    $output .= '</ul>';

                    // Add the slide effect for scheduled notifications
                    if ($receiversCount > 4 && $log->status === 'scheduled') {
                        $receiversId = 'publishpress-notifications-receivers-' . absint($log->id);
                        $showReceivers = sprintf(
                            /* translators: %d: number of receivers. */
                            __('Show %d scheduled recipients', 'publishpress'),
                            $receiversCount
                        );
                        $hideReceivers = sprintf(
                            /* translators: %d: number of receivers. */
                            __('Hide %d scheduled recipients', 'publishpress'),
                            $receiversCount
                        );
                        $output = sprintf(
                            '<button type="button" class="slide-closed-text" aria-expanded="false" aria-controls="%1$s" data-show-label="%2$s" data-hide-label="%3$s"><span class="slide-closed-label">%2$s</span> <span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span></button><div id="%1$s" class="slide" hidden>%4$s</div>',
                            esc_attr($receiversId),
                            esc_attr($showReceivers),
                            esc_attr($hideReceivers),
                            $output
                        );
                    }
                } else {
                    $output .= '-';
                }

                break;

            case
            'status':
                $output .= sprintf(
                    '<div class="publishpress-notifications-status status-%s">',
                    esc_attr($log->status)
                );

                if ($log->status === 'scheduled') {
                    $cronTask = $log->getCronTask();

                    if (false !== $cronTask) {
                        $offset = (int)get_option('gmt_offset', 0) * 60 * 60;
                        $scheduledTime = $cronTask['time'] + $offset;
                        $currentTime = current_time('timestamp');

                        if ($scheduledTime < $currentTime) {
                            $label = __(' Scheduled, but late', 'publishpress');
                        } else {
                            $label = __(' Scheduled', 'publishpress');
                        }

                        $output .= sprintf(
                            '<i class="dashicons dashicons-clock" aria-hidden="true"></i> %s - %s',
                            $label,
                            date_i18n(
                                'Y-m-d H:i:s',
                                $scheduledTime
                            )
                        );
                    } else {
                        $output .= sprintf(
                            '<span class="error"><i class="dashicons dashicons-no" aria-hidden="true"></i> %s</span>',
                            __('Failed', 'publishpress')
                        );

                        $output .= sprintf(
                            '<div class="muted">%s: %s</div>',
                            __('Error', 'publishpress'),
                            __('The notification was set as "Scheduled" but the cron task is not found', 'publishpress')
                        );
                    }
                } else {
                    if ($log->success) {
                        $output .= '<i class="dashicons dashicons-yes-alt" aria-hidden="true"></i> ' . __('Sent', 'publishpress');
                    } else {
                        if ('skipped' == $log->status) {
                            $output .= '<i class="dashicons dashicons-warning" aria-hidden="true"></i> ' . __('Skipped', 'publishpress');
                        } else {
                            $output .= '<i class="dashicons dashicons-no" aria-hidden="true"></i> ' . __('Failed', 'publishpress');
                        }

                        if (! empty($log->error)) {
                            $output .= '<span class="error"> - ' . esc_html($log->error) . '</span>';
                        }
                    }
                }

                $output .= sprintf(
                    '<div class="muted">(%s)</div>',
                    $log->async ? __('asynchronous', 'publishpress') : __('synchronous', 'publishpress')
                );

                $output .= '</div>';

                break;

            default:
                return '';
        }

        if ('scheduled' === $log->status) {
            $output = '<div class="scheduled-wrapper">' . $output . '</div>';
        }

        $log->restoreCurrentBlog();

        return $output;
    }

    /**
     * @param object $item
     *
     * @return string|void
     */
    public function column_cb($item)
    {
        return sprintf(
            '<input type="checkbox" name="%1$s[]" value="%2$s" aria-label="%3$s" />',
            $this->_args['singular'],
            $item->comment_ID,
            esc_attr(
                sprintf(
                    /* translators: %d: notification log entry ID. */
                    __('Select notification log entry %d', 'publishpress'),
                    $item->comment_ID
                )
            )
        );
    }

    /**
     * @param $item
     *
     * @return string
     */
    public function column_date($item)
    {
        $actions = [];
        $log = new NotificationsLogModel($item);
        $nonce = wp_create_nonce('bulk-notifications_log');

        $privacySettings = LogPrivacy::settings();
        $recipientCanBeReplayed = empty($privacySettings['redact_recipient'])
            && ! empty($log->receiver)
            && LogPrivacy::REDACTED !== $log->receiver;

        if (LogCapabilities::current_user_can_manage()) {
            if ('scheduled' === $log->status || ('error' === $log->status && $recipientCanBeReplayed)) {
                $actions['try_again'] = sprintf(
                    '<a href="%s">%s</a>',
                    esc_url(
                        add_query_arg(
                            [
                                'action' => 'try_again',
                                $this->_args['singular'] => $log->id,
                                '_wpnonce' => $nonce,
                            ]
                        )
                    ),
                    __('Reschedule', 'publishpress')
                );
            }

            $actions['delete'] = sprintf(
                '<a href="%s">%s</a>',
                esc_url(
                    add_query_arg(
                        [
                            'action' => 'delete',
                            $this->_args['singular'] => $log->id,
                            '_wpnonce' => $nonce,
                        ]
                    )
                ),
                __('Delete', 'publishpress')
            );
        }

        $additionalText = '';
        if ($log->isFromAnotherBlog()) {
            $log->switchToTheBlog();
            $blog = get_blog_details($log->blogId);
            $additionalText .= '<div class="muted">' . __(
                    'Blog: ',
                    'publishpress'
                ) . $log->blogId . ' - ' . $blog->blogname . '</div>';
            $log->restoreCurrentBlog();
        }

        //Return the title contents
        return sprintf(
            '%1$s <div class="muted">ID: %2$s</div>%4$s%3$s',
            $item->comment_date,
            $item->comment_ID,
            $this->row_actions($actions),
            $additionalText
        );
    }

    /**
     * @return array
     */
    public function get_bulk_actions()
    {
        if (! LogCapabilities::current_user_can_manage()) {
            return [];
        }

        return [
            self::BULK_ACTION_TRY_AGAIN => __('Reschedule', 'publishpress'),
            self::BULK_ACTION_DELETE => __('Delete', 'publishpress'),
            self::BULK_ACTION_DELETE_ALL => __('Delete All', 'publishpress'),
        ];
    }

    public function prepare_items()
    {
        $this->process_bulk_action();

        $currentUserId = get_current_user_id();
        $per_page = get_user_meta($currentUserId, 'logs_per_page', true);
        if (empty($per_page)) {
            $per_page = self::POSTS_PER_PAGE;
        }

        $columns = $this->get_columns();
        $hidden = [];
        $sortable = $this->get_sortable_columns();

        $this->_column_headers = [$columns, $hidden, $sortable];

        $current_page = $this->get_pagenum();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters, sorting and pagination of the Notifications Log
        $request = wp_unslash($_REQUEST);
        $filters = [];
        if (isset($request['status'])) {
            $filters['status'] = static::sanitize_status_filter(
                $request['status'] // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised and allow-listed by sanitize_status_filter()
            );
        }

        if (isset($request['s'])) {
            $filters['search'] = sanitize_text_field($request['s']);
        }

        if (isset($request['workflow_id'])) {
            $filters['workflow_id'] = (int) $request['workflow_id'];
        }

        $postId = null;
        if (isset($request['post_id'])) {
            $postId = (int) $request['post_id'];
        }

        if (isset($request['event'])) {
            $filters['event'] = sanitize_text_field($request['event']);
        }

        if (isset($request['channel'])) {
            $filters['channel'] = sanitize_text_field($request['channel']);
        }

        if (isset($request['date_begin']) && isset($request['date_end'])) {
            $filters['date_begin'] = sanitize_text_field($request['date_begin']);
            $filters['date_end'] = sanitize_text_field($request['date_end']);
        }

        if (isset($request['receiver'])) {
            $filters['receiver'] = sanitize_text_field($request['receiver']);
        }

        $total_items = $this->logHandler->getNotificationLogEntries($postId, null, null, true, $filters);

        $orderBy = (! empty($request['orderby'])) ? sanitize_key($request['orderby']) : 'comment_date'; //If no sort, default to title
        $order = (! empty($request['order'])) ? sanitize_key($request['order']) : 'desc'; //If no order, default to asc
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $this->items = $this->logHandler->getNotificationLogEntries(
            $postId,
            $orderBy,
            $order,
            false,
            $filters,
            $per_page,
            $current_page
        );

        $this->set_pagination_args(
            [
                'total_items' => $total_items,
                'per_page' => $per_page,
                'total_pages' => ceil($total_items / $per_page),
            ]
        );
    }

    /**
     * @return array
     */
    public function get_columns()
    {
        return [
            'cb' => '<input type="checkbox" aria-label="'
                . esc_attr__('Select all notification log entries', 'publishpress')
                . '" />',
            'date' => __('Date', 'publishpress'),
            'event' => __('When to notify?', 'publishpress'),
            'content' => __('For which content?', 'publishpress'),
            'receiver' => __('Who to notify?', 'publishpress'),
            'status' => __('Status', 'publishpress'),
        ];
    }

    /**
     * @return array
     */
    public function get_sortable_columns()
    {
        return [
            'date' => ['date', true],
        ];
    }

    /**
     * Return the available delivery status filters.
     *
     * @return array<string, string>
     */
    public static function get_status_filter_options()
    {
        return [
            'all' => __('All statuses', 'publishpress'),
            'success' => __('Success', 'publishpress'),
            'skipped' => __('Skipped', 'publishpress'),
            'scheduled' => __('Scheduled', 'publishpress'),
            'error' => __('Error', 'publishpress'),
        ];
    }

    /**
     * Sanitize a requested delivery status.
     *
     * @param mixed $status Requested status.
     *
     * @return string
     */
    public static function sanitize_status_filter($status)
    {
        $status = is_scalar($status) ? sanitize_key((string) $status) : 'all';
        $options = static::get_status_filter_options();

        return isset($options[$status]) ? $status : 'all';
    }

    /**
     * Extra controls to be displayed between bulk actions and pagination
     *
     * @param string $which
     *
     * @since 3.1.0
     *
     */
    protected function extra_tablenav($which)
    {
        if ('top' !== $which) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters, read to redraw the filter controls of the Notifications Log

        // Post
        $postId = isset($_GET['post_id']) ? (int)$_GET['post_id'] : 0;
        $selectedOptionEscaped = '';
        if (! empty($postId)) {
            $post = get_post($postId);
            $postTitle = ! empty($post) && ! is_wp_error($post)
                ? $post->post_title
                : __('Deleted post', 'publishpress');

            $selectedOptionEscaped = '<option selected="selected" value="' . esc_attr(
                    $postId
                ) . '">' . esc_html($postTitle) . '</option>';
        }

        echo '<label'
            . ' id="publishpress-notifications-log-post-label"'
            . ' class="screen-reader-text"'
            . ' for="publishpress-notifications-log-post">'
            . esc_html__('Filter by post', 'publishpress')
            . '</label>';
        echo '<select id="publishpress-notifications-log-post" class="filter-posts" name="post_id">' . $selectedOptionEscaped . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the option is built from esc_attr() and esc_html() above

        // Workflow
        $workflowId = isset($_GET['workflow_id']) ? (int)$_GET['workflow_id'] : 0;
        $selectedOptionEscaped = '';
        if (! empty($workflowId)) {
            $workflow = get_post($workflowId);
            $workflowTitle = ! empty($workflow) && ! is_wp_error($workflow)
                ? $workflow->post_title
                : __('Deleted workflow', 'publishpress');

            $selectedOptionEscaped = '<option selected="selected" value="' . esc_attr(
                    $workflowId
                ) . '">' . esc_html($workflowTitle) . '</option>';
        }

        echo '<label'
            . ' id="publishpress-notifications-log-workflow-label"'
            . ' class="screen-reader-text"'
            . ' for="publishpress-notifications-log-workflow">'
            . esc_html__('Filter by notification', 'publishpress')
            . '</label>';
        echo '<select id="publishpress-notifications-log-workflow" class="filter-workflows" name="workflow_id">' . $selectedOptionEscaped . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the option is built from esc_attr() and esc_html() above

        // Event
        $selectedAction = isset($_GET['event']) ? sanitize_text_field(wp_unslash($_GET['event'])) : '';

        echo '<label'
            . ' id="publishpress-notifications-log-event-label"'
            . ' class="screen-reader-text"'
            . ' for="publishpress-notifications-log-event">'
            . esc_html__('Filter by event', 'publishpress')
            . '</label>';
        echo '<select id="publishpress-notifications-log-event" class="filter-actions" name="event">';
        $events = apply_filters('publishpress_notifications_workflow_events', []);

        echo '<option value="">' . esc_html__('All events', 'publishpress') . '</option>';

        foreach ($events as $event) {
            $actionLabel = apply_filters('publishpress_notifications_event_label', $event, $event);
            echo '<option ' . selected(
                    $event,
                    $selectedAction
                ) . ' value="' . esc_attr($event) . '">' . esc_html($actionLabel) . '</option>';
        }
        echo '</select>';

        // Channel
        $selectedChannel = isset($_GET['channel']) ? sanitize_text_field(wp_unslash($_GET['channel'])) : '';

        echo '<label'
            . ' id="publishpress-notifications-log-channel-label"'
            . ' class="screen-reader-text"'
            . ' for="publishpress-notifications-log-channel">'
            . esc_html__('Filter by channel', 'publishpress')
            . '</label>';
        echo '<select id="publishpress-notifications-log-channel" class="filter-channels" name="channel">';
        $channels = apply_filters('psppno_filter_channels', []);

        echo '<option value="">' . esc_html__('All channels', 'publishpress') . '</option>';

        foreach ($channels as $channel) {
            echo '<option ' . selected(
                    $channel->name,
                    $selectedChannel
                ) . ' value="' . esc_attr($channel->name) . '">' . esc_html($channel->label) . '</option>';
        }
        echo '</select>';

        // Status
        $selectedStatus = isset($_GET['status'])
            ? static::sanitize_status_filter(wp_unslash($_GET['status'])) // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised and allow-listed by sanitize_status_filter()
            : 'all';

        echo '<label'
            . ' id="publishpress-notifications-log-status-label"'
            . ' class="screen-reader-text"'
            . ' for="publishpress-notifications-log-status">'
            . esc_html__('Filter by status', 'publishpress')
            . '</label>';
        echo '<select id="publishpress-notifications-log-status" class="filter-statuses" name="status">';
        foreach (static::get_status_filter_options() as $status => $statusLabel) {
            echo '<option'
                . selected($selectedStatus, $status, false)
                . ' value="' . esc_attr($status) . '">'
                . esc_html($statusLabel)
                . '</option>';
        }
        echo '</select>';

        echo '<br clear="all">';

        $dateBegin = isset($_GET['date_begin']) ? sanitize_text_field(wp_unslash($_GET['date_begin'])) : '';
        $dateEnd = isset($_GET['date_end']) ? sanitize_text_field(wp_unslash($_GET['date_end'])) : '';

        echo '<div class="filter-2nd-line">';
        echo '<span class="filter-dates">';
        echo '<label class="screen-reader-text" for="publishpress-notifications-log-date-begin">'
            . esc_html__('From date', 'publishpress')
            . '</label>';
        echo '<input id="publishpress-notifications-log-date-begin" type="text" class="filter-date-begin" name="date_begin" value="' . esc_attr(
                $dateBegin
            ) . '" placeholder="' . esc_attr__(
                'From date',
                'publishpress'
            ) . '" />&nbsp;';
        echo '&nbsp;<label class="screen-reader-text" for="publishpress-notifications-log-date-end">'
            . esc_html__('To date', 'publishpress')
            . '</label>';
        echo '<input id="publishpress-notifications-log-date-end" type="text" class="filter-date-end" name="date_end" value="' . esc_attr(
                $dateEnd
            ) . '" placeholder="' . esc_attr__(
                'To date',
                'publishpress'
            ) . '" />&nbsp;';
        echo '</span>';

        // Receiver
        $receiver = isset($_GET['receiver']) ? sanitize_text_field(wp_unslash($_GET['receiver'])) : '';
        echo '<label class="screen-reader-text" for="publishpress-notifications-log-receiver">'
            . esc_html__('Filter by receiver', 'publishpress')
            . '</label>';
        echo '<input id="publishpress-notifications-log-receiver" type="text" placeholder="' . esc_attr__(
                'All Receivers',
                'publishpress'
            ) . '" name="receiver" value="' . esc_attr($receiver) . '" />';

        echo get_submit_button(__('Filter', 'publishpress'), 'secondary', 'submit', false); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core builds the input and escapes its label

        echo '</div>';
        echo '<br>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
}
