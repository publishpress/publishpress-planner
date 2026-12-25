<?php
/**
 * Capabilities for Notifications Log access and actions.
 *
 * @package PublishPress\NotificationsLog
 */

namespace PublishPress\NotificationsLog;

defined('ABSPATH') || exit;

class LogCapabilities
{
    const VIEW_LOGS = 'read_notifications_log';

    const MANAGE_LOGS = 'manage_notifications_log';

    /**
     * Capability used to view log pages and read-only log data.
     *
     * @return string
     */
    public static function view_capability()
    {
        // Preserve the historical capability filter while offering a log-specific hook.
        $capability = apply_filters('pp_view_notifications_cap', self::VIEW_LOGS); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Backward-compatible filter retained.

        return apply_filters('pp_view_notifications_log_cap', $capability); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public capability filter.
    }

    /**
     * Capability used to delete or retry log entries.
     *
     * @return string
     */
    public static function manage_capability()
    {
        return apply_filters('pp_manage_notifications_log_cap', self::MANAGE_LOGS); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Public capability filter.
    }

    /**
     * Whether the current user can view the log.
     *
     * @return bool
     */
    public static function current_user_can_view()
    {
        return current_user_can(self::view_capability());
    }

    /**
     * Whether the current user can change log or delivery state.
     *
     * @return bool
     */
    public static function current_user_can_manage()
    {
        return current_user_can(self::manage_capability());
    }

    /**
     * Preserve existing log readers as read-only users and give administrators management access.
     */
    public static function grant_default_capabilities()
    {
        $roles = function_exists('wp_roles') ? wp_roles()->roles : [];
        if (is_array($roles)) {
            foreach ($roles as $roleName => $roleData) {
                if (
                    isset($roleData['capabilities']['read_pp_notif_workflow'])
                    && $roleData['capabilities']['read_pp_notif_workflow']
                ) {
                    $role = get_role($roleName);
                    if ($role && method_exists($role, 'add_cap')) {
                        $role->add_cap(self::VIEW_LOGS);
                    }
                }
            }
        }

        $administrator = get_role('administrator');
        if ($administrator && method_exists($administrator, 'add_cap')) {
            $administrator->add_cap(self::VIEW_LOGS);
            $administrator->add_cap(self::MANAGE_LOGS);
        }
    }
}
