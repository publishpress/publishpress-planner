<?php
/**
 * Bounded delivery health summaries for the Notifications Log.
 *
 * @package PublishPress\NotificationsLog
 */

namespace PublishPress\NotificationsLog;

use PublishPress\Notifications\Admin\Navigation;

defined('ABSPATH') || exit;

/**
 * Render delivery health summaries without loading message or recipient data.
 */
class DeliveryHealthDashboard
{
    const MAX_ROWS = 5000;

    const MAX_WORKFLOWS = 200;

    /**
     * Render the dashboard and its filters.
     */
    public function render()
    {
        if (! LogCapabilities::current_user_can_view()) {
            wp_die(esc_html__('You do not have permission to view notification delivery health.', 'publishpress'));
        }

        $filters = $this->get_filters();
        $completed = $this->get_rows($filters, ['sent', 'error', 'skipped']);
        $pending = $this->get_rows($filters, ['scheduled']);
        $summary = $this->summarize($completed['rows'], $pending['rows']);
        $summary['sampled'] = $completed['sampled'] || $pending['sampled'];

        $this->render_filters($filters);
        $this->render_summary($summary, $filters);
    }

    /**
     * Read and validate the dashboard filters.
     *
     * @return array<string, mixed>
     */
    private function get_filters()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only dashboard filters.
        $range = isset($_GET['health_range']) && is_scalar($_GET['health_range'])
            ? absint(wp_unslash($_GET['health_range']))
            : 30;
        $workflowId = isset($_GET['health_workflow']) && is_scalar($_GET['health_workflow'])
            ? absint(wp_unslash($_GET['health_workflow']))
            : 0;
        $channel = isset($_GET['health_channel']) && is_scalar($_GET['health_channel'])
            ? sanitize_key(wp_unslash($_GET['health_channel']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $range = in_array($range, [7, 30, 90], true) ? $range : 30;
        if ($workflowId && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== get_post_type($workflowId)) {
            $workflowId = 0;
        }

        $now = time();

        return [
            'range' => $range,
            'workflow_id' => $workflowId,
            'channel' => $channel,
            'now' => $now,
            'cutoff' => gmdate('Y-m-d H:i:s', $now - ($range * DAY_IN_SECONDS)),
        ];
    }

    /**
     * Fetch only summary fields for a bounded number of matching log entries.
     *
     * @param array<string, mixed> $filters Dashboard filters.
     * @param string[]             $statuses Log statuses to include.
     * @return array{rows: array<int, array<string, mixed>>, sampled: bool}
     */
    private function get_rows($filters, $statuses)
    {
        global $wpdb;

        $statusKey = NotificationsLogModel::META_NOTIF_STATUS;
        $successKey = NotificationsLogModel::META_NOTIF_SUCCESS;
        $workflowKey = NotificationsLogModel::META_NOTIF_WORKFLOW_ID;
        $channelKey = NotificationsLogModel::META_NOTIF_CHANNEL;
        $latencyKey = NotificationsLogModel::META_NOTIF_DELIVERY_LATENCY_MS;
        $retryAttemptKey = NotificationsLogModel::META_NOTIF_RETRY_ATTEMPT;
        $metaKeys = [$statusKey, $successKey, $workflowKey, $channelKey, $latencyKey, $retryAttemptKey];
        $metaPlaceholders = implode(', ', array_fill(0, count($metaKeys), '%s'));
        $statusPlaceholders = implode(', ', array_fill(0, count($statuses), '%s'));

        $query = "SELECT c.comment_ID, c.comment_date_gmt,
                    MAX(CASE WHEN cm.meta_key = %s THEN cm.meta_value END) AS log_status,
                    MAX(CASE WHEN cm.meta_key = %s THEN cm.meta_value END) AS success,
                    MAX(CASE WHEN cm.meta_key = %s THEN CAST(cm.meta_value AS UNSIGNED) END) AS workflow_id,
                    MAX(CASE WHEN cm.meta_key = %s THEN cm.meta_value END) AS channel,
                    MAX(CASE WHEN cm.meta_key = %s THEN CAST(cm.meta_value AS UNSIGNED) END) AS latency_ms,
                    MAX(CASE WHEN cm.meta_key = %s THEN CAST(cm.meta_value AS UNSIGNED) END) AS retry_attempt
                FROM (
                    SELECT source.comment_ID, source.comment_date_gmt
                    FROM {$wpdb->comments} AS source
                    WHERE source.comment_type = %s
                        AND source.comment_approved = %s
                        AND source.comment_date_gmt >= %s
                        AND source.comment_date_gmt <= %s
                        AND EXISTS (
                            SELECT 1 FROM {$wpdb->commentmeta} AS status_meta
                            WHERE status_meta.comment_id = source.comment_ID
                                AND status_meta.meta_key = %s
                                AND status_meta.meta_value IN ({$statusPlaceholders})
                        )
                        AND (%d = 0 OR EXISTS (
                            SELECT 1 FROM {$wpdb->commentmeta} AS workflow_meta
                            WHERE workflow_meta.comment_id = source.comment_ID
                                AND workflow_meta.meta_key = %s
                                AND workflow_meta.meta_value = %s
                        ))
                        AND (%s = '' OR EXISTS (
                            SELECT 1 FROM {$wpdb->commentmeta} AS channel_meta
                            WHERE channel_meta.comment_id = source.comment_ID
                                AND channel_meta.meta_key = %s
                                AND channel_meta.meta_value = %s
                        ))
                    ORDER BY source.comment_date_gmt DESC
                    LIMIT %d
                ) AS c
                INNER JOIN {$wpdb->commentmeta} AS cm ON cm.comment_id = c.comment_ID
                WHERE cm.meta_key IN ({$metaPlaceholders})
                GROUP BY c.comment_ID
                ORDER BY c.comment_date_gmt DESC
                ";

        $args = array_merge(
            $metaKeys,
            [
                NotificationsLogModel::COMMENT_TYPE,
                NotificationsLogModel::COMMENT_ACTIVE,
                $filters['cutoff'],
                gmdate('Y-m-d H:i:s', $filters['now']),
                $statusKey,
            ],
            $statuses,
            [
                $filters['workflow_id'],
                $workflowKey,
                (string) $filters['workflow_id'],
                $filters['channel'],
                $channelKey,
                $filters['channel'],
                self::MAX_ROWS + 1,
            ],
            $metaKeys
        );

        $rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- bounded aggregate input over comment-based logs; no message content or recipient data is selected
            $wpdb->prepare($query, $args), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- All values are parameterized; table names use trusted WordPress database properties.
            ARRAY_A
        );
        $rows = is_array($rows) ? $rows : [];
        $sampled = count($rows) > self::MAX_ROWS;

        return [
            'rows' => array_slice($rows, 0, self::MAX_ROWS),
            'sampled' => $sampled,
        ];
    }

    /**
     * Summarize bounded result sets in memory.
     *
     * @param array<int, array<string, mixed>> $completed Completed logs.
     * @param array<int, array<string, mixed>> $pending Pending logs.
     * @return array<string, mixed>
     */
    private function summarize($completed, $pending)
    {
        $summary = [
            'attempts' => 0,
            'successful' => 0,
            'failed' => 0,
            'success_rate' => null,
            'pending' => count($pending),
            'oldest_queue_age' => 0,
            'average_latency_ms' => null,
            'latency_samples' => 0,
            'retry_attempts' => 0,
            'retry_waiting' => 0,
            'failed_retry_attempts' => 0,
            'failures_by_channel' => [],
            'failures_by_workflow' => [],
        ];

        foreach ($completed as $row) {
            $status = isset($row['log_status']) ? (string) $row['log_status'] : '';
            $retryAttempt = isset($row['retry_attempt']) ? absint($row['retry_attempt']) : 0;

            if ('skipped' !== $status && in_array($status, ['sent', 'error'], true)) {
                $summary['attempts']++;
                if ('sent' === $status && in_array((string) $row['success'], ['1', 'true'], true)) {
                    $summary['successful']++;
                } elseif ('error' === $status) {
                    $summary['failed']++;
                    $channel = ! empty($row['channel']) ? sanitize_key($row['channel']) : 'unknown';
                    $workflowId = isset($row['workflow_id']) ? absint($row['workflow_id']) : 0;
                    $summary['failures_by_channel'][$channel] = isset($summary['failures_by_channel'][$channel])
                        ? $summary['failures_by_channel'][$channel] + 1
                        : 1;
                    $summary['failures_by_workflow'][$workflowId] = isset($summary['failures_by_workflow'][$workflowId])
                        ? $summary['failures_by_workflow'][$workflowId] + 1
                        : 1;

                    if ($retryAttempt > 0) {
                        $summary['failed_retry_attempts']++;
                    }
                }

                if ($retryAttempt > 0) {
                    $summary['retry_attempts']++;
                }

                if (isset($row['latency_ms']) && '' !== (string) $row['latency_ms'] && is_numeric($row['latency_ms'])) {
                    $summary['latency_total_ms'] = isset($summary['latency_total_ms'])
                        ? $summary['latency_total_ms'] + max(0, (float) $row['latency_ms'])
                        : max(0, (float) $row['latency_ms']);
                    $summary['latency_samples']++;
                }
            }
        }

        if ($summary['attempts'] > 0) {
            $summary['success_rate'] = ($summary['successful'] / $summary['attempts']) * 100;
        }
        if ($summary['latency_samples'] > 0) {
            $summary['average_latency_ms'] = $summary['latency_total_ms'] / $summary['latency_samples'];
        }
        unset($summary['latency_total_ms']);

        $now = time();
        foreach ($pending as $row) {
            $created = isset($row['comment_date_gmt']) ? strtotime($row['comment_date_gmt'] . ' UTC') : false;
            if (false !== $created) {
                $summary['oldest_queue_age'] = max($summary['oldest_queue_age'], $now - $created);
            }

            if (isset($row['retry_attempt']) && absint($row['retry_attempt']) > 0) {
                $summary['retry_waiting']++;
            }
        }

        arsort($summary['failures_by_channel']);
        arsort($summary['failures_by_workflow']);

        return $summary;
    }

    /**
     * Render bounded time-range and workflow/channel filters.
     *
     * @param array<string, mixed> $filters Dashboard filters.
     */
    private function render_filters($filters)
    {
        $workflowPosts = get_posts(
            [
                'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                'post_status' => ['publish', 'draft', 'private', 'pending'],
                'posts_per_page' => self::MAX_WORKFLOWS,
                'orderby' => 'title',
                'order' => 'ASC',
                'fields' => 'ids',
                'no_found_rows' => true,
                'suppress_filters' => false,
            ]
        );
        if ($filters['workflow_id'] && ! in_array($filters['workflow_id'], $workflowPosts, true)) {
            array_unshift($workflowPosts, $filters['workflow_id']);
        }

        $channels = [];
        foreach ((array) apply_filters('psppno_filter_channels', []) as $registeredChannel) {
            if (is_object($registeredChannel) && ! empty($registeredChannel->name)) {
                $name = sanitize_key($registeredChannel->name);
                $channels[$name] = ! empty($registeredChannel->label)
                    ? sanitize_text_field($registeredChannel->label)
                    : ucfirst($name);
            }
        }
        if ($filters['channel'] && ! isset($channels[$filters['channel']])) {
            $channels[$filters['channel']] = ucfirst($filters['channel']);
        }
        ?>
        <form method="get" class="publishpress-notifications-health-filters">
            <input type="hidden" name="post_type" value="psppnotif_workflow" />
            <input type="hidden" name="page" value="pp-notif-health" />
            <label>
                <span><?php esc_html_e('Time range', 'publishpress'); ?></span>
                <select name="health_range">
                    <?php foreach ([7, 30, 90] as $days) : ?>
                        <option value="<?php echo esc_attr((string) $days); ?>" <?php selected($filters['range'], $days); ?>><?php echo esc_html(sprintf(_n('Last %d day', 'Last %d days', $days, 'publishpress'), $days)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e('Workflow', 'publishpress'); ?></span>
                <select name="health_workflow">
                    <option value="0"><?php esc_html_e('All workflows', 'publishpress'); ?></option>
                    <?php foreach ($workflowPosts as $workflowId) : ?>
                        <option value="<?php echo esc_attr((string) $workflowId); ?>" <?php selected($filters['workflow_id'], (int) $workflowId); ?>><?php echo esc_html(get_the_title($workflowId) ?: sprintf(__('Workflow #%d', 'publishpress'), $workflowId)); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label>
                <span><?php esc_html_e('Channel', 'publishpress'); ?></span>
                <select name="health_channel">
                    <option value=""><?php esc_html_e('All channels', 'publishpress'); ?></option>
                    <?php foreach ($channels as $channelName => $channelLabel) : ?>
                        <option value="<?php echo esc_attr($channelName); ?>" <?php selected($filters['channel'], $channelName); ?>><?php echo esc_html($channelLabel); ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php submit_button(__('Apply filters', 'publishpress'), 'secondary', '', false); ?>
        </form>
        <?php
    }

    /**
     * Render metrics and failure breakdowns.
     *
     * @param array<string, mixed> $summary Aggregated metrics.
     * @param array<string, mixed> $filters Active filters.
     */
    private function render_summary($summary, $filters)
    {
        $logBaseArgs = [
            'date_begin' => wp_date('Y-m-d', $filters['now'] - ($filters['range'] * DAY_IN_SECONDS)),
            'date_end' => wp_date('Y-m-d', $filters['now']),
        ];
        if ($filters['workflow_id']) {
            $logBaseArgs['workflow_id'] = $filters['workflow_id'];
        }
        if ($filters['channel']) {
            $logBaseArgs['channel'] = $filters['channel'];
        }

        $successRate = null === $summary['success_rate']
            ? __('No completed deliveries', 'publishpress')
            : sprintf('%s%%', number_format_i18n($summary['success_rate'], 1));
        $latency = null === $summary['average_latency_ms']
            ? __('No timing data yet', 'publishpress')
            : sprintf(
                /* translators: %s: average time in seconds. */
                __('%s seconds', 'publishpress'),
                number_format_i18n($summary['average_latency_ms'] / 1000, 2)
            );
        $queueAge = 0 === $summary['pending']
            ? __('No pending notifications', 'publishpress')
            : sprintf(
                /* translators: %s: age of the oldest queued notification. */
                __('Oldest: %s', 'publishpress'),
                human_time_diff(time() - $summary['oldest_queue_age'], time())
            );
        ?>
        <div class="publishpress-notifications-health-dashboard">
            <p class="description"><?php esc_html_e('Summaries use up to the latest 5,000 entries per status group from the selected period. Message contents and recipient details are not included.', 'publishpress'); ?></p>
            <?php if ($summary['sampled']) : ?>
                <div class="notice notice-info inline"><p><?php esc_html_e('This period contains more entries than the dashboard sample limit. Counts and rates are based on the latest 5,000 matching entries.', 'publishpress'); ?></p></div>
            <?php endif; ?>

            <div class="publishpress-notifications-health-cards">
                <a class="publishpress-notifications-health-card" href="<?php echo esc_url(Navigation::log_url(array_merge($logBaseArgs, ['status' => 'success']))); ?>">
                    <span class="publishpress-notifications-health-card__label"><?php esc_html_e('Delivery success rate', 'publishpress'); ?></span>
                    <strong><?php echo esc_html($successRate); ?></strong>
                    <span><?php echo esc_html(sprintf(/* translators: 1: successful attempts, 2: failed attempts. */ __('%1$d successful, %2$d failed', 'publishpress'), $summary['successful'], $summary['failed'])); ?></span>
                </a>
                <a class="publishpress-notifications-health-card" href="<?php echo esc_url(Navigation::log_url(array_merge($logBaseArgs, ['status' => 'error']))); ?>">
                    <span class="publishpress-notifications-health-card__label"><?php esc_html_e('Failed deliveries', 'publishpress'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($summary['failed'])); ?></strong>
                    <span><?php esc_html_e('View failed log entries', 'publishpress'); ?></span>
                </a>
                <a class="publishpress-notifications-health-card" href="<?php echo esc_url(Navigation::log_url(array_merge($logBaseArgs, ['status' => 'scheduled']))); ?>">
                    <span class="publishpress-notifications-health-card__label"><?php esc_html_e('Waiting in queue', 'publishpress'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($summary['pending'])); ?></strong>
                    <span><?php echo esc_html($queueAge); ?></span>
                </a>
                <div class="publishpress-notifications-health-card">
                    <span class="publishpress-notifications-health-card__label"><?php esc_html_e('Average delivery time', 'publishpress'); ?></span>
                    <strong><?php echo esc_html($latency); ?></strong>
                    <span><?php echo esc_html(sprintf(/* translators: %d: delivery attempts with timing data. */ __('Based on %d measured attempts', 'publishpress'), $summary['latency_samples'])); ?></span>
                </div>
                <div class="publishpress-notifications-health-card">
                    <span class="publishpress-notifications-health-card__label"><?php esc_html_e('Retry activity', 'publishpress'); ?></span>
                    <strong><?php echo esc_html(number_format_i18n($summary['retry_attempts'])); ?></strong>
                    <span><?php echo esc_html(sprintf(/* translators: 1: retries waiting, 2: retry attempts that failed. */ __('%1$d waiting, %2$d retry attempts failed', 'publishpress'), $summary['retry_waiting'], $summary['failed_retry_attempts'])); ?></span>
                </div>
            </div>

            <div class="publishpress-notifications-health-breakdowns">
                <?php $this->render_failure_table(__('Failures by channel', 'publishpress'), $summary['failures_by_channel'], 'channel', $filters, $logBaseArgs); ?>
                <?php $this->render_failure_table(__('Failures by workflow', 'publishpress'), $summary['failures_by_workflow'], 'workflow_id', $filters, $logBaseArgs); ?>
            </div>
            <p class="description"><?php esc_html_e('Average delivery time measures the time spent processing an individual delivery attempt. Queue age measures how long the oldest currently scheduled entry has been waiting.', 'publishpress'); ?></p>
        </div>
        <?php
    }

    /**
     * Render a bounded failure breakdown with log links.
     *
     * @param string                $title Section title.
     * @param array<string|int,int> $items Failure counts keyed by channel or workflow ID.
     * @param string                $filterKey Query filter name.
     * @param array<string, mixed>  $filters Dashboard filters.
     * @param array<string, mixed>  $logBaseArgs Shared log filters.
     */
    private function render_failure_table($title, $items, $filterKey, $filters, $logBaseArgs)
    {
        ?>
        <section class="publishpress-notifications-health-breakdown">
            <h2><?php echo esc_html($title); ?></h2>
            <?php if (empty($items)) : ?>
                <p><?php esc_html_e('No failed deliveries in this period.', 'publishpress'); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead><tr><th><?php echo esc_html('workflow_id' === $filterKey ? __('Workflow', 'publishpress') : __('Channel', 'publishpress')); ?></th><th><?php esc_html_e('Failures', 'publishpress'); ?></th><th><?php esc_html_e('Log entries', 'publishpress'); ?></th></tr></thead>
                    <tbody>
                    <?php foreach (array_slice($items, 0, 10, true) as $key => $count) :
                        $args = array_merge($logBaseArgs, ['status' => 'error']);
                        $args[$filterKey] = $key;
                        if ('workflow_id' === $filterKey) {
                            $label = $key ? get_the_title((int) $key) : __('Unknown workflow', 'publishpress');
                            if ('' === (string) $label) {
                                $label = sprintf(__('Workflow #%d', 'publishpress'), $key);
                            }
                        } else {
                            $channels = $this->get_channel_labels();
                            $label = isset($channels[$key]) ? $channels[$key] : ucfirst((string) $key);
                        }
                        ?>
                        <tr>
                            <td><?php echo esc_html($label); ?></td>
                            <td><?php echo esc_html(number_format_i18n($count)); ?></td>
                            <td><a href="<?php echo esc_url(Navigation::log_url($args)); ?>"><?php esc_html_e('View logs', 'publishpress'); ?></a></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </section>
        <?php
    }

    /**
     * Build a label map for registered delivery channels.
     *
     * @return array<string, string>
     */
    private function get_channel_labels()
    {
        $labels = [];
        foreach ((array) apply_filters('psppno_filter_channels', []) as $channel) {
            if (is_object($channel) && ! empty($channel->name)) {
                $name = sanitize_key($channel->name);
                $labels[$name] = ! empty($channel->label) ? sanitize_text_field($channel->label) : ucfirst($name);
            }
        }

        return $labels;
    }
}
