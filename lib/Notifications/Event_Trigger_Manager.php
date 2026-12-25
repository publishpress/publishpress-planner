<?php
/**
 * Dispatches core, Multisite, and WooCommerce events to notification workflows.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Integrations\PublishPress_Cart;
use PublishPress\Notifications\Workflow\Step\Event\Event_Registry;

class Event_Trigger_Manager
{
    /**
     * Events already dispatched during this request.
     *
     * @var array<string, bool>
     */
    private $dispatched = [];

    /**
     * User metadata values captured before WordPress changes them.
     *
     * @var array<string, mixed>
     */
    private $pendingUserMetaUpdates = [];

    /**
     * User metadata values captured before WordPress deletes them.
     *
     * @var array<string, mixed>
     */
    private $pendingUserMetaDeletions = [];

    /**
     * Register hooks available in the current environment.
     */
    public function init()
    {
        add_action('user_register', [$this, 'user_registered'], 999, 2);
        add_action('set_user_role', [$this, 'user_role_changed'], 999, 3);
        add_action('wp_login_failed', [$this, 'user_login_failed'], 999, 2);
        add_action(
            'retrieve_password_key',
            [$this, 'user_password_reset_requested'],
            999,
            2
        );
        // Run before WordPress's password-change administrator email at priority 10.
        add_action('after_password_reset', [$this, 'user_password_changed'], 2, 2);
        add_action('profile_update', [$this, 'user_profile_updated'], 999, 3);
        add_filter(
            'update_user_metadata',
            [$this, 'capture_user_meta_before_update'],
            999,
            5
        );
        add_filter(
            'delete_user_metadata',
            [$this, 'capture_user_meta_before_delete'],
            999,
            5
        );
        add_action('added_user_meta', [$this, 'user_meta_added'], 999, 4);
        add_action('updated_user_meta', [$this, 'user_meta_updated'], 999, 4);
        add_action('deleted_user_meta', [$this, 'user_meta_deleted'], 999, 4);

        add_action('add_attachment', [$this, 'media_uploaded'], 999, 1);
        add_action('attachment_updated', [$this, 'media_updated'], 999, 3);
        add_action('wp_trash_post', [$this, 'media_trashed'], 999, 2);
        add_action('delete_attachment', [$this, 'media_deleted'], 999, 2);

        add_action('created_term', [$this, 'term_created'], 999, 4);
        add_action('edited_term', [$this, 'term_updated'], 999, 4);
        add_action('pre_delete_term', [$this, 'term_deleted'], 999, 2);

        add_action(
            'upgrader_process_complete',
            [$this, 'upgrader_process_complete'],
            999,
            2
        );
        add_action(
            '_core_updated_successfully',
            [$this, 'wordpress_core_updated'],
            999,
            1
        );

        if (is_multisite()) {
            add_action('wp_initialize_site', [$this, 'network_site_created'], 200, 2);
            add_action('wp_uninitialize_site', [$this, 'network_site_deleted'], 10, 1);
            add_action('user_register', [$this, 'network_user_created'], 999, 2);
            add_action('add_user_to_blog', [$this, 'network_user_added_to_site'], 999, 3);
            add_action(
                'remove_user_from_blog',
                [$this, 'network_user_removed_from_site'],
                1,
                3
            );
        }

        if (Event_Registry::is_woocommerce_active()) {
            $this->register_woocommerce_hooks();
        }

        if (Event_Registry::is_publishpress_cart_active()) {
            $this->register_publishpress_cart_hooks();
        }
    }

    /**
     * Dispatch an event after a WordPress user is registered.
     *
     * @param int   $userId User ID.
     * @param array $userdata Raw registration data.
     */
    public function user_registered($userId, $userdata = [])
    {
        $params = $this->user_params($userId);
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = 'registered';

        $this->dispatch('user_registered', $params);
    }

    /**
     * Dispatch an event after an existing user's role changes.
     *
     * New-user role assignment is covered by the registration event.
     *
     * @param int               $userId User ID.
     * @param string            $role New role.
     * @param array<int,string> $oldRoles Previous roles.
     */
    public function user_role_changed($userId, $role, $oldRoles)
    {
        $oldRoles = array_values(array_filter(array_map('sanitize_key', (array) $oldRoles)));
        $role = sanitize_key($role);

        if (empty($oldRoles) || [$role] === $oldRoles) {
            return;
        }

        $params = $this->user_params($userId);
        $params['old_roles'] = $oldRoles;
        $params['new_role'] = $role;
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = md5(implode(',', $oldRoles) . ':' . $role);

        $this->dispatch('user_role_changed', $params);
    }

    /**
     * Dispatch a failed-login event without exposing passwords or error messages.
     *
     * @param string         $username Attempted username or email address.
     * @param \WP_Error|null $error Authentication error.
     */
    public function user_login_failed($username, $error = null)
    {
        $username = substr(sanitize_text_field((string) $username), 0, 100);
        $user = get_user_by('login', $username);
        if (! $user instanceof \WP_User && is_email($username)) {
            $user = get_user_by('email', $username);
        }

        $params = $user instanceof \WP_User
            ? $this->user_params($user->ID)
            : [
                'object_id' => 0,
                'object_type' => 'user',
                'object_label' => $username ?: __(
                    'Unknown user',
                    'publishpress'
                ),
                'affected_user_id' => 0,
                'affected_user_login' => $username,
                'affected_user_email' => '',
                'affected_user_display_name' => '',
                'affected_user_roles' => [],
            ];
        $params['attempted_login'] = $username;
        $params['ip_address'] = $this->get_request_ip_address();
        $params['failure_codes'] = $error instanceof \WP_Error
            ? array_map('sanitize_key', $error->get_error_codes())
            : [];
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = md5(
            $username . ':' . $params['ip_address'] . ':' . wp_json_encode(
                $params['failure_codes']
            )
        );

        $this->dispatch('user_login_failed', $params);
    }

    /**
     * Dispatch an event when a password-reset email is requested.
     *
     * The reset key is deliberately excluded from notification data.
     *
     * @param string $userLogin Username.
     * @param string $resetKey Secret reset key, deliberately unused.
     */
    public function user_password_reset_requested($userLogin, $resetKey = '')
    {
        $user = get_user_by('login', (string) $userLogin);
        if (! $user instanceof \WP_User) {
            return;
        }

        $params = $this->user_params($user->ID);
        $params['password_event'] = 'reset_requested';
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = 'reset-requested';

        $this->dispatch('user_password_reset_requested', $params);
    }

    /**
     * Dispatch an event after a password reset succeeds.
     *
     * @param \WP_User $user User whose password changed.
     * @param string   $newPassword New password, deliberately unused.
     */
    public function user_password_changed($user, $newPassword = '')
    {
        if (! $user instanceof \WP_User) {
            return;
        }

        $this->dispatch_user_password_changed($user->ID, 'reset');
    }

    /**
     * Detect password changes made from a user profile or Users screen.
     *
     * @param int      $userId User ID.
     * @param \WP_User $oldUserData User data before the update.
     * @param array    $userdata Submitted user data.
     */
    public function user_profile_updated($userId, $oldUserData, $userdata = [])
    {
        $user = get_userdata($userId);
        if (
            ! $user instanceof \WP_User
            || ! $oldUserData instanceof \WP_User
            || hash_equals((string) $oldUserData->user_pass, (string) $user->user_pass)
        ) {
            return;
        }

        $this->dispatch_user_password_changed($userId, 'profile');
    }

    /**
     * Capture a user custom field before WordPress updates it.
     *
     * @param mixed  $check Short-circuit value from an earlier filter.
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param mixed  $metaValue New value.
     * @param mixed  $previousValue Optional value used to match metadata rows.
     *
     * @return mixed
     */
    public function capture_user_meta_before_update(
        $check,
        $userId,
        $metaKey,
        $metaValue,
        $previousValue
    ) {
        if (null !== $check || ! $this->can_track_user_meta($userId, $metaKey)) {
            return $check;
        }

        $this->pendingUserMetaUpdates[
            $this->user_meta_cache_key($userId, $metaKey)
        ] = get_user_meta($userId, $metaKey, true);

        return $check;
    }

    /**
     * Capture a user custom field before WordPress deletes it.
     *
     * @param mixed  $check Short-circuit value from an earlier filter.
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param mixed  $metaValue Optional value used to match metadata rows.
     * @param bool   $deleteAll Whether all matching user metadata is deleted.
     *
     * @return mixed
     */
    public function capture_user_meta_before_delete(
        $check,
        $userId,
        $metaKey,
        $metaValue,
        $deleteAll
    ) {
        if (null !== $check || ! $this->can_track_user_meta($userId, $metaKey)) {
            return $check;
        }

        $values = get_user_meta($userId, $metaKey, false);
        $this->pendingUserMetaDeletions[
            $this->user_meta_cache_key($userId, $metaKey)
        ] = 1 === count($values) ? reset($values) : $values;

        return $check;
    }

    /**
     * Dispatch a user custom-field-added event.
     *
     * @param int    $metaId Metadata row ID.
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param mixed  $metaValue Added value.
     */
    public function user_meta_added($metaId, $userId, $metaKey, $metaValue)
    {
        $this->dispatch_user_meta_change(
            $userId,
            $metaKey,
            'added',
            '',
            $metaValue
        );
    }

    /**
     * Dispatch a user custom-field-updated event.
     *
     * @param int    $metaId Metadata row ID.
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param mixed  $metaValue New value.
     */
    public function user_meta_updated($metaId, $userId, $metaKey, $metaValue)
    {
        $cacheKey = $this->user_meta_cache_key($userId, $metaKey);
        $oldValue = array_key_exists($cacheKey, $this->pendingUserMetaUpdates)
            ? $this->pendingUserMetaUpdates[$cacheKey]
            : '';
        unset($this->pendingUserMetaUpdates[$cacheKey]);

        $this->dispatch_user_meta_change(
            $userId,
            $metaKey,
            'updated',
            $oldValue,
            $metaValue
        );
    }

    /**
     * Dispatch a user custom-field-deleted event.
     *
     * @param array  $metaIds Deleted metadata row IDs.
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param mixed  $metaValue Deleted value.
     */
    public function user_meta_deleted($metaIds, $userId, $metaKey, $metaValue)
    {
        $cacheKey = $this->user_meta_cache_key($userId, $metaKey);
        $oldValue = array_key_exists($cacheKey, $this->pendingUserMetaDeletions)
            ? $this->pendingUserMetaDeletions[$cacheKey]
            : $metaValue;
        unset($this->pendingUserMetaDeletions[$cacheKey]);

        $this->dispatch_user_meta_change(
            $userId,
            $metaKey,
            'deleted',
            $oldValue,
            ''
        );
    }

    /**
     * Dispatch a normalized user custom-field event.
     *
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     * @param string $changeType Added, updated, or deleted.
     * @param mixed  $oldValue Previous value.
     * @param mixed  $newValue New value.
     */
    private function dispatch_user_meta_change(
        $userId,
        $metaKey,
        $changeType,
        $oldValue,
        $newValue
    ) {
        if (! $this->can_track_user_meta($userId, $metaKey)) {
            return;
        }

        $params = $this->user_params($userId);
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Event payload key, not a database query.
        $params['meta_key'] = (string) $metaKey;
        $params['meta_change_type'] = sanitize_key($changeType);
        $params['meta_old_value'] = $oldValue;
        $params['meta_new_value'] = $newValue;
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = md5(
            absint($userId)
            . '|' . (string) $metaKey
            . '|' . sanitize_key($changeType)
            . '|' . maybe_serialize($oldValue)
            . '|' . maybe_serialize($newValue)
        );

        $this->dispatch('user_meta_change', $params);
    }

    /**
     * Check whether a user metadata key is safe to expose to workflows.
     *
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     *
     * @return bool
     */
    private function can_track_user_meta($userId, $metaKey)
    {
        $userId = absint($userId);
        $metaKey = is_scalar($metaKey) ? (string) $metaKey : '';
        if ($userId < 1 || '' === $metaKey) {
            return false;
        }

        $blockedKeys = [
            'session_tokens',
            '_application_passwords',
            'dismissed_wp_pointers',
        ];
        $isBlocked = in_array($metaKey, $blockedKeys, true)
            || 0 === strpos($metaKey, '_psppno_')
            || (bool) preg_match('/(^|_)capabilities$/', $metaKey)
            || (bool) preg_match('/(^|_)user_level$/', $metaKey);

        /**
         * Filters whether a user metadata key can trigger notifications.
         *
         * Security-sensitive WordPress keys are blocked by default.
         *
         * @param bool   $canTrack Whether the metadata key can be tracked.
         * @param int    $userId User ID.
         * @param string $metaKey Metadata key.
         */
        return (bool) apply_filters(
            'publishpress_notifications_track_user_meta_key',
            ! $isBlocked,
            $userId,
            $metaKey
        );
    }

    /**
     * Build a request-local user metadata cache key.
     *
     * @param int    $userId User ID.
     * @param string $metaKey Metadata key.
     *
     * @return string
     */
    private function user_meta_cache_key($userId, $metaKey)
    {
        return absint($userId) . ':' . md5((string) $metaKey);
    }

    /**
     * Register WooCommerce lifecycle hooks.
     */
    private function register_woocommerce_hooks()
    {
        add_action('woocommerce_new_order', [$this, 'woocommerce_order_created'], 999, 2);
        add_action(
            'woocommerce_order_status_changed',
            [$this, 'woocommerce_order_status_changed'],
            999,
            4
        );
        add_action(
            'woocommerce_payment_complete',
            [$this, 'woocommerce_payment_completed'],
            999,
            2
        );
        add_action(
            'woocommerce_order_refunded',
            [$this, 'woocommerce_order_refunded'],
            999,
            2
        );
        add_action(
            'woocommerce_order_note_added',
            [$this, 'woocommerce_order_note_added'],
            999,
            2
        );
        add_action(
            'woocommerce_before_trash_order',
            [$this, 'woocommerce_order_deleted'],
            999,
            2
        );
        add_action(
            'woocommerce_before_delete_order',
            [$this, 'woocommerce_order_deleted'],
            999,
            2
        );
        add_action(
            'woocommerce_trash_order',
            [$this, 'woocommerce_order_deleted'],
            999,
            1
        );
        add_action(
            'woocommerce_delete_order',
            [$this, 'woocommerce_order_deleted'],
            999,
            1
        );

        add_action(
            'woocommerce_created_customer',
            [$this, 'woocommerce_customer_created'],
            999,
            3
        );
        add_action(
            'woocommerce_update_customer',
            [$this, 'woocommerce_customer_updated'],
            999,
            2
        );
        add_action(
            'woocommerce_delete_customer',
            [$this, 'woocommerce_customer_deleted'],
            999,
            1
        );

        add_action('woocommerce_new_product', [$this, 'woocommerce_product_created'], 999, 2);
        add_action(
            'woocommerce_new_product_variation',
            [$this, 'woocommerce_product_created'],
            999,
            2
        );
        add_action(
            'woocommerce_update_product',
            [$this, 'woocommerce_product_updated'],
            999,
            2
        );
        add_action(
            'woocommerce_update_product_variation',
            [$this, 'woocommerce_product_updated'],
            999,
            2
        );
        add_action(
            'woocommerce_trash_product',
            [$this, 'woocommerce_product_deleted'],
            999,
            1
        );
        add_action(
            'woocommerce_delete_product',
            [$this, 'woocommerce_product_deleted'],
            999,
            1
        );
        add_action(
            'woocommerce_trash_product_variation',
            [$this, 'woocommerce_product_deleted'],
            999,
            1
        );
        add_action(
            'woocommerce_delete_product_variation',
            [$this, 'woocommerce_product_deleted'],
            999,
            1
        );

        add_action('woocommerce_low_stock', [$this, 'woocommerce_low_stock'], 999, 1);
        add_action('woocommerce_no_stock', [$this, 'woocommerce_out_of_stock'], 999, 1);
        add_action(
            'woocommerce_product_on_backorder',
            [$this, 'woocommerce_product_backordered'],
            999,
            1
        );

        add_action('woocommerce_new_coupon', [$this, 'woocommerce_coupon_created'], 999, 2);
        add_action('woocommerce_update_coupon', [$this, 'woocommerce_coupon_updated'], 999, 2);
        add_action(
            'woocommerce_trash_coupon',
            [$this, 'woocommerce_coupon_deleted'],
            999,
            1
        );
        add_action(
            'woocommerce_delete_coupon',
            [$this, 'woocommerce_coupon_deleted'],
            999,
            1
        );

        add_action('wp_insert_comment', [$this, 'woocommerce_review_inserted'], 1000, 2);
        add_action(
            'transition_comment_status',
            [$this, 'woocommerce_review_status_changed'],
            1000,
            3
        );
    }

    /**
     * Register PublishPress Cart lifecycle hooks.
     */
    private function register_publishpress_cart_hooks()
    {
        add_action(
            'ppcart_order_created',
            [$this, 'publishpress_cart_order_created'],
            999,
            1
        );
        // Legacy Stripe checkout hook. Its misspelling is part of Cart's public API.
        add_action(
            'ppcart_fter_order_created',
            [$this, 'publishpress_cart_legacy_record_created'],
            999,
            3
        );
        add_action(
            'ppcart_run_after_integrations',
            [$this, 'publishpress_cart_after_integrations'],
            999,
            3
        );
        add_filter(
            'ppcart_cancel_subscription',
            [$this, 'publishpress_cart_subscription_canceled'],
            999,
            5
        );
    }

    /**
     * Dispatch an event after a media item is uploaded.
     *
     * @param int $attachmentId Attachment ID.
     */
    public function media_uploaded($attachmentId)
    {
        $attachment = get_post($attachmentId);
        if (! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type) {
            return;
        }

        $this->dispatch(
            'media_uploaded',
            array_merge(
                $this->media_params($attachment),
                [
                    'post_id' => (int) $attachmentId,
                    'new_status' => $attachment->post_status,
                    'old_status' => 'new',
                ]
            )
        );
    }

    /**
     * Dispatch an event after media details are updated.
     *
     * @param int      $attachmentId Attachment ID.
     * @param \WP_Post $postAfter Updated attachment.
     * @param \WP_Post $postBefore Previous attachment.
     */
    public function media_updated($attachmentId, $postAfter, $postBefore)
    {
        if (! $postAfter instanceof \WP_Post || 'attachment' !== $postAfter->post_type) {
            return;
        }

        $this->dispatch(
            'media_updated',
            array_merge(
                $this->media_params($postAfter),
                [
                    'post_id' => (int) $attachmentId,
                    'new_status' => $postAfter->post_status,
                    'old_status' => $postBefore instanceof \WP_Post
                        ? $postBefore->post_status
                        : $postAfter->post_status,
                ]
            )
        );
    }

    /**
     * Dispatch an event before a media item is moved to Trash.
     *
     * @param int    $postId Attachment ID.
     * @param string $previousStatus Status before Trash.
     */
    public function media_trashed($postId, $previousStatus = '')
    {
        $attachment = get_post($postId);
        if (! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type) {
            return;
        }

        $params = $this->media_params($attachment);
        $params['old_status'] = sanitize_key(
            $previousStatus ?: $attachment->post_status
        );
        $params['new_status'] = 'trash';
        $params['event_instance_id'] = 'trash';

        $this->dispatch('media_trashed', $params);
    }

    /**
     * Dispatch an event before a media item is permanently deleted.
     *
     * @param int           $postId Attachment ID.
     * @param \WP_Post|null $post Attachment snapshot.
     */
    public function media_deleted($postId, $post = null)
    {
        if (! $post instanceof \WP_Post) {
            $post = get_post($postId);
        }
        if (! $post instanceof \WP_Post || 'attachment' !== $post->post_type) {
            return;
        }

        $params = $this->media_params($post);
        $params['old_status'] = sanitize_key($post->post_status);
        $params['new_status'] = 'deleted';
        $params['event_instance_id'] = 'delete';

        $this->dispatch('media_deleted', $params);
    }

    /**
     * Dispatch a new category, tag, or custom taxonomy term event.
     *
     * @param int    $termId Term ID.
     * @param int    $termTaxonomyId Term taxonomy ID.
     * @param string $taxonomy Taxonomy slug.
     * @param array  $args Term arguments.
     */
    public function term_created($termId, $termTaxonomyId, $taxonomy, $args = [])
    {
        $term = get_term($termId, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return;
        }

        $this->dispatch(
            $this->term_event_name($taxonomy, 'created'),
            $this->term_params($term, $termTaxonomyId)
        );
    }

    /**
     * Dispatch an updated category, tag, or custom taxonomy term event.
     *
     * @param int    $termId Term ID.
     * @param int    $termTaxonomyId Term taxonomy ID.
     * @param string $taxonomy Taxonomy slug.
     * @param array  $args Term arguments.
     */
    public function term_updated($termId, $termTaxonomyId, $taxonomy, $args = [])
    {
        $term = get_term($termId, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return;
        }

        $params = $this->term_params($term, $termTaxonomyId);
        $params['event_instance_id'] = 'updated';
        $this->dispatch($this->term_event_name($taxonomy, 'updated'), $params);
    }

    /**
     * Dispatch a category, tag, or custom taxonomy term event before deletion.
     *
     * @param int    $termId Term ID.
     * @param string $taxonomy Taxonomy slug.
     */
    public function term_deleted($termId, $taxonomy)
    {
        $term = get_term($termId, $taxonomy);
        if (! $term instanceof \WP_Term) {
            return;
        }

        $params = $this->term_params($term, $term->term_taxonomy_id);
        $params['event_instance_id'] = 'deleted';
        $this->dispatch($this->term_event_name($taxonomy, 'deleted'), $params);
    }

    /**
     * Dispatch plugin and theme events after WordPress completes an update.
     *
     * @param \WP_Upgrader         $upgrader Upgrader instance.
     * @param array<string, mixed> $hookExtra Update context.
     */
    public function upgrader_process_complete($upgrader, $hookExtra)
    {
        $hookExtra = is_array($hookExtra) ? $hookExtra : [];
        if (
            'update' !== (isset($hookExtra['action']) ? $hookExtra['action'] : '')
            || empty($hookExtra['type'])
        ) {
            return;
        }

        if ('plugin' === $hookExtra['type']) {
            $plugins = isset($hookExtra['plugins'])
                ? (array) $hookExtra['plugins']
                : [];
            if (empty($plugins) && ! empty($hookExtra['plugin'])) {
                $plugins[] = $hookExtra['plugin'];
            }

            foreach (array_unique($plugins) as $pluginFile) {
                $this->dispatch_plugin_updated($pluginFile, $upgrader);
            }
        } elseif ('theme' === $hookExtra['type']) {
            $themes = isset($hookExtra['themes'])
                ? (array) $hookExtra['themes']
                : [];
            if (empty($themes) && ! empty($hookExtra['theme'])) {
                $themes[] = $hookExtra['theme'];
            }

            foreach (array_unique($themes) as $themeSlug) {
                $this->dispatch_theme_updated($themeSlug, $upgrader);
            }
        }
    }

    /**
     * Dispatch an event after a WordPress core update succeeds.
     *
     * @param string $newVersion Installed WordPress version.
     */
    public function wordpress_core_updated($newVersion)
    {
        global $wp_version;

        $newVersion = sanitize_text_field((string) $newVersion);
        $oldVersion = sanitize_text_field((string) $wp_version);
        if ($oldVersion === $newVersion) {
            $oldVersion = '';
        }

        $this->dispatch(
            'wordpress_core_updated',
            $this->system_update_params(
                'core',
                __('WordPress core', 'publishpress'),
                'wordpress',
                '',
                $oldVersion,
                $newVersion
            )
        );
    }

    /**
     * Dispatch a new Multisite site event.
     *
     * @param \WP_Site $site New site.
     * @param array    $args Initialization arguments.
     */
    public function network_site_created($site, $args)
    {
        if (! $site instanceof \WP_Site) {
            return;
        }

        $this->dispatch(
            'network_site_created',
            $this->site_params(
                $site,
                isset($args['title']) ? $args['title'] : ''
            )
        );
    }

    /**
     * Dispatch a deleted Multisite site event.
     *
     * @param \WP_Site $site Deleted site.
     */
    public function network_site_deleted($site)
    {
        if ($site instanceof \WP_Site) {
            $this->dispatch('network_site_deleted', $this->site_params($site));
        }
    }

    /**
     * Dispatch a new network user event.
     *
     * @param int   $userId User ID.
     * @param array $userdata Raw user data.
     */
    public function network_user_created($userId, $userdata = [])
    {
        $this->dispatch(
            'network_user_created',
            $this->user_params($userId)
        );
    }

    /**
     * Dispatch an event after a user is added to a network site.
     *
     * @param int    $userId User ID.
     * @param string $role User role.
     * @param int    $blogId Site ID.
     */
    public function network_user_added_to_site($userId, $role, $blogId)
    {
        $params = array_merge(
            $this->user_params($userId),
            $this->site_params(get_site($blogId))
        );
        $params['site_role'] = sanitize_key($role);

        $this->dispatch('network_user_added_to_site', $params);
    }

    /**
     * Dispatch an event before a user is removed from a network site.
     *
     * @param int $userId User ID.
     * @param int $blogId Site ID.
     * @param int $reassignId Reassignment user ID.
     */
    public function network_user_removed_from_site($userId, $blogId, $reassignId)
    {
        $params = array_merge(
            $this->user_params($userId),
            $this->site_params(get_site($blogId))
        );
        $params['reassign_user_id'] = absint($reassignId);

        $this->dispatch('network_user_removed_from_site', $params);
    }

    /**
     * Dispatch an event after a PublishPress Cart order is created.
     *
     * @param mixed $order Cart order object or data.
     */
    public function publishpress_cart_order_created($order)
    {
        $this->dispatch(
            'publishpress_cart_order_created',
            PublishPress_Cart::order_params(
                $order,
                ['event_instance_id' => 'created']
            )
        );
    }

    /**
     * Support Cart's legacy Stripe record-created hook.
     *
     * The hook is shared by orders and subscriptions. Subscription creation is
     * followed through its first lifecycle status instead of being reported as
     * an order.
     *
     * @param int                 $recordId Cart record ID.
     * @param string              $status Record status.
     * @param array<string,mixed> $recordData Record data.
     */
    public function publishpress_cart_legacy_record_created(
        $recordId,
        $status = '',
        $recordData = []
    ) {
        $postType = get_post_type($recordId);
        $isOrder = function_exists('ppcart_is_order_post_type')
            ? ppcart_is_order_post_type($postType)
            : 'ppcart_order' === $postType;
        if (! $isOrder) {
            return;
        }

        $recordData = is_array($recordData) ? $recordData : [];
        $recordData['ID'] = absint($recordId);
        $recordData['status'] = sanitize_key((string) $status);
        $this->publishpress_cart_order_created($recordData);
    }

    /**
     * Dispatch a PublishPress Cart lifecycle event after its integrations run.
     *
     * @param string              $status Cart status.
     * @param array<string,mixed> $recordData Cart record data.
     * @param string              $eventType Order, subscription, or renewal.
     */
    public function publishpress_cart_after_integrations(
        $status,
        $recordData,
        $eventType = 'order'
    ) {
        $event = PublishPress_Cart::event_for_status($status, $eventType);
        if ('' === $event) {
            return;
        }

        $extra = [
            'new_status' => sanitize_key((string) $status),
            'event_instance_id' => sanitize_key((string) $status),
        ];
        if ('publishpress_cart_order_refunded' === $event) {
            $refundParams = PublishPress_Cart::order_params($recordData);
            if (! empty($refundParams['refund_id'])) {
                $extra['event_instance_id'] = 'refund-'
                    . sanitize_key((string) $refundParams['refund_id']);
            }
        }

        $params = 'subscription' === sanitize_key((string) $eventType)
            ? PublishPress_Cart::subscription_params($recordData, $extra)
            : PublishPress_Cart::order_params($recordData, $extra);
        $this->dispatch($event, $params);
    }

    /**
     * Dispatch an event when cancellation is scheduled for period end.
     *
     * @param bool  $canceled Whether Cart accepted the cancellation.
     * @param mixed $subscription Cart subscription object or data.
     * @param mixed $gatewayId Payment-provider subscription ID.
     * @param bool  $now Whether cancellation is immediate.
     * @param array $options Gateway cancellation options.
     *
     * @return bool
     */
    public function publishpress_cart_subscription_canceled(
        $canceled,
        $subscription,
        $gatewayId,
        $now,
        $options = []
    ) {
        if ($canceled && ! $now) {
            $this->dispatch(
                'publishpress_cart_subscription_cancellation_scheduled',
                PublishPress_Cart::subscription_params(
                    $subscription,
                    [
                        'cancellation_timing' => 'period_end',
                        'cart_subscription_gateway_id' => sanitize_text_field(
                            (string) $gatewayId
                        ),
                        'event_instance_id' => 'cancel-period-end',
                    ]
                )
            );
        }

        return (bool) $canceled;
    }

    /**
     * @param int             $orderId Order ID.
     * @param \WC_Order|false $order Order object.
     */
    public function woocommerce_order_created($orderId, $order = false)
    {
        $this->dispatch_woocommerce_order('woocommerce_order_created', $orderId, $order);
    }

    /**
     * @param int       $orderId Order ID.
     * @param string    $oldStatus Previous status.
     * @param string    $newStatus New status.
     * @param \WC_Order $order Order object.
     */
    public function woocommerce_order_status_changed($orderId, $oldStatus, $newStatus, $order)
    {
        $this->dispatch_woocommerce_order(
            'woocommerce_order_status_changed',
            $orderId,
            $order,
            [
                'old_status' => sanitize_key($oldStatus),
                'new_status' => sanitize_key($newStatus),
                'event_instance_id' => sanitize_key($oldStatus . '-to-' . $newStatus),
            ]
        );
    }

    /**
     * @param int    $orderId Order ID.
     * @param string $transactionId Transaction ID.
     */
    public function woocommerce_payment_completed($orderId, $transactionId = '')
    {
        $this->dispatch_woocommerce_order(
            'woocommerce_payment_completed',
            $orderId,
            false,
            [
                'transaction_id' => sanitize_text_field((string) $transactionId),
                'event_instance_id' => $transactionId
                    ? sanitize_text_field((string) $transactionId)
                    : 'payment',
            ]
        );
    }

    /**
     * @param int $orderId Order ID.
     * @param int $refundId Refund ID.
     */
    public function woocommerce_order_refunded($orderId, $refundId)
    {
        $params = [
            'refund_id' => absint($refundId),
            'event_instance_id' => 'refund-' . absint($refundId),
        ];
        if (function_exists('wc_get_order')) {
            $refund = wc_get_order($refundId);
            if ($refund && is_callable([$refund, 'get_amount'])) {
                $params['refund_amount'] = $refund->get_amount();
                $params['refund_reason'] = $refund->get_reason();
            }
        }

        $this->dispatch_woocommerce_order(
            'woocommerce_order_refunded',
            $orderId,
            false,
            $params
        );
    }

    /**
     * @param int       $commentId Note comment ID.
     * @param \WC_Order $order Order object.
     */
    public function woocommerce_order_note_added($commentId, $order)
    {
        $comment = get_comment($commentId);
        $this->dispatch_woocommerce_order(
            'woocommerce_order_note_added',
            is_object($order) && is_callable([$order, 'get_id']) ? $order->get_id() : 0,
            $order,
            [
                'order_note_id' => absint($commentId),
                'order_note' => $comment instanceof \WP_Comment
                    ? $comment->comment_content
                    : '',
                'event_instance_id' => 'note-' . absint($commentId),
            ]
        );
    }

    /**
     * @param int       $orderId Order ID.
     * @param \WC_Order $order Order object.
     */
    public function woocommerce_order_deleted($orderId, $order = null)
    {
        $this->dispatch_woocommerce_order(
            'woocommerce_order_deleted',
            $orderId,
            $order,
            ['event_instance_id' => 'delete']
        );
    }

    /**
     * @param int    $customerId Customer ID.
     * @param array  $customerData Customer registration data.
     * @param string $generatedPassword Whether a password was generated.
     */
    public function woocommerce_customer_created(
        $customerId,
        $customerData = [],
        $generatedPassword = ''
    ) {
        $params = $this->woocommerce_customer_params($customerId);
        $params['password_generated'] = (bool) $generatedPassword;
        $this->dispatch('woocommerce_customer_created', $params);
    }

    /**
     * @param int          $customerId Customer ID.
     * @param \WC_Customer $customer Customer object.
     */
    public function woocommerce_customer_updated($customerId, $customer = null)
    {
        $this->dispatch(
            'woocommerce_customer_updated',
            $this->woocommerce_customer_params($customerId, $customer)
        );
    }

    /**
     * @param int $customerId Customer ID.
     */
    public function woocommerce_customer_deleted($customerId)
    {
        $this->dispatch(
            'woocommerce_customer_deleted',
            [
                'object_id' => absint($customerId),
                'object_type' => 'customer',
                'object_label' => sprintf(
                    /* translators: %d: Customer user ID. */
                    __('Customer #%d', 'publishpress'),
                    $customerId
                ),
                'customer_id' => absint($customerId),
                'affected_user_id' => absint($customerId),
            ]
        );
    }

    /**
     * @param int         $productId Product ID.
     * @param \WC_Product $product Product object.
     */
    public function woocommerce_product_created($productId, $product = null)
    {
        $this->dispatch_woocommerce_product('woocommerce_product_created', $productId, $product);
    }

    /**
     * @param int         $productId Product ID.
     * @param \WC_Product $product Product object.
     */
    public function woocommerce_product_updated($productId, $product = null)
    {
        $this->dispatch_woocommerce_product('woocommerce_product_updated', $productId, $product);
    }

    /**
     * @param int $productId Product ID.
     */
    public function woocommerce_product_deleted($productId)
    {
        $this->dispatch_woocommerce_product(
            'woocommerce_product_deleted',
            $productId,
            null,
            [
                'object_label' => sprintf(
                    /* translators: %d: Product ID. */
                    __('Product #%d', 'publishpress'),
                    $productId
                ),
            ]
        );
    }

    /**
     * @param \WC_Product $product Product object.
     */
    public function woocommerce_low_stock($product)
    {
        $this->dispatch_woocommerce_product('woocommerce_low_stock', 0, $product);
    }

    /**
     * @param \WC_Product $product Product object.
     */
    public function woocommerce_out_of_stock($product)
    {
        $this->dispatch_woocommerce_product('woocommerce_out_of_stock', 0, $product);
    }

    /**
     * @param array<string, mixed> $args Backorder details.
     */
    public function woocommerce_product_backordered($args)
    {
        $args = is_array($args) ? $args : [];
        $product = isset($args['product']) ? $args['product'] : null;
        $extra = [
            'order_id' => isset($args['order_id']) ? absint($args['order_id']) : 0,
            'backorder_quantity' => isset($args['quantity'])
                ? (float) $args['quantity']
                : 0,
            'event_instance_id' => 'order-'
                . (isset($args['order_id']) ? absint($args['order_id']) : 0),
        ];

        $this->dispatch_woocommerce_product(
            'woocommerce_product_backordered',
            0,
            $product,
            $extra
        );
    }

    /**
     * @param int        $couponId Coupon ID.
     * @param \WC_Coupon $coupon Coupon object.
     */
    public function woocommerce_coupon_created($couponId, $coupon = null)
    {
        $this->dispatch_woocommerce_coupon('woocommerce_coupon_created', $couponId, $coupon);
    }

    /**
     * @param int        $couponId Coupon ID.
     * @param \WC_Coupon $coupon Coupon object.
     */
    public function woocommerce_coupon_updated($couponId, $coupon = null)
    {
        $this->dispatch_woocommerce_coupon('woocommerce_coupon_updated', $couponId, $coupon);
    }

    /**
     * @param int $couponId Coupon ID.
     */
    public function woocommerce_coupon_deleted($couponId)
    {
        $this->dispatch_woocommerce_coupon(
            'woocommerce_coupon_deleted',
            $couponId,
            null,
            [
                'object_label' => sprintf(
                    /* translators: %d: Coupon ID. */
                    __('Coupon #%d', 'publishpress'),
                    $couponId
                ),
            ]
        );
    }

    /**
     * Dispatch product review publication or moderation events.
     *
     * @param int         $commentId Comment ID.
     * @param \WP_Comment $comment Comment object.
     */
    public function woocommerce_review_inserted($commentId, $comment)
    {
        if (! $this->is_product_review($comment)) {
            return;
        }

        if ($this->is_approved_comment($comment->comment_approved)) {
            $this->dispatch_woocommerce_review('woocommerce_review_added', $comment);
        } elseif ($this->is_pending_comment($comment->comment_approved)) {
            $this->dispatch_woocommerce_review(
                'woocommerce_review_awaiting_moderation',
                $comment
            );
        }
    }

    /**
     * Dispatch a product review approval event.
     *
     * @param string      $newStatus New comment status.
     * @param string      $oldStatus Previous comment status.
     * @param \WP_Comment $comment Comment object.
     */
    public function woocommerce_review_status_changed($newStatus, $oldStatus, $comment)
    {
        if (
            ! $this->is_product_review($comment)
            || ! $this->is_approved_comment($newStatus)
            || $this->is_approved_comment($oldStatus)
        ) {
            return;
        }

        $this->dispatch_woocommerce_review(
            'woocommerce_review_approved',
            $comment,
            [
                'comment_old_status' => sanitize_key($oldStatus),
                'comment_new_status' => sanitize_key($newStatus),
            ]
        );
    }

    /**
     * Dispatch one event using its registry metadata.
     *
     * @param string               $event Event name.
     * @param array<string, mixed> $params Event data.
     */
    private function dispatch($event, $params)
    {
        $definition = Event_Registry::get_definition($event);
        if (null === $definition || empty($definition['meta_key'])) {
            return;
        }

        $objectId = isset($params['object_id']) ? absint($params['object_id']) : 0;
        $instanceId = isset($params['event_instance_id'])
            ? sanitize_key((string) $params['event_instance_id'])
            : md5(wp_json_encode($params));
        $dedupeKey = sanitize_key($event) . ':' . $objectId . ':' . $instanceId;
        if (isset($this->dispatched[$dedupeKey])) {
            return;
        }

        /**
         * Filters whether a registered platform event should trigger workflows.
         *
         * @param bool                 $shouldDispatch Whether to dispatch.
         * @param string               $event Event name.
         * @param array<string, mixed> $params Event data.
         */
        if (! apply_filters(
            'publishpress_notifications_should_dispatch_registered_event',
            true,
            $event,
            $params
        )) {
            return;
        }

        $this->dispatched[$dedupeKey] = true;
        do_action(
            'publishpress_notifications_trigger_workflows',
            [
                'event' => sanitize_key($event),
                'event_key' => sanitize_key($definition['meta_key']),
                'user_id' => get_current_user_id(),
                'params' => $params,
            ]
        );
    }

    /**
     * Dispatch one WooCommerce order event using CRUD data.
     *
     * @param string               $event Event name.
     * @param int                  $orderId Order ID.
     * @param mixed                $order Order object.
     * @param array<string, mixed> $extra Additional event data.
     */
    private function dispatch_woocommerce_order($event, $orderId, $order = false, $extra = [])
    {
        if (! $order && function_exists('wc_get_order')) {
            $order = wc_get_order($orderId);
        }

        $params = [
            'object_id' => absint($orderId),
            'object_type' => 'order',
            'object_label' => sprintf(
                /* translators: %s: Order number. */
                __('Order #%s', 'publishpress'),
                is_object($order) && is_callable([$order, 'get_order_number'])
                    ? $order->get_order_number()
                    : absint($orderId)
            ),
            'order_id' => absint($orderId),
        ];

        if (is_object($order)) {
            $params['order_number'] = is_callable([$order, 'get_order_number'])
                ? $order->get_order_number()
                : $orderId;
            $params['order_status'] = is_callable([$order, 'get_status'])
                ? $order->get_status()
                : '';
            $params['order_total'] = is_callable([$order, 'get_total'])
                ? $order->get_total()
                : '';
            $params['order_currency'] = is_callable([$order, 'get_currency'])
                ? $order->get_currency()
                : '';
            $params['customer_id'] = is_callable([$order, 'get_customer_id'])
                ? $order->get_customer_id()
                : 0;
        }

        $this->dispatch($event, array_merge($params, $extra));
    }

    /**
     * Dispatch one WooCommerce product event.
     *
     * @param string               $event Event name.
     * @param int                  $productId Product ID.
     * @param mixed                $product Product object.
     * @param array<string, mixed> $extra Additional event data.
     */
    private function dispatch_woocommerce_product($event, $productId, $product = null, $extra = [])
    {
        if (! $product && $productId && function_exists('wc_get_product')) {
            $product = wc_get_product($productId);
        }
        if (is_object($product) && is_callable([$product, 'get_id'])) {
            $productId = $product->get_id();
        }

        $params = [
            'object_id' => absint($productId),
            'object_type' => 'product',
            'object_label' => is_object($product) && is_callable([$product, 'get_name'])
                ? $product->get_name()
                : sprintf(
                    /* translators: %d: Product ID. */
                    __('Product #%d', 'publishpress'),
                    $productId
                ),
            'product_id' => absint($productId),
        ];
        if (Event_Registry::requires_content($event)) {
            $params['post_id'] = absint($productId);
        }

        if (is_object($product)) {
            $params['product_name'] = is_callable([$product, 'get_name'])
                ? $product->get_name()
                : '';
            $params['product_sku'] = is_callable([$product, 'get_sku'])
                ? $product->get_sku()
                : '';
            $params['product_type'] = is_callable([$product, 'get_type'])
                ? $product->get_type()
                : '';
            $params['product_status'] = is_callable([$product, 'get_status'])
                ? $product->get_status()
                : '';
            $params['stock_quantity'] = is_callable([$product, 'get_stock_quantity'])
                ? $product->get_stock_quantity()
                : '';
            $params['stock_status'] = is_callable([$product, 'get_stock_status'])
                ? $product->get_stock_status()
                : '';
        }

        $this->dispatch($event, array_merge($params, $extra));
    }

    /**
     * Dispatch one WooCommerce coupon event.
     *
     * @param string               $event Event name.
     * @param int                  $couponId Coupon ID.
     * @param mixed                $coupon Coupon object.
     * @param array<string, mixed> $extra Additional event data.
     */
    private function dispatch_woocommerce_coupon($event, $couponId, $coupon = null, $extra = [])
    {
        if (! $coupon && $couponId && class_exists('WC_Coupon')) {
            try {
                $coupon = new \WC_Coupon($couponId);
            } catch (\Exception $exception) {
                $coupon = null;
            }
        }

        $code = is_object($coupon) && is_callable([$coupon, 'get_code'])
            ? $coupon->get_code()
            : '';
        $params = [
            'object_id' => absint($couponId),
            'object_type' => 'coupon',
            'object_label' => $code
                ? sprintf(
                    /* translators: %s: Coupon code. */
                    __('Coupon: %s', 'publishpress'),
                    $code
                )
                : sprintf(
                    /* translators: %d: Coupon ID. */
                    __('Coupon #%d', 'publishpress'),
                    $couponId
                ),
            'coupon_id' => absint($couponId),
            'coupon_code' => $code,
        ];
        if (Event_Registry::requires_content($event)) {
            $params['post_id'] = absint($couponId);
        }

        if (is_object($coupon)) {
            $params['coupon_amount'] = is_callable([$coupon, 'get_amount'])
                ? $coupon->get_amount()
                : '';
            $params['coupon_discount_type'] = is_callable([$coupon, 'get_discount_type'])
                ? $coupon->get_discount_type()
                : '';
        }

        $this->dispatch($event, array_merge($params, $extra));
    }

    /**
     * Dispatch a WooCommerce product review event.
     *
     * @param string               $event Event name.
     * @param \WP_Comment          $comment Review comment.
     * @param array<string, mixed> $extra Additional event data.
     */
    private function dispatch_woocommerce_review($event, $comment, $extra = [])
    {
        $params = [
            'post_id' => (int) $comment->comment_post_ID,
            'object_id' => (int) $comment->comment_ID,
            'object_type' => 'review',
            'object_label' => sprintf(
                /* translators: %s: Review author name. */
                __('Review by %s', 'publishpress'),
                $comment->comment_author
            ),
            'comment_id' => (int) $comment->comment_ID,
            'review_id' => (int) $comment->comment_ID,
            'review_rating' => (int) get_comment_meta(
                $comment->comment_ID,
                'rating',
                true
            ),
            'review_status' => wp_get_comment_status($comment),
        ];

        $this->dispatch($event, array_merge($params, $extra));
    }

    /**
     * Dispatch a password-change event without storing the password or hash.
     *
     * @param int    $userId User ID.
     * @param string $source Password change source.
     */
    private function dispatch_user_password_changed($userId, $source)
    {
        $params = $this->user_params($userId);
        $params['password_event'] = sanitize_key($source);
        $params['event_datetime'] = current_time('mysql');
        $params['event_instance_id'] = 'password-' . sanitize_key($source);

        $this->dispatch('user_password_changed', $params);
    }

    /**
     * Return a validated client IP address for a failed-login event.
     *
     * @return string
     */
    private function get_request_ip_address()
    {
        if (empty($_SERVER['REMOTE_ADDR'])) {
            return '';
        }

        $ipAddress = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));

        return filter_var($ipAddress, FILTER_VALIDATE_IP) ? $ipAddress : '';
    }

    /**
     * Snapshot a media object so its values remain available after deletion.
     *
     * @param \WP_Post $attachment Attachment post.
     *
     * @return array<string, mixed>
     */
    private function media_params($attachment)
    {
        $attachmentId = (int) $attachment->ID;
        $metadata = wp_get_attachment_metadata($attachmentId);
        $filePath = get_attached_file($attachmentId);

        return [
            'object_id' => $attachmentId,
            'object_type' => 'media',
            'object_label' => $this->post_label($attachment),
            'media_id' => $attachmentId,
            'media_title' => $attachment->post_title,
            'media_filename' => $filePath ? wp_basename($filePath) : '',
            'media_url' => wp_get_attachment_url($attachmentId),
            'media_mime_type' => $attachment->post_mime_type,
            'media_file_size' => $filePath && file_exists($filePath)
                ? size_format(filesize($filePath))
                : '',
            'media_width' => is_array($metadata) && isset($metadata['width'])
                ? absint($metadata['width'])
                : '',
            'media_height' => is_array($metadata) && isset($metadata['height'])
                ? absint($metadata['height'])
                : '',
            'media_caption' => $attachment->post_excerpt,
            'media_description' => $attachment->post_content,
            'media_alt_text' => get_post_meta(
                $attachmentId,
                '_wp_attachment_image_alt',
                true
            ),
            'media_edit_link' => get_edit_post_link($attachmentId, ''),
            'event_datetime' => current_time('mysql'),
        ];
    }

    /**
     * Return the event name for a term family and action.
     *
     * @param string $taxonomy Taxonomy slug.
     * @param string $action Created, updated, or deleted.
     *
     * @return string
     */
    private function term_event_name($taxonomy, $action)
    {
        $family = 'term';
        if ('category' === $taxonomy) {
            $family = 'category';
        } elseif ('post_tag' === $taxonomy) {
            $family = 'tag';
        }

        return $family . '_' . sanitize_key($action);
    }

    /**
     * Snapshot a taxonomy term so its values remain available after deletion.
     *
     * @param \WP_Term $term Term object.
     * @param int      $termTaxonomyId Term taxonomy ID.
     *
     * @return array<string, mixed>
     */
    private function term_params($term, $termTaxonomyId)
    {
        $taxonomyObject = get_taxonomy($term->taxonomy);
        $termLink = get_term_link($term);

        return [
            'object_id' => (int) $term->term_id,
            'object_type' => 'term',
            'object_label' => $term->name,
            'term_id' => (int) $term->term_id,
            'term_taxonomy_id' => (int) $termTaxonomyId,
            'term_name' => $term->name,
            'term_slug' => $term->slug,
            'taxonomy' => sanitize_key($term->taxonomy),
            'taxonomy_label' => $taxonomyObject
                ? $taxonomyObject->labels->singular_name
                : $term->taxonomy,
            'term_description' => $term->description,
            'term_parent_id' => (int) $term->parent,
            'term_permalink' => is_wp_error($termLink) ? '' : $termLink,
            'term_edit_link' => get_edit_term_link(
                $term->term_id,
                $term->taxonomy
            ),
            'term_meta_snapshot' => get_term_meta($term->term_id),
            'event_datetime' => current_time('mysql'),
        ];
    }

    /**
     * Dispatch an updated plugin event.
     *
     * @param string       $pluginFile Plugin file relative to the plugins directory.
     * @param \WP_Upgrader $upgrader Upgrader instance.
     */
    private function dispatch_plugin_updated($pluginFile, $upgrader)
    {
        $pluginFile = plugin_basename((string) $pluginFile);
        $absoluteFile = WP_PLUGIN_DIR . '/' . $pluginFile;
        if (! is_file($absoluteFile)) {
            return;
        }

        if (! function_exists('get_plugin_data')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $data = get_plugin_data($absoluteFile, false, false);
        $name = ! empty($data['Name']) ? $data['Name'] : $pluginFile;
        $newVersion = ! empty($data['Version']) ? $data['Version'] : '';
        $oldVersion = '';
        if (
            is_object($upgrader)
            && isset($upgrader->skin)
            && is_object($upgrader->skin)
            && isset($upgrader->skin->plugin_info)
            && is_array($upgrader->skin->plugin_info)
            && ! empty($upgrader->skin->plugin_info['Version'])
        ) {
            $oldVersion = $upgrader->skin->plugin_info['Version'];
        }

        $directory = dirname($pluginFile);
        $slug = '.' === $directory
            ? basename($pluginFile, '.php')
            : strtok($directory, '/');

        $this->dispatch(
            'plugin_updated',
            $this->system_update_params(
                'plugin',
                $name,
                $slug,
                $pluginFile,
                $oldVersion,
                $newVersion
            )
        );
    }

    /**
     * Dispatch an updated theme event.
     *
     * @param string       $themeSlug Theme stylesheet slug.
     * @param \WP_Upgrader $upgrader Upgrader instance.
     */
    private function dispatch_theme_updated($themeSlug, $upgrader)
    {
        $themeSlug = sanitize_key((string) $themeSlug);
        if ('' === $themeSlug) {
            return;
        }

        $theme = wp_get_theme($themeSlug);
        if (! $theme->exists()) {
            return;
        }

        $oldVersion = '';
        if (
            is_object($upgrader)
            && isset($upgrader->skin)
            && is_object($upgrader->skin)
            && isset($upgrader->skin->theme_info)
            && $upgrader->skin->theme_info instanceof \WP_Theme
        ) {
            $oldVersion = $upgrader->skin->theme_info->get('Version');
        }

        $this->dispatch(
            'theme_updated',
            $this->system_update_params(
                'theme',
                $theme->get('Name') ?: $themeSlug,
                $themeSlug,
                '',
                $oldVersion,
                $theme->get('Version')
            )
        );
    }

    /**
     * Build normalized plugin, theme, or core update parameters.
     *
     * @param string $componentType Plugin, theme, or core.
     * @param string $name Component name.
     * @param string $slug Component slug.
     * @param string $file Optional plugin file.
     * @param string $oldVersion Previous version when available.
     * @param string $newVersion Installed version.
     *
     * @return array<string, mixed>
     */
    private function system_update_params(
        $componentType,
        $name,
        $slug,
        $file,
        $oldVersion,
        $newVersion
    ) {
        $componentType = sanitize_key($componentType);
        $slug = sanitize_key($slug);
        $newVersion = sanitize_text_field((string) $newVersion);

        return [
            'object_id' => 0,
            'object_type' => 'system_update',
            'object_label' => sanitize_text_field((string) $name),
            'update_component_type' => $componentType,
            'update_name' => sanitize_text_field((string) $name),
            'update_slug' => $slug,
            'update_file' => sanitize_text_field((string) $file),
            'update_old_version' => sanitize_text_field((string) $oldVersion),
            'update_new_version' => $newVersion,
            'update_action' => 'updated',
            'event_datetime' => current_time('mysql'),
            'event_instance_id' => md5(
                $componentType . ':' . $slug . ':' . $newVersion
            ),
        ];
    }

    /**
     * Build parameters for a Multisite site.
     *
     * @param mixed  $site Site object.
     * @param string $title Optional site title.
     *
     * @return array<string, mixed>
     */
    private function site_params($site, $title = '')
    {
        if (! $site instanceof \WP_Site) {
            return [];
        }

        $siteId = (int) $site->blog_id;
        if ('' === $title && function_exists('get_blog_option')) {
            $title = (string) get_blog_option($siteId, 'blogname', '');
        }
        $url = function_exists('get_site_url')
            ? get_site_url($siteId)
            : 'http://' . $site->domain . $site->path;

        return [
            'object_id' => $siteId,
            'object_type' => 'site',
            'object_label' => $title ?: $site->domain . $site->path,
            'site_id' => $siteId,
            'site_name' => $title,
            'site_url' => $url,
            'site_domain' => $site->domain,
            'site_path' => $site->path,
            'network_id' => (int) $site->site_id,
        ];
    }

    /**
     * Build parameters for a WordPress user affected by an event.
     *
     * @param int $userId User ID.
     *
     * @return array<string, mixed>
     */
    private function user_params($userId)
    {
        $user = get_userdata($userId);

        return [
            'object_id' => absint($userId),
            'object_type' => 'user',
            'object_label' => $user instanceof \WP_User
                ? $user->display_name
                : sprintf(
                    /* translators: %d: User ID. */
                    __('User #%d', 'publishpress'),
                    $userId
                ),
            'affected_user_id' => absint($userId),
            'affected_user_login' => $user instanceof \WP_User ? $user->user_login : '',
            'affected_user_email' => $user instanceof \WP_User ? $user->user_email : '',
            'affected_user_display_name' => $user instanceof \WP_User
                ? $user->display_name
                : '',
            'affected_user_roles' => $user instanceof \WP_User
                ? array_values(array_map('sanitize_key', (array) $user->roles))
                : [],
        ];
    }

    /**
     * Build parameters for a WooCommerce customer.
     *
     * @param int   $customerId Customer ID.
     * @param mixed $customer Customer object.
     *
     * @return array<string, mixed>
     */
    private function woocommerce_customer_params($customerId, $customer = null)
    {
        if (! $customer && class_exists('WC_Customer')) {
            try {
                $customer = new \WC_Customer($customerId);
            } catch (\Exception $exception) {
                $customer = null;
            }
        }

        $params = $this->user_params($customerId);
        $params['object_type'] = 'customer';
        $params['customer_id'] = absint($customerId);

        if (is_object($customer)) {
            $params['customer_first_name'] = is_callable([$customer, 'get_first_name'])
                ? $customer->get_first_name()
                : '';
            $params['customer_last_name'] = is_callable([$customer, 'get_last_name'])
                ? $customer->get_last_name()
                : '';
            $params['customer_email'] = is_callable([$customer, 'get_email'])
                ? $customer->get_email()
                : '';
        }

        return $params;
    }

    /**
     * Return a useful label for a post-backed object.
     *
     * @param \WP_Post $post Post object.
     *
     * @return string
     */
    private function post_label($post)
    {
        return $post->post_title
            ? $post->post_title
            : sprintf(
                /* translators: %d: Attachment ID. */
                __('Media #%d', 'publishpress'),
                $post->ID
            );
    }

    /**
     * Whether a comment belongs to a WooCommerce product.
     *
     * @param mixed $comment Comment object.
     *
     * @return bool
     */
    private function is_product_review($comment)
    {
        return $comment instanceof \WP_Comment
            && 'product' === get_post_type($comment->comment_post_ID)
            && in_array((string) $comment->comment_type, ['', 'comment', 'review'], true);
    }

    /**
     * Whether a comment status represents approval.
     *
     * @param mixed $status Comment status.
     *
     * @return bool
     */
    private function is_approved_comment($status)
    {
        return in_array((string) $status, ['1', 'approved'], true);
    }

    /**
     * Whether a comment status represents moderation.
     *
     * @param mixed $status Comment status.
     *
     * @return bool
     */
    private function is_pending_comment($status)
    {
        return in_array((string) $status, ['0', 'hold', 'unapproved'], true);
    }
}
