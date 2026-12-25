<?php
/**
 * Loads the notification features that are not tied to one Planner module.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications;

defined('ABSPATH') || exit;

class Features
{
    /**
     * Start every feature, unless Notifications is turned off in Planner's settings.
     *
     * @return void
     */
    public function init()
    {
        if (! self::is_enabled()) {
            return;
        }

        (new Workflow\Advanced_Conditions())->init();
        (new Core_Email_Replacement())->init();
        (new Subscriptions\Manager())->init();

        if (is_admin()) {
            (new Admin\Navigation())->init();
            (new Admin\Preview_Test_Delivery())->init();
            (new Admin\Shortcode_Browser())->init();
            (new Admin\Following())->init();
            (new Admin\Channels())->init();
            (new Admin\Workflow_Transfer())->init();
            (new Admin\Workflow_Templates())->init();
            (new Admin\Network_Workflow_Templates())->init();
            (new Admin\Workflow_Revisions())->init();
            (new Admin\Workflow_Setup_Wizard())->init();
            (new Admin\Workflow_Business_Hours())->init();
        }

        (new Scheduling\Delivery_Scheduler())->init();
        (new Event_Trigger_Manager())->init();
    }

    /**
     * Whether Notifications is on. This runs before Planner loads its modules.
     *
     * @return bool
     */
    public static function is_enabled()
    {
        foreach (['notifications', 'improved_notifications'] as $module) {
            $options = (object) get_option('publishpress_' . $module . '_options', []);

            if (isset($options->enabled) && 'on' !== $options->enabled) {
                return false;
            }
        }

        return true;
    }
}
