<?php
/**
 * Notification duplication and portable JSON transfers.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

use WP_Error;
use WP_Post;

class Workflow_Transfer
{
    const PAGE_SLUG = 'publishpress-notifications-import-export';

    const DUPLICATE_ACTION = 'publishpress_notifications_duplicate_workflow';

    const EXPORT_ACTION = 'publishpress_notifications_export_workflow';

    const EXPORT_ALL_ACTION = 'publishpress_notifications_export_all_workflows';

    const IMPORT_ACTION = 'publishpress_notifications_import_workflows';

    const SCHEMA = 'publishpress-notifications/workflows';

    const SCHEMA_VERSION = 1;

    const MAX_IMPORT_BYTES = 2097152;

    const MAX_IMPORT_WORKFLOWS = 100;

    /**
     * Register the admin UI and protected action handlers.
     */
    public function init()
    {
        add_filter('post_row_actions', [$this, 'add_row_actions'], 20, 2);
        add_action('admin_menu', [$this, 'register_menu'], 30);
        add_action('admin_notices', [$this, 'render_notices']);
        add_action('admin_post_' . static::DUPLICATE_ACTION, [$this, 'handle_duplicate']);
        add_action('admin_post_' . static::EXPORT_ACTION, [$this, 'handle_export']);
        add_action('admin_post_' . static::EXPORT_ALL_ACTION, [$this, 'handle_export_all']);
        add_action('admin_post_' . static::IMPORT_ACTION, [$this, 'handle_import']);
    }

    /**
     * Add Duplicate and Export actions to each notification.
     *
     * @param array<string, string> $actions Existing row actions.
     * @param WP_Post               $post    Current post.
     *
     * @return array<string, string>
     */
    public function add_row_actions($actions, $post)
    {
        if (
            ! $post instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $post->post_type
            || in_array($post->post_status, ['trash', 'auto-draft'], true)
            || ! current_user_can('edit_post', $post->ID)
        ) {
            return $actions;
        }

        $duplicateUrl = wp_nonce_url(
            add_query_arg(
                [
                    'action' => static::DUPLICATE_ACTION,
                    'workflow_id' => $post->ID,
                ],
                admin_url('admin-post.php')
            ),
            static::DUPLICATE_ACTION . '_' . $post->ID
        );
        $exportUrl = wp_nonce_url(
            add_query_arg(
                [
                    'action' => static::EXPORT_ACTION,
                    'workflow_id' => $post->ID,
                ],
                admin_url('admin-post.php')
            ),
            static::EXPORT_ACTION . '_' . $post->ID
        );

        $actions['ppnotif_duplicate'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url($duplicateUrl),
            esc_html__('Duplicate', 'publishpress')
        );
        $actions['ppnotif_export'] = sprintf(
            '<a href="%s">%s</a>',
            esc_url($exportUrl),
            esc_html__('Export JSON', 'publishpress')
        );

        return $actions;
    }

    /**
     * Register the Import / Export submenu.
     */
    public function register_menu()
    {
        Navigation::add_page(
            __('Notification Import / Export', 'publishpress'),
            __('Import / Export', 'publishpress'),
            'edit_pp_notif_workflows',
            static::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Render the transfer page.
     */
    public function render_page()
    {
        $this->require_workflow_capability();

        $context = [
            'action_url' => admin_url('admin-post.php'),
            'export_action' => static::EXPORT_ALL_ACTION,
            'import_action' => static::IMPORT_ACTION,
            'max_upload_size' => size_format(static::MAX_IMPORT_BYTES),
        ];

        include PUBLISHPRESS_VIEWS_PATH . '/workflow_import_export.html.php';
    }

    /**
     * Duplicate one notification as a draft.
     */
    public function handle_duplicate()
    {
        $workflow = $this->get_requested_workflow(static::DUPLICATE_ACTION);

        if (! current_user_can('edit_post', $workflow->ID)) {
            $this->die_forbidden();
        }

        $duplicateId = $this->duplicate_workflow($workflow);
        if (is_wp_error($duplicateId)) {
            $this->redirect_to_list('duplicate_failed');
        }

        $url = add_query_arg(
            [
                'post' => $duplicateId,
                'action' => 'edit',
                'ppnotif_notice' => 'duplicated',
            ],
            admin_url('post.php')
        );

        wp_safe_redirect($url);
        exit;
    }

    /**
     * Download one notification as JSON.
     */
    public function handle_export()
    {
        $workflow = $this->get_requested_workflow(static::EXPORT_ACTION);

        if (! current_user_can('edit_post', $workflow->ID)) {
            $this->die_forbidden();
        }

        $name = sanitize_file_name($workflow->post_title);
        if ('' === $name) {
            $name = 'notification-' . $workflow->ID;
        }

        $this->send_json_download([$workflow], $name . '.json');
    }

    /**
     * Download every editable notification as one JSON file.
     */
    public function handle_export_all()
    {
        $this->require_workflow_capability();
        check_admin_referer(static::EXPORT_ALL_ACTION);

        $this->send_json_download(
            $this->get_editable_workflows(),
            'publishpress-notifications-' . gmdate('Y-m-d') . '.json'
        );
    }

    /**
     * Import one or more notifications from JSON as drafts.
     */
    public function handle_import()
    {
        $this->require_workflow_capability();

        $json = $this->read_import_json();
        if (is_wp_error($json)) {
            $this->redirect_to_transfer_page($json->get_error_code());
        }

        $workflows = $this->validate_import_json($json);
        if (is_wp_error($workflows)) {
            $this->redirect_to_transfer_page($workflows->get_error_code());
        }

        $createdIds = $this->import_workflows($workflows);
        if (is_wp_error($createdIds)) {
            $this->redirect_to_transfer_page('import_failed');
        }

        $this->redirect_to_transfer_page('imported', count($createdIds));
    }

    /**
     * Display success or error feedback after an admin action.
     */
    public function render_notices()
    {
        // Read-only redirect feedback; no state is changed from these query arguments.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (! isset($_GET['ppnotif_notice'])) {
            return;
        }

        $notice = sanitize_key(wp_unslash($_GET['ppnotif_notice']));
        $count = isset($_GET['ppnotif_count']) ? absint($_GET['ppnotif_count']) : 0;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $type = 'success';
        $message = '';

        switch ($notice) {
            case 'duplicated':
                $message = __('The notification was duplicated as a draft.', 'publishpress');
                break;

            case 'duplicate_failed':
                $type = 'error';
                $message = __('The notification could not be duplicated.', 'publishpress');
                break;

            case 'imported':
                $message = sprintf(
                    /* translators: %d: number of imported notifications. */
                    _n(
                        '%d notification was imported as a draft.',
                        '%d notifications were imported as drafts.',
                        $count,
                        'publishpress'
                    ),
                    $count
                );
                break;

            case 'import_file_error':
                $type = 'error';
                $message = __(
                    'Choose a readable JSON file no larger than the stated limit.',
                    'publishpress'
                );
                break;

            case 'import_invalid_json':
                $type = 'error';
                $message = __('The supplied file does not contain valid JSON.', 'publishpress');
                break;

            case 'import_invalid_schema':
                $type = 'error';
                $message = __(
                    'This JSON file is not a supported notifications export.',
                    'publishpress'
                );
                break;

            case 'import_invalid_workflows':
                $type = 'error';
                $message = __(
                    'The JSON export does not contain valid notification data.',
                    'publishpress'
                );
                break;

            case 'import_failed':
                $type = 'error';
                $message = __(
                    'The import could not be completed. No notifications were imported.',
                    'publishpress'
                );
                break;
        }

        if ('' === $message) {
            return;
        }

        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($type),
            esc_html($message)
        );
    }

    /**
     * Create a draft copy of a workflow.
     *
     * @param WP_Post $workflow Source workflow.
     *
     * @return int|WP_Error
     */
    private function duplicate_workflow($workflow)
    {
        $title = sprintf(
            /* translators: %s: original notification title. */
            __('%s (Copy)', 'publishpress'),
            $workflow->post_title
        );
        $duplicateId = wp_insert_post(
            wp_slash(
                [
                    'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    'post_status' => 'draft',
                    'post_title' => $title,
                    'post_content' => $workflow->post_content,
                    'post_excerpt' => $workflow->post_excerpt,
                    'post_author' => get_current_user_id(),
                    'comment_status' => 'closed',
                    'ping_status' => 'closed',
                    'menu_order' => $workflow->menu_order,
                ]
            ),
            true
        );

        if (is_wp_error($duplicateId)) {
            return $duplicateId;
        }

        $metaResult = $this->copy_workflow_meta($workflow->ID, $duplicateId);
        $termResult = $this->copy_workflow_terms($workflow->ID, $duplicateId);

        if (is_wp_error($metaResult) || is_wp_error($termResult)) {
            wp_delete_post($duplicateId, true);
            return new WP_Error(
                'duplicate_failed',
                __('The notification settings could not be copied.', 'publishpress')
            );
        }

        return $duplicateId;
    }

    /**
     * Copy portable workflow metadata.
     *
     * @param int $sourceId Source post ID.
     * @param int $targetId Target post ID.
     *
     * @return true|WP_Error
     */
    private function copy_workflow_meta($sourceId, $targetId)
    {
        foreach ($this->get_workflow_meta($sourceId) as $key => $values) {
            foreach ($values as $value) {
                if (false === add_post_meta($targetId, $key, wp_slash($value))) {
                    return new WP_Error('duplicate_meta_failed');
                }
            }
        }

        return true;
    }

    /**
     * Copy any taxonomies attached by notification extensions.
     *
     * @param int $sourceId Source post ID.
     * @param int $targetId Target post ID.
     *
     * @return true|WP_Error
     */
    private function copy_workflow_terms($sourceId, $targetId)
    {
        foreach (get_object_taxonomies(PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW) as $taxonomy) {
            $termIds = wp_get_object_terms($sourceId, $taxonomy, ['fields' => 'ids']);
            if (is_wp_error($termIds)) {
                return $termIds;
            }

            if (empty($termIds)) {
                continue;
            }

            $result = wp_set_object_terms($targetId, array_map('absint', $termIds), $taxonomy, false);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        return true;
    }

    /**
     * Return workflows the current user may export.
     *
     * @return array<int, WP_Post>
     */
    private function get_editable_workflows()
    {
        $statuses = array_values(
            array_diff(
                get_post_stati([], 'names'),
                ['trash', 'auto-draft', 'inherit']
            )
        );
        $workflows = get_posts(
            [
                'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                'post_status' => $statuses,
                'posts_per_page' => -1,
                'orderby' => ['title' => 'ASC', 'ID' => 'ASC'],
                'suppress_filters' => false,
            ]
        );

        return array_values(
            array_filter(
                $workflows,
                function ($workflow) {
                    return current_user_can('edit_post', $workflow->ID);
                }
            )
        );
    }

    /**
     * Send workflows as a versioned JSON document.
     *
     * @param array<int, WP_Post> $workflows Workflows to export.
     * @param string              $filename  Download filename.
     */
    private function send_json_download($workflows, $filename)
    {
        $payload = [
            'schema' => static::SCHEMA,
            'schema_version' => static::SCHEMA_VERSION,
            'plugin_version' => PUBLISHPRESS_VERSION,
            'exported_at' => gmdate('c'),
            'workflows' => [],
        ];

        foreach ($workflows as $workflow) {
            $payload['workflows'][] = $this->export_workflow($workflow);
        }

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . sanitize_file_name($filename) . '"');
        header('X-Content-Type-Options: nosniff');

        echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        exit;
    }

    /**
     * Build a portable workflow record.
     *
     * @param WP_Post $workflow Workflow post.
     *
     * @return array<string, mixed>
     */
    private function export_workflow($workflow)
    {
        $taxonomies = [];

        foreach (get_object_taxonomies(PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW) as $taxonomy) {
            $terms = wp_get_object_terms($workflow->ID, $taxonomy);
            if (is_wp_error($terms) || empty($terms)) {
                continue;
            }

            $taxonomies[$taxonomy] = array_map(
                function ($term) {
                    return [
                        'slug' => $term->slug,
                        'name' => $term->name,
                    ];
                },
                $terms
            );
        }

        return [
            'title' => $workflow->post_title,
            'source_status' => $workflow->post_status,
            'content' => $workflow->post_content,
            'excerpt' => $workflow->post_excerpt,
            'meta' => $this->get_workflow_meta($workflow->ID),
            'taxonomies' => $taxonomies,
        ];
    }

    /**
     * Return portable workflow metadata as lists of values.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array<string, array<int, mixed>>
     */
    private function get_workflow_meta($workflowId)
    {
        $allMeta = get_post_meta($workflowId);
        $portableMeta = [];

        foreach (array_keys($allMeta) as $key) {
            if (! $this->is_portable_meta_key($key, $workflowId)) {
                continue;
            }

            $values = isset($allMeta[$key]) ? (array) $allMeta[$key] : [];
            foreach ($values as $value) {
                // get_post_meta() without a key returns the stored, serialized values.
                if (is_string($value) && is_serialized($value)) {
                    $serialized = trim($value);
                    // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Objects are not allowed; damaged values are skipped below.
                    $value = unserialize($serialized, ['allowed_classes' => false]);
                    if (false === $value && 'b:0;' !== $serialized) {
                        continue;
                    }
                }

                if ($this->is_json_safe_value($value)) {
                    $portableMeta[$key][] = $value;
                }
            }
        }

        ksort($portableMeta);

        return $portableMeta;
    }

    /**
     * Restrict portable data to the Notifications namespace.
     *
     * @param string $key        Metadata key.
     * @param int    $workflowId Workflow post ID.
     *
     * @return bool
     */
    private function is_portable_meta_key($key, $workflowId)
    {
        $blocked = [
            '_psppno_is_default_workflow',
            '_psppno_digest_token',
            '_psppno_digest_receiver',
            '_psppno_digest_channel',
            '_psppno_digest_content',
            '_psppno_digest_item_key',
        ];
        $portable = 0 === strpos($key, '_psppno_') && ! in_array($key, $blocked, true);

        /**
         * Filter whether an extension-owned workflow meta key is portable.
         *
         * @param bool   $portable   Whether the key should be copied.
         * @param string $key        Metadata key.
         * @param int    $workflowId Workflow post ID.
         */
        return (bool) apply_filters(
            'publishpress_notifications_portable_workflow_meta_key',
            $portable,
            $key,
            $workflowId
        );
    }

    /**
     * Reject objects, resources, and excessively nested arrays.
     *
     * @param mixed $value Value to inspect.
     * @param int   $depth Current nesting depth.
     *
     * @return bool
     */
    private function is_json_safe_value($value, $depth = 0)
    {
        if ($depth > 20 || is_object($value) || is_resource($value)) {
            return false;
        }

        if (! is_array($value)) {
            if (is_string($value) && is_serialized($value)) {
                return false;
            }

            return is_null($value) || is_scalar($value);
        }

        foreach ($value as $childValue) {
            if (! $this->is_json_safe_value($childValue, $depth + 1)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Read JSON from an upload or the paste field.
     *
     * @return string|WP_Error
     */
    private function read_import_json()
    {
        check_admin_referer(static::IMPORT_ACTION);

        if (
            isset($_FILES['ppnotif_json_file']['error'])
            && UPLOAD_ERR_NO_FILE !== absint($_FILES['ppnotif_json_file']['error'])
        ) {
            $error = absint($_FILES['ppnotif_json_file']['error']);
            $size = isset($_FILES['ppnotif_json_file']['size'])
                ? absint($_FILES['ppnotif_json_file']['size'])
                : 0;
            $name = isset($_FILES['ppnotif_json_file']['name'])
                ? sanitize_file_name(wp_unslash($_FILES['ppnotif_json_file']['name']))
                : '';
            $temporaryName = isset($_FILES['ppnotif_json_file']['tmp_name'])
                ? sanitize_text_field(wp_unslash($_FILES['ppnotif_json_file']['tmp_name']))
                : '';

            if (
                UPLOAD_ERR_OK !== $error
                || 0 === $size
                || $size > static::MAX_IMPORT_BYTES
                || 'json' !== strtolower(pathinfo($name, PATHINFO_EXTENSION))
                || ! is_uploaded_file($temporaryName)
            ) {
                return new WP_Error('import_file_error');
            }

            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
            require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
            $fileSystem = new \WP_Filesystem_Direct(false);
            $json = $fileSystem->get_contents($temporaryName);
            if (false === $json) {
                return new WP_Error('import_file_error');
            }

            return $json;
        }

        if (! isset($_POST['ppnotif_json_text'])) {
            return new WP_Error('import_file_error');
        }

        // JSON must remain byte-for-byte intact until it is decoded and validated.
        $json = trim((string) wp_unslash($_POST['ppnotif_json_text'])); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        if ('' === $json || strlen($json) > static::MAX_IMPORT_BYTES) {
            return new WP_Error('import_file_error');
        }

        return $json;
    }

    /**
     * Decode and validate a transfer document.
     *
     * @param string $json JSON document.
     *
     * @return array<int, array<string, mixed>>|WP_Error
     */
    private function validate_import_json($json)
    {
        $payload = json_decode($json, true, 64);
        if (JSON_ERROR_NONE !== json_last_error() || ! is_array($payload)) {
            return new WP_Error('import_invalid_json');
        }

        if (
            ! isset($payload['schema'], $payload['schema_version'])
            || static::SCHEMA !== $payload['schema']
            || static::SCHEMA_VERSION !== absint($payload['schema_version'])
        ) {
            return new WP_Error('import_invalid_schema');
        }

        if (
            empty($payload['workflows'])
            || ! is_array($payload['workflows'])
            || count($payload['workflows']) > static::MAX_IMPORT_WORKFLOWS
        ) {
            return new WP_Error('import_invalid_workflows');
        }

        $workflows = [];
        foreach ($payload['workflows'] as $record) {
            $workflow = $this->validate_import_workflow($record);
            if (is_wp_error($workflow)) {
                return $workflow;
            }

            $workflows[] = $workflow;
        }

        return $workflows;
    }

    /**
     * Validate and normalize one imported workflow.
     *
     * @param mixed $record Decoded workflow record.
     *
     * @return array<string, mixed>|WP_Error
     */
    private function validate_import_workflow($record)
    {
        if (! is_array($record) || ! isset($record['title']) || ! is_string($record['title'])) {
            return new WP_Error('import_invalid_workflows');
        }

        $title = $this->limit_string(sanitize_text_field($record['title']), 200);
        if ('' === $title) {
            return new WP_Error('import_invalid_workflows');
        }

        $workflow = [
            'title' => $title,
            'content' => '',
            'excerpt' => '',
            'meta' => [],
            'taxonomies' => [],
        ];

        foreach (['content', 'excerpt'] as $field) {
            if (isset($record[$field]) && ! is_string($record[$field])) {
                return new WP_Error('import_invalid_workflows');
            }

            if (isset($record[$field])) {
                $workflow[$field] = $this->limit_string($record[$field], static::MAX_IMPORT_BYTES);
            }
        }

        if (isset($record['meta'])) {
            if (! is_array($record['meta']) || count($record['meta']) > 500) {
                return new WP_Error('import_invalid_workflows');
            }

            foreach ($record['meta'] as $key => $values) {
                if (
                    ! is_string($key)
                    || sanitize_key($key) !== $key
                    || ! $this->is_portable_meta_key($key, 0)
                    || ! is_array($values)
                    || count($values) > 100
                ) {
                    return new WP_Error('import_invalid_workflows');
                }

                foreach ($values as $value) {
                    if (! $this->is_json_safe_value($value)) {
                        return new WP_Error('import_invalid_workflows');
                    }
                }

                $workflow['meta'][$key] = $values;
            }
        }

        if (isset($record['taxonomies'])) {
            if (! is_array($record['taxonomies']) || count($record['taxonomies']) > 50) {
                return new WP_Error('import_invalid_workflows');
            }

            foreach ($record['taxonomies'] as $taxonomy => $terms) {
                if (
                    ! is_string($taxonomy)
                    || sanitize_key($taxonomy) !== $taxonomy
                    || ! is_array($terms)
                    || count($terms) > 100
                ) {
                    return new WP_Error('import_invalid_workflows');
                }

                $workflow['taxonomies'][$taxonomy] = [];
                foreach ($terms as $term) {
                    if (
                        ! is_array($term)
                        || ! isset($term['slug'], $term['name'])
                        || ! is_string($term['slug'])
                        || ! is_string($term['name'])
                    ) {
                        return new WP_Error('import_invalid_workflows');
                    }

                    $slug = $this->limit_string(sanitize_title($term['slug']), 200);
                    $name = $this->limit_string(sanitize_text_field($term['name']), 200);
                    if ('' === $slug || '' === $name) {
                        return new WP_Error('import_invalid_workflows');
                    }

                    $workflow['taxonomies'][$taxonomy][] = [
                        'slug' => $slug,
                        'name' => $name,
                    ];
                }
            }
        }

        return $workflow;
    }

    /**
     * Insert validated workflows, rolling back new drafts if any insert fails.
     *
     * @param array<int, array<string, mixed>> $workflows Validated workflows.
     *
     * @return array<int, int>|WP_Error
     */
    private function import_workflows($workflows)
    {
        $createdIds = [];

        foreach ($workflows as $workflow) {
            $workflowId = wp_insert_post(
                wp_slash(
                    [
                        'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                        'post_status' => 'draft',
                        'post_title' => $workflow['title'],
                        'post_content' => $workflow['content'],
                        'post_excerpt' => $workflow['excerpt'],
                        'post_author' => get_current_user_id(),
                        'comment_status' => 'closed',
                        'ping_status' => 'closed',
                    ]
                ),
                true
            );

            if (is_wp_error($workflowId)) {
                $this->rollback_import($createdIds);
                return $workflowId;
            }

            $createdIds[] = $workflowId;

            foreach ($workflow['meta'] as $key => $values) {
                foreach ($values as $value) {
                    if (false === add_post_meta($workflowId, $key, wp_slash($value))) {
                        $this->rollback_import($createdIds);
                        return new WP_Error('import_failed');
                    }
                }
            }

            $termResult = $this->import_workflow_terms($workflowId, $workflow['taxonomies']);
            if (is_wp_error($termResult)) {
                $this->rollback_import($createdIds);
                return $termResult;
            }
        }

        return $createdIds;
    }

    /**
     * Restore extension taxonomies when they are available on the target site.
     *
     * @param int                                $workflowId Workflow post ID.
     * @param array<string, array<int, mixed>>   $taxonomies Portable taxonomy records.
     *
     * @return true|WP_Error
     */
    private function import_workflow_terms($workflowId, $taxonomies)
    {
        foreach ($taxonomies as $taxonomy => $terms) {
            $taxonomyObject = get_taxonomy($taxonomy);
            if (
                ! $taxonomyObject
                || ! in_array($taxonomy, get_object_taxonomies(PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW), true)
                || ! current_user_can($taxonomyObject->cap->assign_terms)
            ) {
                continue;
            }

            $termIds = [];
            foreach ($terms as $term) {
                $existing = term_exists($term['slug'], $taxonomy);
                if (! $existing && current_user_can($taxonomyObject->cap->manage_terms)) {
                    $existing = wp_insert_term($term['name'], $taxonomy, ['slug' => $term['slug']]);
                }

                if (is_wp_error($existing)) {
                    return $existing;
                }

                if ($existing) {
                    $termIds[] = is_array($existing) ? absint($existing['term_id']) : absint($existing);
                }
            }

            if (! empty($termIds)) {
                $result = wp_set_object_terms($workflowId, $termIds, $taxonomy, false);
                if (is_wp_error($result)) {
                    return $result;
                }
            }
        }

        return true;
    }

    /**
     * Delete only the drafts created by the current failed import.
     *
     * @param array<int, int> $workflowIds Newly created workflow IDs.
     */
    private function rollback_import($workflowIds)
    {
        foreach ($workflowIds as $workflowId) {
            wp_delete_post($workflowId, true);
        }
    }

    /**
     * Return a requested workflow or stop with a safe error.
     *
     * @param string $nonceAction Action-specific nonce prefix.
     *
     * @return WP_Post
     */
    private function get_requested_workflow($nonceAction)
    {
        $workflowId = isset($_GET['workflow_id']) ? absint($_GET['workflow_id']) : 0;
        check_admin_referer($nonceAction . '_' . $workflowId);

        $workflow = get_post($workflowId);

        if (! $workflow || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type) {
            wp_die(
                esc_html__('The requested notification does not exist.', 'publishpress'),
                '',
                ['response' => 404]
            );
        }

        return $workflow;
    }

    /**
     * Require access to notification workflows.
     */
    private function require_workflow_capability()
    {
        if (! current_user_can('edit_pp_notif_workflows')) {
            $this->die_forbidden();
        }
    }

    /**
     * Stop an unauthorized admin action.
     */
    private function die_forbidden()
    {
        wp_die(
            esc_html__('You do not have permission to manage notifications.', 'publishpress'),
            '',
            ['response' => 403]
        );
    }

    /**
     * Redirect to the workflow list with a notice.
     *
     * @param string $notice Notice key.
     */
    private function redirect_to_list($notice)
    {
        wp_safe_redirect(
            add_query_arg(
                [
                    'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    'ppnotif_notice' => sanitize_key($notice),
                ],
                admin_url('edit.php')
            )
        );
        exit;
    }

    /**
     * Redirect to the transfer page with a notice.
     *
     * @param string $notice Notice key.
     * @param int    $count  Imported workflow count.
     */
    private function redirect_to_transfer_page($notice, $count = 0)
    {
        $url = Navigation::url(
            static::PAGE_SLUG,
            [
                'ppnotif_notice' => sanitize_key($notice),
                'ppnotif_count' => absint($count),
            ]
        );

        wp_safe_redirect($url);
        exit;
    }

    /**
     * Limit imported strings without requiring the mbstring extension.
     *
     * @param string $value  Input value.
     * @param int    $length Maximum characters.
     *
     * @return string
     */
    private function limit_string($value, $length)
    {
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $length);
        }

        return substr($value, 0, $length);
    }
}
