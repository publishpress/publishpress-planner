<?php
/**
 * First-run workflow setup wizard.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

\defined('ABSPATH') || exit;

class Workflow_Setup_Wizard
{
    const PAGE_SLUG = 'publishpress-notifications-setup-wizard';

    /**
     * Register the first-run setup screen.
     *
     * @return void
     */
    public function init()
    {
        add_action('admin_menu', [$this, 'register_menu'], 31);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Add the wizard as a separate Notifications screen.
     *
     * @return void
     */
    public function register_menu()
    {
        Navigation::add_page(
            __('Setup Wizard', 'publishpress'),
            __('Setup Wizard', 'publishpress'),
            'edit_pp_notif_workflows',
            static::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Load assets only on the wizard screen.
     *
     * @param string $hookSuffix Current admin screen hook.
     * @return void
     */
    public function enqueue_assets($hookSuffix)
    {
        if (false === strpos((string) $hookSuffix, static::PAGE_SLUG)) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-workflow-setup-wizard',
            PUBLISHPRESS_URL . 'assets/css/admin-workflow-setup-wizard.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_style(
            'publishpress-select2',
            PUBLISHPRESS_URL . 'common/libs/select2/css/select2-full.min.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_style(
            'publishpress-notifications-role-multiselect',
            PUBLISHPRESS_URL . 'assets/css/admin-role-multiselect.css',
            ['publishpress-select2'],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-select2',
            PUBLISHPRESS_URL . 'common/libs/select2/js/select2-full.min.js',
            ['jquery'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_enqueue_script(
            'publishpress-notifications-workflow-setup-wizard',
            PUBLISHPRESS_URL . 'assets/js/admin-workflow-setup-wizard.js',
            ['jquery', 'publishpress-select2'],
            PUBLISHPRESS_VERSION,
            true
        );
        wp_localize_script(
            'publishpress-notifications-workflow-setup-wizard',
            'workflowSetupWizardData',
            [
                'rolesPlaceholder' => __('Search and select roles', 'publishpress'),
                'recipientRequired' => __('Choose at least one recipient to continue.', 'publishpress'),
                'roleRequired' => __('Choose at least one role, or remove the role recipient.', 'publishpress'),
            ]
        );
    }

    /**
     * Render the welcome, recipe selection, or configuration step.
     *
     * @return void
     */
    public function render_page()
    {
        if (! current_user_can('edit_pp_notif_workflows')) {
            wp_die(esc_html__('You do not have permission to set up notification workflows.', 'publishpress'));
        }

        // These values select read-only wizard screens and recipes.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $stage = isset($_GET['stage']) && is_scalar($_GET['stage'])
            ? sanitize_key(wp_unslash($_GET['stage']))
            : 'start';
        $templateId = isset($_GET['template']) && is_scalar($_GET['template'])
            ? sanitize_key(wp_unslash($_GET['template']))
            : '';
        $notice = isset($_GET['wizard_notice']) && is_scalar($_GET['wizard_notice'])
            ? sanitize_key(wp_unslash($_GET['wizard_notice']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $templates = Workflow_Templates::get_templates();
        $template = isset($templates[$templateId]) ? $templates[$templateId] : null;
        if ('configure' === $stage && ! $template) {
            $stage = 'recipes';
            $notice = 'invalid_template';
        }
        if (! in_array($stage, ['start', 'recipes', 'configure'], true)) {
            $stage = 'start';
        }

        $pageUrl = admin_url('admin.php?page=' . static::PAGE_SLUG);
        $workflowsUrl = admin_url('edit.php?post_type=' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW);
        $newWorkflowUrl = admin_url('post-new.php?post_type=' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW);
        $roles = Workflow_Templates::get_roles();
        $postTypes = Workflow_Templates::get_post_types();
        $channels = Workflow_Templates::get_channels();
        $statusOptions = [
            'new' => __('New', 'publishpress'),
            'auto-draft' => __('Auto-draft', 'publishpress'),
        ];
        foreach (get_post_stati([], 'objects') as $statusSlug => $statusObject) {
            $statusOptions[$statusSlug] = $statusObject->label;
        }
        $statusOptions['trash'] = __('Trashed', 'publishpress');

        include PUBLISHPRESS_VIEWS_PATH . '/workflow_setup_wizard.html.php';
    }
}
