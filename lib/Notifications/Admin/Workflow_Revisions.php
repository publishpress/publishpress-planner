<?php
/**
 * Workflow configuration history, comparison, and restoration.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

/**
 * Store bounded snapshots of workflow titles and plugin configuration metadata.
 */
class Workflow_Revisions
{
    const POST_TYPE = 'psppnotif_rev';

    const META_SNAPSHOT = '_psppno_workflow_revision_snapshot';

    const META_RESTORED_FROM = '_psppno_workflow_revision_restored_from';

    const MAX_REVISIONS = 50;

    const RESTORE_ACTION = 'publishpress_notifications_restore_workflow_revision';

    const DELETE_ACTION = 'publishpress_notifications_delete_workflow_revision';

    /**
     * Avoid recording intermediate workflow data during a restoration.
     *
     * @var bool
     */
    private static $restoring = false;

    /**
     * Whether new workflow versions should be recorded.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        $plugin = function_exists('PublishPress')
            ? PublishPress()
            : null;
        $improvedNotifications = $plugin && isset($plugin->improved_notifications)
            ? $plugin->improved_notifications
            : null;
        $options = $improvedNotifications && isset($improvedNotifications->module->options)
            ? $improvedNotifications->module->options
            : null;

        return is_object($options)
            && isset($options->workflow_revisions_enabled)
            && 'on' === $options->workflow_revisions_enabled;
    }

    /**
     * Register workflow revision hooks and the editor panel.
     */
    public function init()
    {
        add_action('init', [$this, 'register_revision_post_type'], 20);
        add_action('post_updated', [$this, 'capture_previous_workflow'], 10, 3);
        add_action('save_post', [$this, 'capture_saved_workflow'], 100, 2);
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_meta_box']
        );
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_post_' . static::RESTORE_ACTION, [$this, 'restore_revision']);
        add_action('admin_post_' . static::DELETE_ACTION, [$this, 'delete_revision']);
    }

    /**
     * Register a hidden storage type for workflow snapshots.
     */
    public function register_revision_post_type()
    {
        if (post_type_exists(static::POST_TYPE)) {
            return;
        }

        register_post_type(
            static::POST_TYPE,
            [
                'label' => __('Workflow revisions', 'publishpress'),
                'public' => false,
                'publicly_queryable' => false,
                'show_ui' => false,
                'show_in_menu' => false,
                'show_in_nav_menus' => false,
                'show_in_rest' => false,
                'exclude_from_search' => true,
                'has_archive' => false,
                'query_var' => false,
                'rewrite' => false,
                'supports' => [],
            ]
        );
    }

    /**
     * Load comparison styles only on workflow edit screens.
     *
     * @param string $hookSuffix Current admin page hook.
     */
    public function enqueue_assets($hookSuffix)
    {
        $screen = get_current_screen();
        if (
            ! $screen
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type
            || ! in_array($hookSuffix, ['post.php', 'post-new.php'], true)
        ) {
            return;
        }

        $stylePath = PUBLISHPRESS_BASE_PATH . '/assets/css/admin-workflow-revisions.css';
        $styleVersion = is_file($stylePath) ? (string) filemtime($stylePath) : PUBLISHPRESS_VERSION;
        wp_enqueue_style(
            'publishpress-notifications-workflow-revisions',
            PUBLISHPRESS_URL . 'assets/css/admin-workflow-revisions.css',
            [],
            $styleVersion
        );

        $scriptPath = PUBLISHPRESS_BASE_PATH . '/assets/js/admin-workflow-revisions.js';
        $scriptVersion = is_file($scriptPath) ? (string) filemtime($scriptPath) : PUBLISHPRESS_VERSION;
        wp_enqueue_script(
            'publishpress-notifications-workflow-revisions',
            PUBLISHPRESS_URL . 'assets/js/admin-workflow-revisions.js',
            [],
            $scriptVersion,
            true
        );
    }

    /**
     * Add the revision history to the workflow editor.
     */
    public function add_meta_box()
    {
        add_meta_box(
            'publishpress-notifications-workflow-revisions',
            __('Workflow history', 'publishpress'),
            [$this, 'render_meta_box'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'normal',
            'default'
        );
    }

    /**
     * Capture the workflow state before its metadata is saved.
     *
     * @param int     $postId Workflow ID.
     * @param WP_Post $postAfter Updated workflow.
     * @param WP_Post $postBefore Previous post fields.
     */
    public function capture_previous_workflow($postId, $postAfter, $postBefore)
    {
        if (
            self::$restoring
            || ! $postBefore instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $postBefore->post_type
            || 'auto-draft' === $postBefore->post_status
            || wp_is_post_revision($postId)
            || wp_is_post_autosave($postId)
        ) {
            return;
        }

        $postMeta = static::get_workflow_meta($postId);

        $previousEditor = absint(get_post_meta($postId, '_edit_last', true));
        $authorId = $previousEditor ? $previousEditor : absint($postBefore->post_author);
        $this->record_snapshot(
            $postId,
            $postBefore->post_title,
            $postMeta,
            $authorId,
            $postBefore->post_modified,
            $postBefore->post_modified_gmt
        );
    }

    /**
     * Capture the complete workflow state after its settings have been saved.
     *
     * @param int     $postId Workflow ID.
     * @param WP_Post $post Workflow post.
     */
    public function capture_saved_workflow($postId, $post)
    {
        $postId = absint($postId);
        if (
            self::$restoring
            || ! $post instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || ! $postId
            || (int) $post->ID !== $postId
            || 'auto-draft' === $post->post_status
            || wp_is_post_revision($postId)
            || wp_is_post_autosave($postId)
            || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)
        ) {
            return;
        }

        $authorId = get_current_user_id();
        if (! $authorId) {
            $authorId = absint($post->post_author);
        }
        $this->record_snapshot(
            $postId,
            $post->post_title,
            static::get_workflow_meta($postId),
            $authorId,
            current_time('mysql'),
            current_time('mysql', true)
        );
    }

    /**
     * Render revision history and a selected comparison.
     *
     * @param WP_Post $post Current workflow.
     */
    public function render_meta_box($post)
    {
        if (
            ! $post instanceof \WP_Post
            || ! current_user_can('edit_post', $post->ID)
        ) {
            return;
        }

        if (isset($_GET['workflow_revision_restored'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Informational notice only.
            echo '<div class="notice notice-success inline"><p>';
            esc_html_e('The selected workflow settings were restored. Its current publish status was kept.', 'publishpress');
            echo '</p></div>';
        }
        if (isset($_GET['workflow_revision_unchanged'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Informational notice only.
            echo '<div class="notice notice-info inline"><p>';
            esc_html_e('This version already matches the current workflow. No changes were made.', 'publishpress');
            echo '</p></div>';
        }
        if (isset($_GET['workflow_revision_deleted'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Informational notice only.
            echo '<div class="notice notice-success inline"><p>';
            esc_html_e('The saved version was deleted.', 'publishpress');
            echo '</p></div>';
        }

        if (static::is_enabled()) {
            echo '<p>';
            esc_html_e('Up to 50 earlier versions are kept for each workflow. Compare a version to see what changed, or restore it to bring those settings back.', 'publishpress');
            echo '</p>';
        } else {
            echo '<p class="notice notice-info inline"><span>';
            esc_html_e('Saving workflow history is turned off. You can turn it on in Notifications settings. Versions already saved are still available.', 'publishpress');
            echo '</span></p>';
        }

        $comparisonId = isset($_GET['workflow_revision_compare']) && is_scalar($_GET['workflow_revision_compare']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only comparison selection.
            ? absint(wp_unslash((string) $_GET['workflow_revision_compare'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only comparison selection.
            : 0;
        if ($comparisonId) {
            $revision = get_post($comparisonId);
            if ($this->is_workflow_revision($revision, $post->ID)) {
                $this->render_comparison($post, $revision);
            }
        }

        $revisions = $this->get_revisions($post->ID, static::MAX_REVISIONS);
        if (empty($revisions)) {
            echo '<p>';
            if (static::is_enabled()) {
                esc_html_e('A version will appear here after this workflow is saved.', 'publishpress');
            } else {
                esc_html_e('No versions have been saved yet. Turn on Save workflow history in Notifications settings to keep earlier versions.', 'publishpress');
            }
            echo '</p>';
            return;
        }

        echo '<table class="widefat striped publishpress-notifications-workflow-revisions">';
        echo '<thead><tr>';
        echo '<th>' . esc_html__('Saved', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Changed by', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Actions', 'publishpress') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($revisions as $revision) {
            $author = get_userdata($revision->post_author);
            $authorName = $author ? $author->display_name : __('Deleted user', 'publishpress');
            $savedAt = get_date_from_gmt(
                $revision->post_date_gmt,
                get_option('date_format') . ' ' . get_option('time_format')
            );
            $restoredFrom = absint(get_post_meta($revision->ID, static::META_RESTORED_FROM, true));

            echo '<tr>';
            echo '<td>' . esc_html($savedAt);
            if ($restoredFrom) {
                echo '<br><span class="description">' . esc_html__('Restored from an earlier version', 'publishpress') . '</span>';
            }
            echo '</td>';
            echo '<td>' . esc_html($authorName) . '</td>';
            echo '<td class="publishpress-notifications-workflow-revision-actions">';
            echo '<a class="button button-small" href="' . esc_url($this->get_compare_url($post->ID, $revision->ID)) . '">';
            esc_html_e('Compare with current', 'publishpress');
            echo '</a> ';
            $this->render_restore_form($post->ID, $revision->ID);
            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }

    /**
     * Restore a saved workflow version after verifying the editor capability and nonce.
     */
    public function restore_revision()
    {
        $workflowId = isset($_POST['workflow_id']) && is_scalar($_POST['workflow_id']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            ? absint(wp_unslash((string) $_POST['workflow_id'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            : 0;
        $revisionId = isset($_POST['revision_id']) && is_scalar($_POST['revision_id']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            ? absint(wp_unslash((string) $_POST['revision_id'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            : 0;
        $workflow = $workflowId ? get_post($workflowId) : null;
        $revision = $revisionId ? get_post($revisionId) : null;

        if (
            ! $workflow instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! current_user_can('edit_post', $workflowId)
        ) {
            wp_die(
                esc_html__('You do not have permission to restore this workflow.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }

        check_admin_referer(static::get_restore_nonce_action($workflowId, $revisionId));

        if (
            ! $this->is_workflow_revision($revision, $workflowId)
            || ! $this->is_valid_snapshot(get_post_meta($revisionId, static::META_SNAPSHOT, true))
        ) {
            wp_die(
                esc_html__('The selected workflow version is unavailable.', 'publishpress'),
                '',
                ['response' => 404]
            );
        }

        $snapshot = get_post_meta($revisionId, static::META_SNAPSHOT, true);
        $currentSnapshot = [
            'title' => sanitize_text_field($workflow->post_title),
            'meta' => static::get_workflow_meta($workflowId),
        ];
        if (
            maybe_serialize($snapshot['title']) === maybe_serialize($currentSnapshot['title'])
            && maybe_serialize($snapshot['meta']) === maybe_serialize($currentSnapshot['meta'])
        ) {
            wp_safe_redirect(
                add_query_arg(
                    'workflow_revision_unchanged',
                    '1',
                    get_edit_post_link($workflowId, 'raw')
                )
            );
            exit;
        }

        $this->record_snapshot(
            $workflowId,
            $workflow->post_title,
            static::get_workflow_meta($workflowId),
            get_current_user_id(),
            current_time('mysql'),
            current_time('mysql', true)
        );

        self::$restoring = true;
        try {
            $updated = wp_update_post(
                [
                    'ID' => $workflowId,
                    'post_title' => $snapshot['title'],
                ],
                true
            );
            if (is_wp_error($updated)) {
                wp_die(
                    esc_html__('The workflow title could not be restored.', 'publishpress'),
                    '',
                    ['response' => 500]
                );
            }

            $this->restore_workflow_meta($workflowId, $snapshot['meta']);
        } finally {
            self::$restoring = false;
        }

        $this->record_snapshot(
            $workflowId,
            $snapshot['title'],
            $snapshot['meta'],
            get_current_user_id(),
            current_time('mysql'),
            current_time('mysql', true),
            $revisionId
        );

        wp_safe_redirect(
            add_query_arg(
                'workflow_revision_restored',
                '1',
                get_edit_post_link($workflowId, 'raw')
            )
        );
        exit;
    }

    /**
     * Delete one saved version after verifying the workflow permission and nonce.
     */
    public function delete_revision()
    {
        $workflowId = isset($_POST['workflow_id']) && is_scalar($_POST['workflow_id']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            ? absint(wp_unslash((string) $_POST['workflow_id'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            : 0;
        $revisionId = isset($_POST['revision_id']) && is_scalar($_POST['revision_id']) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            ? absint(wp_unslash((string) $_POST['revision_id'])) // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce is checked after the workflow capability check.
            : 0;
        $workflow = $workflowId ? get_post($workflowId) : null;
        $revision = $revisionId ? get_post($revisionId) : null;

        if (
            ! $workflow instanceof \WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! current_user_can('edit_post', $workflowId)
        ) {
            wp_die(
                esc_html__('You do not have permission to delete this saved version.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }

        check_admin_referer(static::get_delete_nonce_action($workflowId, $revisionId));

        if (
            ! $this->is_workflow_revision($revision, $workflowId)
            || ! $this->is_valid_snapshot(get_post_meta($revisionId, static::META_SNAPSHOT, true))
        ) {
            wp_die(
                esc_html__('The selected saved version is unavailable.', 'publishpress'),
                '',
                ['response' => 404]
            );
        }

        wp_delete_post($revisionId, true);
        wp_safe_redirect(
            add_query_arg(
                'workflow_revision_deleted',
                '1',
                get_edit_post_link($workflowId, 'raw')
            )
        );
        exit;
    }

    /**
     * Save one version if the workflow differs from its latest recorded version.
     *
     * @param int         $workflowId Workflow ID.
     * @param string      $title Workflow title.
     * @param array       $meta Workflow settings metadata.
     * @param int         $authorId User who made the change.
     * @param string|null $date Local revision date.
     * @param string|null $dateGmt GMT revision date.
     * @param int         $restoredFrom Original revision ID when this is a restore.
     * @return int Revision ID, or zero when no new snapshot was needed.
     */
    private function record_snapshot($workflowId, $title, $meta, $authorId, $date = null, $dateGmt = null, $restoredFrom = 0)
    {
        $workflowId = absint($workflowId);
        $meta = is_array($meta) ? $meta : [];
        if (! $workflowId || ! static::is_enabled()) {
            return 0;
        }

        $snapshot = [
            'schema' => 1,
            'title' => sanitize_text_field($title),
            'meta' => $meta,
        ];
        $snapshotHash = md5(maybe_serialize($snapshot));
        $latest = $this->get_revisions($workflowId, 1);
        if (! empty($latest)) {
            $latestSnapshot = get_post_meta($latest[0]->ID, static::META_SNAPSHOT, true);
            if (
                $this->is_valid_snapshot($latestSnapshot)
                && $snapshotHash === md5(maybe_serialize($latestSnapshot))
            ) {
                return 0;
            }
        }

        $date = $date ? $date : current_time('mysql');
        $dateGmt = $dateGmt ? $dateGmt : current_time('mysql', true);
        $revisionId = wp_insert_post(
            [
                'post_type' => static::POST_TYPE,
                'post_status' => 'publish',
                'post_parent' => $workflowId,
                'post_author' => absint($authorId),
                'post_title' => sprintf(
                    /* translators: %s: workflow title. */
                    __('Revision of %s', 'publishpress'),
                    sanitize_text_field($title)
                ),
                'post_content' => '',
                'post_date' => $date,
                'post_date_gmt' => $dateGmt,
            ],
            true
        );
        if (is_wp_error($revisionId) || ! $revisionId) {
            return 0;
        }

        if (! add_post_meta($revisionId, static::META_SNAPSHOT, $snapshot, true)) {
            wp_delete_post($revisionId, true);
            return 0;
        }
        if ($restoredFrom) {
            add_post_meta($revisionId, static::META_RESTORED_FROM, absint($restoredFrom), true);
        }

        $revisions = $this->get_revisions($workflowId, static::MAX_REVISIONS + 1);
        foreach (array_slice($revisions, static::MAX_REVISIONS) as $oldRevision) {
            wp_delete_post($oldRevision->ID, true);
        }

        return absint($revisionId);
    }

    /**
     * Restore workflow metadata, preserving duplicate meta values.
     *
     * @param int   $workflowId Workflow ID.
     * @param array $meta Snapshot metadata.
     */
    private function restore_workflow_meta($workflowId, $meta)
    {
        foreach (array_keys(static::get_workflow_meta($workflowId)) as $metaKey) {
            delete_post_meta($workflowId, $metaKey);
        }

        foreach ($meta as $metaKey => $values) {
            if (! static::is_workflow_meta_key($metaKey) || ! is_array($values)) {
                continue;
            }
            foreach ($values as $value) {
                add_post_meta($workflowId, $metaKey, wp_slash($value), false);
            }
        }
    }

    /**
     * Return PublishPress workflow metadata in a stable key order.
     *
     * @param int $workflowId Workflow ID.
     * @return array<string, array<int, mixed>>
     */
    private static function get_workflow_meta($workflowId)
    {
        $allMeta = get_post_meta($workflowId);
        $workflowMeta = [];
        foreach ($allMeta as $metaKey => $values) {
            if (static::is_workflow_meta_key($metaKey) && is_array($values)) {
                $workflowMeta[$metaKey] = array_values($values);
            }
        }
        ksort($workflowMeta);

        return $workflowMeta;
    }

    /**
     * Identify workflow settings while excluding WordPress editor bookkeeping.
     *
     * @param string $metaKey Post metadata key.
     * @return bool
     */
    private static function is_workflow_meta_key($metaKey)
    {
        $metaKey = (string) $metaKey;
        if (
            '' === $metaKey
            || 0 === strpos($metaKey, '_wp_')
            || 0 === strpos($metaKey, '_edit_')
            || in_array(
                $metaKey,
                [static::META_SNAPSHOT, static::META_RESTORED_FROM],
                true
            )
        ) {
            return false;
        }

        return true;
    }

    /**
     * Get the latest saved plugin revision posts for a workflow.
     *
     * @param int $workflowId Workflow ID.
     * @param int $limit Maximum number of revisions.
     * @return array<int, WP_Post>
     */
    private function get_revisions($workflowId, $limit)
    {
        return get_posts(
            [
                'post_type' => [static::POST_TYPE, 'revision'],
                'post_parent' => absint($workflowId),
                'post_status' => ['publish', 'inherit'],
                'posts_per_page' => absint($limit),
                'orderby' => 'ID',
                'order' => 'DESC',
                'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded by the workflow parent and a small revision limit.
                    [
                        'key' => static::META_SNAPSHOT,
                        'compare' => 'EXISTS',
                    ],
                ],
            ]
        );
    }

    /**
     * Validate a revision belongs to the requested workflow and contains our snapshot.
     *
     * @param mixed $revision Candidate revision.
     * @param int   $workflowId Workflow ID.
     * @return bool
     */
    private function is_workflow_revision($revision, $workflowId)
    {
        return $revision instanceof \WP_Post
            && in_array($revision->post_type, [static::POST_TYPE, 'revision'], true)
            && absint($workflowId) === absint($revision->post_parent)
            && metadata_exists('post', $revision->ID, static::META_SNAPSHOT);
    }

    /**
     * Validate the stored snapshot structure before rendering or restoration.
     *
     * @param mixed $snapshot Snapshot data.
     * @return bool
     */
    private function is_valid_snapshot($snapshot)
    {
        if (
            ! is_array($snapshot)
            || ! isset($snapshot['schema'], $snapshot['title'], $snapshot['meta'])
            || 1 !== absint($snapshot['schema'])
            || ! is_string($snapshot['title'])
            || ! is_array($snapshot['meta'])
        ) {
            return false;
        }

        foreach ($snapshot['meta'] as $metaKey => $values) {
            if (! static::is_workflow_meta_key($metaKey) || ! is_array($values)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Show changed fields as escaped text, never as rendered message HTML.
     *
     * @param WP_Post $workflow Current workflow.
     * @param WP_Post $revision Selected revision.
     */
    private function render_comparison($workflow, $revision)
    {
        $snapshot = get_post_meta($revision->ID, static::META_SNAPSHOT, true);
        if (! $this->is_valid_snapshot($snapshot)) {
            return;
        }

        $current = [
            'title' => $workflow->post_title,
            'meta' => static::get_workflow_meta($workflow->ID),
        ];
        $previous = $snapshot;
        $changed = [];
        if ($previous['title'] !== $current['title']) {
            $changed['title'] = [__('Workflow title', 'publishpress'), $previous['title'], $current['title']];
        }

        $metaKeys = array_unique(array_merge(array_keys($previous['meta']), array_keys($current['meta'])));
        sort($metaKeys);
        foreach ($metaKeys as $metaKey) {
            $hadPrevious = array_key_exists($metaKey, $previous['meta']);
            $hasCurrent = array_key_exists($metaKey, $current['meta']);
            $previousValue = $hadPrevious ? $previous['meta'][$metaKey] : null;
            $currentValue = $hasCurrent ? $current['meta'][$metaKey] : null;
            if (maybe_serialize($previousValue) === maybe_serialize($currentValue)) {
                continue;
            }
            $changed[$metaKey] = [
                static::get_meta_label($metaKey),
                $hadPrevious ? $previousValue : __('Not set', 'publishpress'),
                $hasCurrent ? $currentValue : __('Not set', 'publishpress'),
            ];
        }

        echo '<div class="publishpress-notifications-workflow-comparison">';
        echo '<h4>';
        esc_html_e('What changed in this saved version', 'publishpress');
        echo '</h4>';
        echo '<p>';
        esc_html_e('Each row compares one workflow setting. Saved version shows its value on that date; Current settings shows its value now.', 'publishpress');
        echo '</p>';
        if (empty($changed)) {
            echo '<p>';
            esc_html_e('These settings are already the same. Restoring this version would make no changes.', 'publishpress');
            echo '</p></div>';
            return;
        }

        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Workflow setting', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Saved version', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Current settings', 'publishpress') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($changed as $metaKey => $row) {
            echo '<tr><th scope="row">' . esc_html($row[0]) . '</th>';
            echo '<td><pre>' . esc_html(static::format_meta_value($metaKey, $row[1])) . '</pre></td>';
            echo '<td><pre>' . esc_html(static::format_meta_value($metaKey, $row[2])) . '</pre></td></tr>';
        }
        echo '</tbody></table></div>';
    }

    /**
     * Render a nonce-protected restore form for one revision.
     *
     * @param int $workflowId Workflow ID.
     * @param int $revisionId Revision ID.
     */
    private function render_restore_form($workflowId, $revisionId)
    {
        printf(
            '<button type="button" class="button button-secondary button-small publishpress-notifications-workflow-restore" data-endpoint="%1$s" data-action="%2$s" data-workflow-id="%3$d" data-revision-id="%4$d" data-nonce="%5$s">%6$s</button> ',
            esc_url(admin_url('admin-post.php')),
            esc_attr(static::RESTORE_ACTION),
            absint($workflowId),
            absint($revisionId),
            esc_attr(wp_create_nonce(static::get_restore_nonce_action($workflowId, $revisionId))),
            esc_html__('Restore', 'publishpress')
        );
        printf(
            '<button type="button" class="button button-small publishpress-notifications-workflow-delete" data-endpoint="%1$s" data-action="%2$s" data-workflow-id="%3$d" data-revision-id="%4$d" data-nonce="%5$s" data-confirm="%6$s">%7$s</button>',
            esc_url(admin_url('admin-post.php')),
            esc_attr(static::DELETE_ACTION),
            absint($workflowId),
            absint($revisionId),
            esc_attr(wp_create_nonce(static::get_delete_nonce_action($workflowId, $revisionId))),
            esc_attr__('Delete this saved version? This cannot be undone.', 'publishpress'),
            esc_html__('Delete', 'publishpress')
        );
    }

    /**
     * Build a same-site edit URL for comparing a revision.
     *
     * @param int $workflowId Workflow ID.
     * @param int $revisionId Revision ID.
     * @return string
     */
    private function get_compare_url($workflowId, $revisionId)
    {
        $editUrl = get_edit_post_link($workflowId, 'raw');
        if (! $editUrl) {
            return '';
        }

        return add_query_arg('workflow_revision_compare', absint($revisionId), $editUrl);
    }

    /**
     * Return the nonce action scoped to this workflow and revision.
     *
     * @param int $workflowId Workflow ID.
     * @param int $revisionId Revision ID.
     * @return string
     */
    private static function get_restore_nonce_action($workflowId, $revisionId)
    {
        return static::RESTORE_ACTION . '_' . absint($workflowId) . '_' . absint($revisionId);
    }

    /**
     * Return the nonce action scoped to deleting one version.
     *
     * @param int $workflowId Workflow ID.
     * @param int $revisionId Revision ID.
     * @return string
     */
    private static function get_delete_nonce_action($workflowId, $revisionId)
    {
        return static::DELETE_ACTION . '_' . absint($workflowId) . '_' . absint($revisionId);
    }

    /**
     * Make a readable label from a workflow metadata key.
     *
     * @param string $metaKey Metadata key.
     * @return string
     */
    private static function get_meta_label($metaKey)
    {
        $registeredLabels = (array) apply_filters('psppno_events_metakeys', []);
        $registeredLabels = (array) apply_filters('psppno_filter_metakeys', $registeredLabels);
        if (isset($registeredLabels[$metaKey]) && is_scalar($registeredLabels[$metaKey])) {
            return (string) $registeredLabels[$metaKey];
        }

        $labels = [
            '_psppno_contsubject' => __('Message subject', 'publishpress'),
            '_psppno_contbody' => __('Message body', 'publishpress'),
            '_psppno_advanced_conditions' => __('Advanced conditions', 'publishpress'),
            '_psppno_tositeadmin' => __('Site Administrator', 'publishpress'),
            '_psppno_toauthor' => __('Authors of the content', 'publishpress'),
            '_psppno_tocommentauthor' => __('Author of the comment', 'publishpress'),
            '_psppno_toparentcommentauthor' => __('Author of the parent comment', 'publishpress'),
            '_psppno_to_revision_author' => __('Author of the revision', 'publishpress'),
            '_psppno_touser' => __('Specific users', 'publishpress'),
            '_psppno_touserlist' => __('Selected users', 'publishpress'),
            '_psppno_torole' => __('Users in selected roles', 'publishpress'),
            '_psppno_torolelist' => __('Selected roles', 'publishpress'),
            '_psppno_togroup' => __('Users in selected permission groups', 'publishpress'),
            '_psppno_togrouplist' => __('Selected permission groups', 'publishpress'),
            '_psppno_tofollower' => __('Users following the content', 'publishpress'),
            '_psppno_toemail' => __('Email addresses', 'publishpress'),
            '_psppno_toemaillist' => __('Selected email addresses', 'publishpress'),
            '_psppno_tocustomfieldemail' => __('Email address from a custom field', 'publishpress'),
            '_psppno_tocustomfieldemailsource' => __('Custom field source', 'publishpress'),
            '_psppno_tocustomfieldemailkey' => __('Custom field name', 'publishpress'),
            '_psppno_excluded_users' => __('Excluded users', 'publishpress'),
            '_psppno_excluded_roles' => __('Excluded roles', 'publishpress'),
            '_psppno_excluded_emails' => __('Excluded email addresses', 'publishpress'),
            '_psppno_chnbase' => __('Delivery channel', 'publishpress'),
            '_psppno_chnemail' => __('Email delivery', 'publishpress'),
            '_psppno_email_format' => __('Email format', 'publishpress'),
            '_psppno_email_from_name' => __('Sender name', 'publishpress'),
            '_psppno_email_from_email' => __('Sender email address', 'publishpress'),
            '_psppno_email_reply_to_name' => __('Reply-to name', 'publishpress'),
            '_psppno_email_reply_to_email' => __('Reply-to email address', 'publishpress'),
            '_psppno_email_cc' => __('CC recipients', 'publishpress'),
            '_psppno_email_bcc' => __('BCC recipients', 'publishpress'),
            '_psppno_email_custom_settings' => __('Custom email settings', 'publishpress'),
        ];
        if (isset($labels[$metaKey])) {
            return $labels[$metaKey];
        }

        /**
         * Filter the label shown for a workflow metadata field in comparisons.
         *
         * @param string $label Human-readable field label.
         * @param string $metaKey Workflow metadata key.
         */
        return (string) apply_filters(
            'publishpress_notifications_workflow_revision_field_label',
            __('Other workflow setting', 'publishpress'),
            $metaKey
        );
    }

    /**
     * Format a saved value with terms used in the workflow editor.
     *
     * @param string $metaKey Metadata key.
     * @param mixed  $value Saved metadata values.
     * @return string
     */
    private static function format_meta_value($metaKey, $value)
    {
        $eventLabels = (array) apply_filters('psppno_events_metakeys', []);
        $contentLabels = (array) apply_filters('psppno_filter_metakeys', []);
        $checkboxSettings = [
            '_psppno_tositeadmin',
            '_psppno_toauthor',
            '_psppno_tocommentauthor',
            '_psppno_toparentcommentauthor',
            '_psppno_to_revision_author',
            '_psppno_touser',
            '_psppno_torole',
            '_psppno_togroup',
            '_psppno_tofollower',
            '_psppno_toemail',
            '_psppno_tocustomfieldemail',
            '_psppno_chnemail',
        ];
        if (
            isset($eventLabels[$metaKey])
            || isset($contentLabels[$metaKey])
            || in_array($metaKey, $checkboxSettings, true)
        ) {
            if (null === $value || (is_string($value) && __('Not set', 'publishpress') === $value)) {
                return __('Not selected', 'publishpress');
            }
            foreach ((array) $value as $item) {
                if (is_scalar($item) && ! empty($item)) {
                    return __('Selected', 'publishpress');
                }
            }

            return __('Not selected', 'publishpress');
        }

        if (null === $value || (is_string($value) && __('Not set', 'publishpress') === $value)) {
            return __('Not set', 'publishpress');
        }

        $values = is_array($value) ? $value : [$value];
        if (empty($values)) {
            return __('Not set', 'publishpress');
        }

        if (in_array($metaKey, ['_psppno_torolelist', '_psppno_excluded_roles'], true)) {
            $roles = wp_roles()->roles;
            $values = array_map(
                static function ($role) use ($roles) {
                    $role = (string) $role;
                    return isset($roles[$role]['name'])
                        ? translate_user_role($roles[$role]['name'])
                        : $role;
                },
                $values
            );
        } elseif ('_psppno_touserlist' === $metaKey) {
            $values = array_map(
                static function ($userId) {
                    $user = get_userdata(absint($userId));
                    return $user ? $user->display_name : __('Deleted user', 'publishpress');
                },
                $values
            );
        }

        $displayValues = [];
        foreach ($values as $item) {
            if (is_scalar($item)) {
                if ('' !== (string) $item) {
                    $displayValues[] = (string) $item;
                }
            } else {
                $displayValues[] = static::format_value($item);
            }
        }

        return empty($displayValues)
            ? __('Not set', 'publishpress')
            : implode(', ', $displayValues);
    }

    /**
     * Format a snapshot value for safe text-only comparison output.
     *
     * @param mixed $value Saved value.
     * @return string
     */
    private static function format_value($value)
    {
        if (is_string($value)) {
            return $value;
        }

        $formatted = wp_json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return false === $formatted ? maybe_serialize($value) : $formatted;
    }
}
