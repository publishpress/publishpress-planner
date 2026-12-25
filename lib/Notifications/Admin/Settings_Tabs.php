<?php
/**
 * The tabs of the Notifications Settings screen, including those add-ons register.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

/**
 * Add-ons add tabs here instead of their own pages, as Planner Pro's modules did on
 * Planner's Settings screen. They cannot replace or remove this plugin's tabs.
 */
class Settings_Tabs
{
    const NOTIFICATIONS = 'notifications';

    const SUBSCRIPTIONS = 'subscriptions';

    const SETTINGS_MODULE = 'pp-notifications-settings';

    /**
     * The tabs this plugin draws itself.
     *
     * @return array<string, string> Labels keyed by tab identifier.
     */
    public static function own()
    {
        return [
            self::NOTIFICATIONS => __('Notifications', 'publishpress'),
            self::SUBSCRIPTIONS => __('User subscriptions', 'publishpress'),
        ];
    }

    /**
     * All tabs: this plugin's own, then the ones add-ons register.
     *
     * @return array<string, string> Labels keyed by tab identifier.
     */
    public static function all()
    {
        $tabs = self::own();

        /**
         * Adds tabs to the Notifications Settings screen. Draw each one on
         * publishpress_notifications_render_settings_tab.
         *
         * @param array<string, string> $addOnTabs Labels keyed by tab identifier.
         */
        $addOnTabs = apply_filters('publishpress_notifications_settings_tabs', []);

        foreach ((array) $addOnTabs as $tab => $label) {
            $tab = sanitize_key((string) $tab);

            if ('' === $tab || isset($tabs[$tab]) || ! is_string($label) || '' === $label) {
                continue;
            }

            $tabs[$tab] = $label;
        }

        return $tabs;
    }

    /**
     * Restrict a tab identifier to a known tab.
     *
     * @param string $tab Requested tab.
     *
     * @return string
     */
    public static function sanitize($tab)
    {
        return array_key_exists($tab, self::all()) ? $tab : self::NOTIFICATIONS;
    }

    /**
     * A tab's URL, unescaped: escape it on output.
     *
     * Not menu_page_url(), which returns the URL escaped for HTML ("&#038;"), so
     * add_query_arg() reads everything after the "#" as a fragment and drops the page.
     *
     * @param string               $tab  Tab identifier.
     * @param array<string, mixed> $args Extra query arguments.
     *
     * @return string
     */
    public static function url($tab = self::NOTIFICATIONS, $args = [])
    {
        return add_query_arg(
            array_merge(
                [
                    'page' => 'pp-modules-settings',
                    'settings_module' => self::SETTINGS_MODULE,
                    'tab' => $tab,
                ],
                $args
            ),
            admin_url('admin.php')
        );
    }

    /**
     * The tab named in the request.
     *
     * @return string
     */
    public static function current()
    {
        $tab = isset($_GET['tab']) && is_scalar($_GET['tab']) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
            ? sanitize_key(wp_unslash($_GET['tab'])) // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab navigation.
            : self::NOTIFICATIONS;

        return self::sanitize($tab);
    }

    /**
     * Let the active tab load its assets on Planner's Notifications settings.
     *
     * @return void
     */
    public static function enqueue_assets()
    {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only screen detection.
        $page = isset($_GET['page']) && is_scalar($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        // Without a module in the URL, Planner opens the first one, which can be Notifications.
        $module = isset($_GET['settings_module']) && is_scalar($_GET['settings_module'])
            ? sanitize_key(wp_unslash($_GET['settings_module']))
            : self::SETTINGS_MODULE;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('pp-modules-settings' !== $page || self::SETTINGS_MODULE !== $module) {
            return;
        }

        /**
         * Fires on the Notifications settings, so an add-on can enqueue the assets of its tab.
         *
         * @param string $activeTab Active tab.
         */
        do_action('publishpress_notifications_settings_enqueue_assets', self::current());
    }

    /**
     * Print the tabs inside Planner's Notifications settings.
     *
     * @param string $activeTab Active tab.
     *
     * @return void
     */
    public static function render($activeTab)
    {
        $links = [];
        foreach (self::all() as $tab => $label) {
            $links[] = sprintf(
                '<li><a href="%1$s"%2$s>%3$s</a></li>',
                esc_url(self::url($tab)),
                $activeTab === $tab ? ' class="current" aria-current="page"' : '',
                esc_html($label)
            );
        }

        echo '<ul class="subsubsub">' . wp_kses_post(implode(' | ', $links)) . '</ul><div class="clear"></div>';
    }

    /**
     * Whether this plugin draws the tab itself.
     *
     * @param string $tab Tab identifier.
     *
     * @return bool
     */
    public static function isOwn($tab)
    {
        return array_key_exists($tab, self::own());
    }
}
