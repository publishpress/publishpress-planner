<?php
/**
 * Searchable shortcode browser for the notification editor.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Shortcode_Catalog;

class Shortcode_Browser
{
    /**
     * Register admin hooks.
     */
    public function init()
    {
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('admin_footer', [$this, 'render_modal']);
    }

    /**
     * Load assets only on the notification editor.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_assets($hookSuffix)
    {
        if (! $this->is_notification_editor($hookSuffix)) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-shortcode-browser',
            PUBLISHPRESS_URL . 'assets/css/admin-shortcode-browser.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-notifications-shortcode-browser',
            PUBLISHPRESS_URL . 'assets/js/admin-shortcode-browser.js',
            ['wp-a11y'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_localize_script(
            'publishpress-notifications-shortcode-browser',
            'publishpressNotificationsShortcodeBrowser',
            [
                'messages' => [
                    'copied' => __('Shortcode copied.', 'publishpress'),
                    'copyError' => __(
                        'The shortcode could not be copied. Select the code and copy it manually.',
                        'publishpress'
                    ),
                    'inserted' => __('Shortcode inserted.', 'publishpress'),
                    'noResults' => __('No shortcodes found.', 'publishpress'),
                    'oneResult' => __('1 shortcode found.', 'publishpress'),
                    /* translators: %d: number of matching shortcodes. */
                    'manyResults' => __('%d shortcodes found.', 'publishpress'),
                    /* translators: %s: selected editor field. */
                    'insertInto' => __('Insert into %s', 'publishpress'),
                ],
            ]
        );
    }

    /**
     * Render the modal once in the admin footer.
     */
    public function render_modal()
    {
        if (! $this->is_notification_editor()) {
            return;
        }

        $context = [
            'groups' => Shortcode_Catalog::get_groups(),
            'labels' => [
                'title' => __('Shortcodes', 'publishpress'),
                'intro' => __(
                    'Search for a shortcode, then insert it into the selected field or copy it for use elsewhere.',
                    'publishpress'
                ),
                'search' => __('Search shortcodes', 'publishpress'),
                'search_placeholder' => __('Search by name or shortcode…', 'publishpress'),
                'categories' => __('Shortcode categories', 'publishpress'),
                'all' => __('All', 'publishpress'),
                'close' => __('Close shortcode browser', 'publishpress'),
                'insert' => __('Insert', 'publishpress'),
                'copy' => __('Copy', 'publishpress'),
                'field' => __('Field', 'publishpress'),
            ],
        ];

        include PUBLISHPRESS_VIEWS_PATH . '/workflow_shortcode_browser.html.php';
    }

    /**
     * Check whether the current screen is the notification editor.
     *
     * @param string $hookSuffix Current admin hook.
     *
     * @return bool
     */
    private function is_notification_editor($hookSuffix = '')
    {
        if ('' !== $hookSuffix && ! in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return false;
        }

        $screen = get_current_screen();

        return $screen
            && in_array($screen->base, ['post', 'post-new'], true)
            && PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $screen->post_type;
    }
}
