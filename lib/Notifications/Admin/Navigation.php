<?php
/**
 * Navigation between the Notifications screens in Planner.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

/**
 * Planner has one "Notifications" menu item. The other notification screens are hidden
 * pages, like the Notifications Log has always been, and are reached from a row of tabs.
 */
class Navigation
{
    const WORKFLOWS_MENU_SLUG = 'edit.php?post_type=psppnotif_workflow';

    const LOG_PAGE_SLUG = 'pp-notif-log';

    const HEALTH_PAGE_SLUG = 'pp-notif-health';

    /**
     * Pages registered through add_page().
     *
     * @var array<string, array{title: string, label: string, capability: string}>
     */
    private static $pages = [];

    /**
     * Register the tab row and the menu highlighting.
     *
     * @return void
     */
    public function init()
    {
        add_action('all_admin_notices', [$this, 'render_tabs'], 1);
        add_filter('parent_file', [$this, 'filter_parent_file']);
        add_filter('submenu_file', [$this, 'filter_submenu_file']);
    }

    /**
     * Slugs of the notification screens that live on admin.php.
     *
     * @return string[]
     */
    public static function page_slugs()
    {
        return [
            Following::PAGE_SLUG,
            self::LOG_PAGE_SLUG,
            self::HEALTH_PAGE_SLUG,
            Channels::PAGE_SLUG,
            Workflow_Templates::PAGE_SLUG,
            Workflow_Transfer::PAGE_SLUG,
            Workflow_Setup_Wizard::PAGE_SLUG,
        ];
    }

    /**
     * Register a notification screen without adding an item to Planner's menu.
     *
     * @param string   $title      Page title.
     * @param string   $label      Tab label.
     * @param string   $capability Required capability.
     * @param string   $slug       Page slug.
     * @param callable $callback   Render callback.
     *
     * @return string|false Page hook suffix.
     */
    public static function add_page($title, $label, $capability, $slug, $callback)
    {
        $hook = add_submenu_page('', $title, $label, $capability, $slug, $callback);

        if ($hook) {
            self::$pages[$slug] = [
                'title' => $title,
                'label' => $label,
                'capability' => $capability,
            ];

            // WordPress finds no title for a page without a parent menu.
            add_action('load-' . $hook, static function () use ($title) {
                $GLOBALS['title'] = $title; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Core reads the screen title from this global.
            });
        }

        return $hook;
    }

    /**
     * URL of a notification screen, unescaped.
     *
     * @param string               $slug Page slug.
     * @param array<string, mixed> $args Extra query arguments.
     *
     * @return string
     */
    public static function url($slug, $args = [])
    {
        return add_query_arg(array_merge(['page' => $slug], $args), admin_url('admin.php'));
    }

    /**
     * URL of the Notifications Log, unescaped.
     *
     * @param array<string, mixed> $args Extra query arguments.
     *
     * @return string
     */
    public static function log_url($args = [])
    {
        return self::url(self::LOG_PAGE_SLUG, $args);
    }

    /**
     * Slug of the notification screen being displayed, or an empty string.
     *
     * @return string
     */
    private function current_page()
    {
        global $pagenow;

        $page = isset($_GET['page']) && is_scalar($_GET['page']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
            ? sanitize_key(wp_unslash($_GET['page'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
            : '';

        return 'admin.php' === $pagenow && isset(self::$pages[$page]) ? $page : '';
    }

    /**
     * Print the tabs above the workflow list and the other notification screens.
     *
     * @return void
     */
    public function render_tabs()
    {
        $screen = get_current_screen();
        $isWorkflowList = $screen && 'edit-' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW === $screen->id;
        $currentPage = $this->current_page();

        if (! $isWorkflowList && '' === $currentPage) {
            return;
        }

        $tabs = [];
        if (current_user_can('edit_pp_notif_workflows')) {
            $tabs[] = [
                'label' => __('Notifications', 'publishpress'),
                'url' => admin_url(self::WORKFLOWS_MENU_SLUG),
                'active' => $isWorkflowList,
            ];
        }

        foreach (self::page_slugs() as $slug) {
            if (! isset(self::$pages[$slug]) || ! current_user_can(self::$pages[$slug]['capability'])) {
                continue;
            }

            $tabs[] = [
                'label' => self::$pages[$slug]['label'],
                'url' => self::url($slug),
                'active' => $slug === $currentPage,
            ];
        }

        // Settings are saved by users who can manage options.
        if (current_user_can('manage_options')) {
            $tabs[] = [
                'label' => __('Settings', 'publishpress'),
                'url' => Settings_Tabs::url(),
                'active' => false,
            ];
        }

        if (count($tabs) < 2) {
            return;
        }
        ?>
        <div class="wrap">
            <nav
                class="nav-tab-wrapper wp-clearfix"
                aria-label="<?php esc_attr_e('Notification screens', 'publishpress'); ?>"
            >
                <?php foreach ($tabs as $tab) : ?>
                    <a
                        href="<?php echo esc_url($tab['url']); ?>"
                        class="<?php echo esc_attr('nav-tab' . ($tab['active'] ? ' nav-tab-active' : '')); ?>"
                        <?php echo $tab['active'] ? 'aria-current="page"' : ''; ?>
                    ><?php echo esc_html($tab['label']); ?></a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php
    }

    /**
     * Open Planner's menu on the hidden screens.
     *
     * @param string $parentFile Parent menu slug.
     *
     * @return string
     */
    public function filter_parent_file($parentFile)
    {
        return '' !== $this->current_page() ? PublishPress()->get_menu_slug() : $parentFile;
    }

    /**
     * Highlight Notifications in Planner's menu on the hidden screens.
     *
     * @param string|null $submenuFile Submenu slug.
     *
     * @return string|null
     */
    public function filter_submenu_file($submenuFile)
    {
        if ('' === $this->current_page()) {
            return $submenuFile;
        }

        // Core looks up the parent of $plugin_page right after this filter and would replace
        // the parent set above with the empty parent of a hidden page.
        $pluginPage = $GLOBALS['plugin_page'] ?? null;
        $GLOBALS['plugin_page'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restored as soon as the menu is printed.
        add_action('in_admin_header', static function () use ($pluginPage) {
            $GLOBALS['plugin_page'] = $pluginPage; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the value saved above.
        }, 0);

        return self::WORKFLOWS_MENU_SLUG;
    }
}
