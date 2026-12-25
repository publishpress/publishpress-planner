<?php
/**
 * Current-user Following screen.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

use WP_Query;

class Following
{
    const PAGE_SLUG = 'publishpress-notifications-following';

    const UNFOLLOW_ACTION = 'publishpress_notifications_unfollow_post';

    const POSTS_PER_PAGE = 20;

    /**
     * Register the admin screen and protected action handler.
     */
    public function init()
    {
        add_action('admin_menu', [$this, 'register_menu'], 20);
        add_action('admin_post_' . static::UNFOLLOW_ACTION, [$this, 'handle_unfollow']);
    }

    /**
     * Add Following below Notifications, or below Profile for non-workflow editors.
     */
    public function register_menu()
    {
        if ($this->is_workflow_editor()) {
            Navigation::add_page(
                __('Following', 'publishpress'),
                __('Following', 'publishpress'),
                $this->get_capability(),
                static::PAGE_SLUG,
                [$this, 'render_page']
            );

            return;
        }

        add_submenu_page(
            'profile.php',
            __('Following', 'publishpress'),
            __('Following', 'publishpress'),
            $this->get_capability(),
            static::PAGE_SLUG,
            [$this, 'render_page'],
            20
        );
    }

    /**
     * Render the posts followed by the current user.
     */
    public function render_page()
    {
        $this->require_capability();

        $paged = isset($_GET['paged']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
            ? max(1, absint($_GET['paged'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination.
            : 1;
        $followingQuery = $this->get_following_query(get_current_user_id(), $paged);
        $pageUrl = $this->get_page_url();
        $notice = isset($_GET['ppnotif_following_notice']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect feedback.
            ? sanitize_key(wp_unslash($_GET['ppnotif_following_notice'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect feedback.
            : '';

        include PUBLISHPRESS_VIEWS_PATH . '/following.html.php';

        wp_reset_postdata();
    }

    /**
     * Query followed posts for one user.
     *
     * @param int $userId User ID.
     * @param int $paged  Result page.
     *
     * @return WP_Query
     */
    public function get_following_query($userId, $paged = 1)
    {
        global $publishpress;

        $user = get_userdata(absint($userId));
        if (! $user || empty($publishpress->notifications)) {
            return new WP_Query(['post__in' => [0]]);
        }

        $module = $publishpress->notifications;
        $postTypes = $module->get_post_types_for_module($module->module);
        if (empty($postTypes)) {
            $postTypes = ['post'];
        }

        $postsPerPage = (int) apply_filters(
            'publishpress_notifications_following_posts_per_page',
            static::POSTS_PER_PAGE
        );
        $postsPerPage = max(1, min(100, $postsPerPage));

        $queryArgs = [
            'post_type' => array_values($postTypes),
            'post_status' => 'any',
            'posts_per_page' => $postsPerPage,
            'paged' => max(1, absint($paged)),
            'orderby' => 'modified',
            'order' => 'DESC',
            'ignore_sticky_posts' => true,
            'tax_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- This taxonomy is the canonical Following relationship.
                [
                    'taxonomy' => $module->notify_user_taxonomy,
                    'field' => 'slug',
                    'terms' => sanitize_title($user->user_login),
                ],
            ],
        ];

        /**
         * Filters the query used by the Following admin screen.
         *
         * @param array<string, mixed> $queryArgs Query arguments.
         * @param int                  $userId    User ID.
         */
        $queryArgs = apply_filters(
            'publishpress_notifications_following_query_args',
            $queryArgs,
            absint($userId)
        );

        return new WP_Query($queryArgs);
    }

    /**
     * Stop following a post for the current user.
     */
    public function handle_unfollow()
    {
        $this->require_capability();

        $postId = isset($_GET['post_id']) ? absint(wp_unslash($_GET['post_id'])) : 0;
        check_admin_referer(static::UNFOLLOW_ACTION . '_' . $postId);

        $post = get_post($postId);
        if (! $post) {
            wp_die(
                esc_html__('The requested post does not exist.', 'publishpress'),
                '',
                ['response' => 404]
            );
        }

        global $publishpress;

        $result = $publishpress->notifications->unfollow_post(
            $post,
            get_current_user_id()
        );
        if (is_wp_error($result)) {
            wp_die(
                esc_html($result->get_error_message()),
                '',
                ['response' => 400]
            );
        }

        wp_safe_redirect(
            $this->get_page_url(['ppnotif_following_notice' => 'unfollowed'])
        );
        exit;
    }

    /**
     * Build the URL for the Following screen.
     *
     * @param array<string, mixed> $args Additional query arguments.
     *
     * @return string
     */
    public function get_page_url($args = [])
    {
        if ($this->is_workflow_editor()) {
            return Navigation::url(static::PAGE_SLUG, $args);
        }

        return add_query_arg(
            array_merge(['page' => static::PAGE_SLUG], $args),
            admin_url('profile.php')
        );
    }

    /**
     * Workflow editors reach Following from the Notifications tabs, everyone else from Profile.
     *
     * @return bool
     */
    private function is_workflow_editor()
    {
        return current_user_can('edit_pp_notif_workflows');
    }

    /**
     * Return the capability used for per-post Following controls.
     *
     * @return string
     */
    private function get_capability()
    {
        global $publishpress;

        if (
            ! empty($publishpress->notifications)
            && ! empty($publishpress->notifications->edit_post_subscriptions_cap)
        ) {
            return $publishpress->notifications->edit_post_subscriptions_cap;
        }

        return 'edit_post_subscriptions';
    }

    /**
     * Require access to Following controls.
     */
    private function require_capability()
    {
        if (! current_user_can($this->get_capability())) {
            wp_die(
                esc_html__('You do not have permission to manage followed posts.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }
    }
}
