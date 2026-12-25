<?php
/**
 * Distribute site-safe workflow templates from Network Admin.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Admin;

defined('ABSPATH') || exit;

class Network_Workflow_Templates
{
    const PAGE_SLUG = 'publishpress-notifications-network-workflows';

    const ACTION = 'publishpress_notifications_distribute_network_workflow';

    const OPTION_KEY = 'publishpress_notifications_network_workflow_templates';

    const META_TEMPLATE_ID = '_psppno_network_template_id';

    const META_TEMPLATE_VERSION = '_psppno_network_template_version';

    const META_BASELINE = '_psppno_network_template_baseline';

    /**
     * Register the Network Admin screen and distribution handler.
     */
    public function init()
    {
        if (! is_multisite()) {
            return;
        }

        add_action('network_admin_menu', [$this, 'register_menu']);
        add_action('admin_post_' . static::ACTION, [$this, 'handle_distribution']);
        add_action('network_admin_notices', [$this, 'render_notice']);
    }

    /**
     * Add the workflow distribution screen to Network Admin settings.
     */
    public function register_menu()
    {
        add_submenu_page(
            'settings.php',
            __('Workflow Templates', 'publishpress'),
            __('Workflow Templates', 'publishpress'),
            'manage_network_options',
            static::PAGE_SLUG,
            [$this, 'render_page']
        );
    }

    /**
     * Render network template settings and site targets.
     */
    public function render_page()
    {
        $this->require_network_capability();
        $templates = static::get_distributable_templates();
        $distributions = static::get_distributions();

        // This value only selects which configuration is shown.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        $selectedTemplate = isset($_GET['template']) && is_scalar($_GET['template'])
            ? sanitize_key(wp_unslash($_GET['template']))
            : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('' === $selectedTemplate && ! empty($templates)) {
            $selectedTemplate = (string) key($templates);
        }
        if (! isset($templates[$selectedTemplate])) {
            $selectedTemplate = '';
        }

        $distribution = isset($distributions[$selectedTemplate])
            ? $distributions[$selectedTemplate]
            : [];
        $template = '' !== $selectedTemplate ? $templates[$selectedTemplate] : [];
        $sites = $this->get_site_choices();
        $selectedSiteIds = isset($distribution['blog_ids']) && is_array($distribution['blog_ids'])
            ? array_map('absint', $distribution['blog_ids'])
            : [];
        $allSites = ! empty($distribution['all_sites']);
        $networkSiteCount = count($this->get_network_site_ids());
        $policy = isset($distribution['local_edits'])
            && in_array($distribution['local_edits'], ['replace', 'skip'], true)
            ? $distribution['local_edits']
            : 'skip';

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Network Workflow Templates', 'publishpress') . '</h1>';
        echo '<p class="description">';
        esc_html_e('Choose a workflow template and the sites that should receive it. Each site sets its own recipients and delivery options.', 'publishpress');
        echo '</p><p class="description">';
        esc_html_e('New workflows are drafts. Updates to published workflows take effect immediately.', 'publishpress');
        echo '</p>';

        if (empty($templates)) {
            echo '<div class="notice notice-info"><p>';
            esc_html_e('There are no workflow templates available to send to sites on this network.', 'publishpress');
            echo '</p></div></div>';
            return;
        }

        echo '<h2>' . esc_html__('Available templates', 'publishpress') . '</h2>';
        echo '<table class="widefat striped"><thead><tr>';
        echo '<th>' . esc_html__('Template', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Sites receiving updates', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Version', 'publishpress') . '</th>';
        echo '<th>' . esc_html__('Action', 'publishpress') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($templates as $templateId => $availableTemplate) {
            $saved = isset($distributions[$templateId]) ? $distributions[$templateId] : [];
            $siteCount = ! empty($saved['all_sites'])
                ? $networkSiteCount
                : count(isset($saved['blog_ids']) && is_array($saved['blog_ids']) ? $saved['blog_ids'] : []);
            $configureUrl = add_query_arg(
                [
                    'page' => static::PAGE_SLUG,
                    'template' => sanitize_key($templateId),
                ],
                network_admin_url('settings.php')
            );
            echo '<tr><td><strong>' . esc_html($availableTemplate['title']) . '</strong><br>';
            echo esc_html($availableTemplate['description']) . '</td>';
            echo '<td>' . esc_html((string) $siteCount) . '</td>';
            echo '<td>' . (isset($saved['version']) ? esc_html((string) absint($saved['version'])) : '&mdash;') . '</td>';
            echo '<td><a class="button" href="' . esc_url($configureUrl) . '">';
            esc_html_e('Configure', 'publishpress');
            echo '</a></td></tr>';
        }
        echo '</tbody></table>';

        if ('' !== $selectedTemplate) {
            $this->render_distribution_form(
                $selectedTemplate,
                $template,
                $distribution,
                $sites,
                $selectedSiteIds,
                $allSites,
                $policy
            );
        }
        echo '</div>';
    }

    /**
     * Save network settings and distribute the selected template.
     */
    public function handle_distribution()
    {
        // This handler runs through wp-admin/admin-post.php, outside the
        // Network Admin request context. The network capability still gates it.
        $this->require_network_capability(false);
        check_admin_referer(static::ACTION);

        $templateId = isset($_POST['template_id']) && is_scalar($_POST['template_id'])
            ? sanitize_key(wp_unslash($_POST['template_id']))
            : '';
        $templates = static::get_distributable_templates();
        if (! isset($templates[$templateId])) {
            $this->redirect_to_page('invalid_template');
        }

        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every submitted field is validated below.
        $title = isset($_POST['workflow_title']) && is_scalar($_POST['workflow_title'])
            ? sanitize_text_field(wp_unslash($_POST['workflow_title']))
            : '';
        $subject = isset($_POST['workflow_subject']) && is_scalar($_POST['workflow_subject'])
            ? sanitize_text_field(wp_unslash($_POST['workflow_subject']))
            : '';
        $body = isset($_POST['workflow_body']) && is_string($_POST['workflow_body'])
            ? wp_kses_post(wp_unslash($_POST['workflow_body']))
            : '';
        $siteIds = isset($_POST['blog_ids']) ? $this->sanitize_site_ids(wp_unslash($_POST['blog_ids'])) : [];
        $allSites = isset($_POST['all_sites'])
            && is_scalar($_POST['all_sites'])
            && '1' === sanitize_text_field(wp_unslash($_POST['all_sites']));
        $localEdits = isset($_POST['local_edits']) && is_scalar($_POST['local_edits'])
            ? sanitize_key(wp_unslash($_POST['local_edits']))
            : 'skip';
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

        if (! in_array($localEdits, ['replace', 'skip'], true)) {
            $localEdits = 'skip';
        }
        if ('' === $title || '' === $subject || '' === trim(wp_strip_all_tags($body))) {
            $this->redirect_to_page('complete_fields', $templateId);
        }

        $siteIds = $allSites ? $this->get_network_site_ids() : $this->validate_network_site_ids($siteIds);
        if (empty($siteIds)) {
            $this->redirect_to_page('choose_sites', $templateId);
        }

        $payload = static::build_payload($templateId, $templates[$templateId], $title, $subject, $body);
        $distributions = static::get_distributions();
        $previous = isset($distributions[$templateId]) ? $distributions[$templateId] : [];
        $version = isset($previous['version']) ? max(1, absint($previous['version'])) : 1;
        $previousPayload = isset($previous['payload']) && is_array($previous['payload'])
            ? $previous['payload']
            : [];
        if (! empty($previousPayload) && maybe_serialize($previousPayload) !== maybe_serialize($payload)) {
            $version++;
        }

        $distribution = [
            'template_id' => $templateId,
            'payload' => $payload,
            'version' => $version,
            'all_sites' => $allSites,
            'blog_ids' => $allSites ? [] : $siteIds,
            'local_edits' => $localEdits,
            'updated_at' => current_time('mysql', true),
        ];
        $distributions[$templateId] = $distribution;
        update_site_option(static::OPTION_KEY, $distributions);

        $results = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'inactive' => 0,
            'failed' => 0,
        ];
        foreach ($siteIds as $blogId) {
            $result = $this->distribute_to_site($blogId, $distribution);
            if (isset($results[$result])) {
                $results[$result]++;
            }
        }

        $this->redirect_to_page('distributed', $templateId, $results);
    }

    /**
     * Render a settings form for one available network template.
     *
     * @param string               $templateId Template identifier.
     * @param array<string, mixed> $template Template definition.
     * @param array<string, mixed> $distribution Saved network settings.
     * @param array<int, array>    $sites Sites in this network.
     * @param array<int>           $selectedSiteIds Previously selected site IDs.
     * @param bool                 $allSites Whether every network site is selected.
     * @param string               $policy How local edits are handled.
     */
    private function render_distribution_form($templateId, $template, $distribution, $sites, $selectedSiteIds, $allSites, $policy)
    {
        $payload = isset($distribution['payload']) && is_array($distribution['payload'])
            ? $distribution['payload']
            : [];
        $title = isset($payload['title']) ? $payload['title'] : $template['title'];
        $subject = isset($payload['subject']) ? $payload['subject'] : $template['subject'];
        $body = isset($payload['body']) ? $payload['body'] : $template['body'];

        echo '<hr><h2>' . esc_html__('Configure network template', 'publishpress') . '</h2>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" class="ppno-network-workflow-form">';
        echo '<input type="hidden" name="action" value="' . esc_attr(static::ACTION) . '">';
        echo '<input type="hidden" name="template_id" value="' . esc_attr($templateId) . '">';
        wp_nonce_field(static::ACTION);

        echo '<table class="form-table"><tbody>';
        echo '<tr><th scope="row"><label for="ppno-network-title">' . esc_html__('Workflow name', 'publishpress') . '</label></th><td>';
        echo '<input class="regular-text" id="ppno-network-title" name="workflow_title" type="text" required value="' . esc_attr($title) . '">';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="ppno-network-subject">' . esc_html__('Email subject', 'publishpress') . '</label></th><td>';
        echo '<input class="large-text" id="ppno-network-subject" name="workflow_subject" type="text" required value="' . esc_attr($subject) . '">';
        echo '</td></tr>';
        echo '<tr><th scope="row"><label for="ppno-network-body">' . esc_html__('Email message', 'publishpress') . '</label></th><td>';
        echo '<textarea class="large-text" rows="8" id="ppno-network-body" name="workflow_body" required>' . esc_textarea($body) . '</textarea>';
        echo '</td></tr>';
        echo '<tr><th scope="row">' . esc_html__('Sites', 'publishpress') . '</th><td>';
        echo '<p><label><input type="checkbox" name="all_sites" value="1" ' . checked($allSites, true, false) . '> ';
        esc_html_e('Send to every site in this network', 'publishpress');
        echo '</label></p>';
        echo '<fieldset class="ppno-network-site-list"><legend class="screen-reader-text">' . esc_html__('Choose individual sites', 'publishpress') . '</legend>';
        if (empty($sites)) {
            echo '<p>' . esc_html__('No sites are available in this network.', 'publishpress') . '</p>';
        } else {
            foreach ($sites as $site) {
                $checked = $allSites || in_array($site['id'], $selectedSiteIds, true);
                echo '<div class="ppno-network-site-choice"><label>';
                echo '<input type="checkbox" name="blog_ids[]" value="' . esc_attr((string) $site['id']) . '" ' . checked($checked, true, false);
                echo '> ' . esc_html($site['name']) . ' <span class="description">' . esc_html($site['url']) . '</span>';
                if (! $site['active']) {
                    echo ' <span class="description">(' . esc_html__('Notifications is not active on this site', 'publishpress') . ')</span>';
                }
                echo '</label></div>';
            }
        }
        echo '</fieldset><p class="description">';
        esc_html_e('Sites without PublishPress Planner active are skipped. Removing a site stops future updates but keeps its existing workflow.', 'publishpress');
        echo ' ';
        esc_html_e('Workflows created directly on a site stay separate. If this template has not been sent there before, a new draft is created.', 'publishpress');
        if (count($sites) >= 500) {
            echo ' ';
            esc_html_e('Only the first 500 sites appear in this list. Choose every site to include sites beyond the list.', 'publishpress');
        }
        echo '</p></td></tr>';
        echo '<tr><th scope="row"><label for="ppno-network-local-edits">' . esc_html__('If a site changed the name, trigger, subject, or message', 'publishpress') . '</label></th><td>';
        echo '<select id="ppno-network-local-edits" name="local_edits">';
        echo '<option value="skip" ' . selected($policy, 'skip', false) . '>' . esc_html__('Keep the site changes and skip this update', 'publishpress') . '</option>';
        echo '<option value="replace" ' . selected($policy, 'replace', false) . '>' . esc_html__('Use the network version for the name, trigger, and message', 'publishpress') . '</option>';
        echo '</select><p class="description">';
        esc_html_e('The first choice leaves those changes in place and skips the update for that site. The second replaces them with the network version. Recipients and delivery options stay as configured on the site.', 'publishpress');
        echo '</p></td></tr></tbody></table>';
        submit_button(__('Save and distribute', 'publishpress'));
        echo '</form>';
    }

    /**
     * Build the site list and show whether the plugin is active on each site.
     *
     * @return array<int, array<string, mixed>>
     */
    private function get_site_choices()
    {
        $sites = get_sites(
            [
                'network_id' => get_current_network_id(),
                'number' => 500,
                'orderby' => 'id',
                'order' => 'ASC',
                'archived' => 0,
                'spam' => 0,
                'deleted' => 0,
            ]
        );
        $pluginFile = plugin_basename(PUBLISHPRESS_FILE_PATH);
        $networkPlugins = (array) get_site_option('active_sitewide_plugins', []);
        $networkActive = isset($networkPlugins[$pluginFile]);
        $choices = [];

        foreach ($sites as $site) {
            $activePlugins = (array) get_blog_option($site->blog_id, 'active_plugins', []);
            $choices[] = [
                'id' => absint($site->blog_id),
                'name' => get_blog_option($site->blog_id, 'blogname', $site->domain . $site->path),
                'url' => $site->domain . $site->path,
                'active' => $networkActive || in_array($pluginFile, $activePlugins, true),
            ];
        }

        return $choices;
    }

    /**
     * Create or update a workflow on a selected site.
     *
     * @param int                  $blogId Site ID.
     * @param array<string, mixed> $distribution Distribution record.
     * @return string Result code.
     */
    private function distribute_to_site($blogId, $distribution)
    {
        switch_to_blog($blogId);
        try {
            if (! $this->is_plugin_active_on_current_site()) {
                return 'inactive';
            }

            $workflowIds = get_posts(
                [
                    'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                    'post_status' => ['publish', 'draft', 'pending', 'private'],
                    'posts_per_page' => 2,
                    'fields' => 'ids',
                    'meta_key' => static::META_TEMPLATE_ID,
                    'meta_value' => $distribution['template_id'],
                ]
            );
            if (count($workflowIds) > 1) {
                return 'failed';
            }

            $payload = $distribution['payload'];
            if (empty($workflowIds)) {
                $workflowId = wp_insert_post(
                    wp_slash(
                        [
                            'post_type' => PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
                            'post_status' => 'draft',
                            'post_title' => $payload['title'],
                            'post_author' => get_current_user_id(),
                            'comment_status' => 'closed',
                            'ping_status' => 'closed',
                        ]
                    ),
                    true
                );
                if (is_wp_error($workflowId) || ! $workflowId) {
                    return 'failed';
                }

                if (! $this->apply_payload($workflowId, $payload)) {
                    wp_delete_post($workflowId, true);

                    return 'failed';
                }
                update_post_meta($workflowId, static::META_TEMPLATE_ID, $distribution['template_id']);
                update_post_meta($workflowId, static::META_TEMPLATE_VERSION, absint($distribution['version']));
                update_post_meta($workflowId, static::META_BASELINE, $this->get_managed_state($workflowId));

                return 'created';
            }

            $workflowId = absint($workflowIds[0]);
            $baseline = get_post_meta($workflowId, static::META_BASELINE, true);
            $hasLocalChanges = ! is_array($baseline)
                || maybe_serialize($baseline) !== maybe_serialize($this->get_managed_state($workflowId));
            if ($hasLocalChanges && 'skip' === $distribution['local_edits']) {
                return 'skipped';
            }

            if (! $this->apply_payload($workflowId, $payload)) {
                return 'failed';
            }
            update_post_meta($workflowId, static::META_TEMPLATE_VERSION, absint($distribution['version']));
            update_post_meta($workflowId, static::META_BASELINE, $this->get_managed_state($workflowId));

            return 'updated';
        } catch (\Throwable $error) {
            return 'failed';
        } finally {
            restore_current_blog();
        }
    }

    /**
     * Apply network-managed fields while leaving local recipients and channels untouched.
     *
     * @param int                  $workflowId Workflow ID.
     * @param array<string, mixed> $payload Network-managed workflow fields.
     * @return bool Whether the workflow title was saved.
     */
    private function apply_payload($workflowId, $payload)
    {
        $updated = wp_update_post(
            wp_slash(
                [
                    'ID' => absint($workflowId),
                    'post_title' => $payload['title'],
                ]
            ),
            true
        );
        if (is_wp_error($updated)) {
            return false;
        }

        foreach (get_post_meta($workflowId) as $metaKey => $values) {
            if (static::is_network_managed_meta_key($metaKey)) {
                delete_post_meta($workflowId, $metaKey);
            }
        }

        foreach ($payload['events'] as $eventMetaKey) {
            update_post_meta($workflowId, $eventMetaKey, true);
        }
        if ('system' === $payload['scope']) {
            update_post_meta($workflowId, '_psppno_evtcontsystem', true);
        }

        update_post_meta($workflowId, '_psppno_contsubject', wp_slash($payload['subject']));
        update_post_meta($workflowId, '_psppno_contbody', wp_slash($payload['body']));

        return true;
    }

    /**
     * Return metadata used to detect edits to network-managed workflow settings.
     *
     * @param int $workflowId Workflow ID.
     * @return array<string, mixed>
     */
    private function get_managed_state($workflowId)
    {
        $meta = [];
        foreach (get_post_meta($workflowId) as $metaKey => $values) {
            if (static::is_network_managed_meta_key($metaKey) && is_array($values)) {
                $meta[$metaKey] = array_values($values);
            }
        }
        ksort($meta);

        return [
            'title' => (string) get_post_field('post_title', $workflowId),
            'subject' => static::get_scalar_meta($workflowId, '_psppno_contsubject'),
            'body' => static::get_scalar_meta($workflowId, '_psppno_contbody'),
            'meta' => $meta,
        ];
    }

    /**
     * Return one workflow meta value as a stable scalar for edit comparisons.
     *
     * @param int    $workflowId Workflow ID.
     * @param string $metaKey Meta key.
     * @return string
     */
    private static function get_scalar_meta($workflowId, $metaKey)
    {
        $value = get_post_meta($workflowId, $metaKey, true);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * Identify workflow settings managed by this network template feature.
     *
     * Recipient, channel, endpoint, and credential settings are deliberately excluded.
     *
     * @param string $metaKey Post meta key.
     * @return bool
     */
    private static function is_network_managed_meta_key($metaKey)
    {
        // Only trigger-selection flags are managed by shared recipes.
        // Recipient, channel, condition, schedule, endpoint, and credential
        // settings stay under the control of each site.
        return 0 === strpos((string) $metaKey, '_psppno_evt');
    }

    /**
     * Return built-in templates that can be distributed without local-only setup fields.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_distributable_templates()
    {
        $templates = Workflow_Templates::get_templates();
        foreach ($templates as $templateId => $template) {
            if (
                ! is_array($template)
                || ! isset($template['title'], $template['description'], $template['events'], $template['subject'], $template['body'])
                || ! is_array($template['events'])
                || empty($template['events'])
                || ! empty($template['status_transition'])
            ) {
                unset($templates[$templateId]);
            }
        }

        return $templates;
    }

    /**
     * Build a network template payload without recipient or channel configuration.
     *
     * @param string               $templateId Template ID.
     * @param array<string, mixed> $template Template definition.
     * @param string               $title Workflow name.
     * @param string               $subject Message subject.
     * @param string               $body Message body.
     * @return array<string, mixed>
     */
    private static function build_payload($templateId, $template, $title, $subject, $body)
    {
        $events = [];
        foreach ($template['events'] as $eventMetaKey) {
            if (! is_scalar($eventMetaKey)) {
                continue;
            }
            $eventMetaKey = sanitize_key((string) $eventMetaKey);
            if (0 === strpos($eventMetaKey, '_psppno_evt')) {
                $events[] = $eventMetaKey;
            }
        }

        return [
            'template_id' => sanitize_key($templateId),
            'title' => sanitize_text_field($title),
            'subject' => sanitize_text_field($subject),
            'body' => wp_kses_post($body),
            'events' => array_values(array_unique($events)),
            'scope' => isset($template['scope']) && 'system' === $template['scope'] ? 'system' : 'post',
        ];
    }

    /**
     * Return stored network template distributions.
     *
     * @return array<string, array<string, mixed>>
     */
    private static function get_distributions()
    {
        $distributions = get_site_option(static::OPTION_KEY, []);

        return is_array($distributions) ? $distributions : [];
    }

    /**
     * Return all non-archived sites in the current network.
     *
     * @return array<int>
     */
    private function get_network_site_ids()
    {
        $ids = get_sites(
            [
                'network_id' => get_current_network_id(),
                'number' => 0,
                'fields' => 'ids',
                'archived' => 0,
                'spam' => 0,
                'deleted' => 0,
            ]
        );

        return array_map('absint', $ids);
    }

    /**
     * Sanitize submitted blog IDs.
     *
     * @param mixed $siteIds Submitted site IDs.
     * @return array<int>
     */
    private function sanitize_site_ids($siteIds)
    {
        if (! is_array($siteIds)) {
            return [];
        }

        $siteIds = array_filter($siteIds, 'is_scalar');

        return array_values(array_unique(array_filter(array_map('absint', $siteIds))));
    }

    /**
     * Validate that selected blog IDs belong to the current network.
     *
     * @param array<int> $siteIds Selected IDs.
     * @return array<int>
     */
    private function validate_network_site_ids($siteIds)
    {
        if (empty($siteIds)) {
            return [];
        }

        $validIds = get_sites(
            [
                'network_id' => get_current_network_id(),
                'include' => $siteIds,
                'number' => 0,
                'fields' => 'ids',
                'archived' => 0,
                'spam' => 0,
                'deleted' => 0,
            ]
        );

        return array_values(array_intersect($siteIds, array_map('absint', $validIds)));
    }

    /**
     * Check plugin activation on the currently selected site.
     *
     * @return bool
     */
    private function is_plugin_active_on_current_site()
    {
        $pluginFile = plugin_basename(PUBLISHPRESS_FILE_PATH);
        $networkPlugins = (array) get_site_option('active_sitewide_plugins', []);
        if (isset($networkPlugins[$pluginFile])) {
            return true;
        }

        return in_array($pluginFile, (array) get_option('active_plugins', []), true);
    }

    /**
     * Require a network administrator before viewing or changing distributions.
     */
    private function require_network_capability($requireNetworkContext = true)
    {
        if (
            ($requireNetworkContext && ! is_network_admin())
            || ! current_user_can('manage_network_options')
        ) {
            wp_die(
                esc_html__('You are not allowed to manage network workflow templates.', 'publishpress'),
                '',
                ['response' => 403]
            );
        }
    }

    /**
     * Show result feedback after distributing a template.
     */
    public function render_notice()
    {
        // The redirect parameters only display the result of a completed action.
        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if (! isset($_GET['ppno_network_notice']) || ! is_scalar($_GET['ppno_network_notice'])) {
            return;
        }
        $notice = sanitize_key(wp_unslash($_GET['ppno_network_notice']));
        $templateId = isset($_GET['template']) && is_scalar($_GET['template'])
            ? sanitize_key(wp_unslash($_GET['template']))
            : '';
        $counts = [];
        foreach (['created', 'updated', 'skipped', 'inactive', 'failed'] as $key) {
            $counts[$key] = isset($_GET[$key]) ? absint($_GET[$key]) : 0;
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ('distributed' === $notice) {
            $distributions = static::get_distributions();
            $distribution = isset($distributions[$templateId]) && is_array($distributions[$templateId])
                ? $distributions[$templateId]
                : [];
            $payload = isset($distribution['payload']) && is_array($distribution['payload'])
                ? $distribution['payload']
                : [];
            $templates = static::get_distributable_templates();
            $template = isset($templates[$templateId]) ? $templates[$templateId] : [];
            $workflowTitle = isset($payload['title']) && is_scalar($payload['title'])
                ? sanitize_text_field($payload['title'])
                : (isset($template['title']) ? $template['title'] : __('Selected workflow', 'publishpress'));
            $fallbackTrigger = isset($template['description']) ? $template['description'] : '';
            $triggerSummary = static::get_trigger_summary(
                isset($payload['events']) && is_array($payload['events']) ? $payload['events'] : [],
                $fallbackTrigger
            );
            $contentScope = isset($payload['scope']) && 'system' === $payload['scope']
                ? __('Site-wide events', 'publishpress')
                : __('Content events; filters can be set on each site', 'publishpress');

            $results = [
                sprintf(__('New drafts created: %s', 'publishpress'), number_format_i18n($counts['created'])),
                sprintf(__('Existing workflows updated: %s', 'publishpress'), number_format_i18n($counts['updated'])),
                sprintf(__('Existing workflows left unchanged because of site changes: %s', 'publishpress'), number_format_i18n($counts['skipped'])),
                sprintf(__('Sites skipped because PublishPress Planner is inactive: %s', 'publishpress'), number_format_i18n($counts['inactive'])),
                sprintf(__('Existing workflows that could not be updated: %s', 'publishpress'), number_format_i18n($counts['failed'])),
            ];

            printf(
                '<div class="notice notice-%1$s is-dismissible"><p><strong>%2$s</strong></p><ul class="ppno-network-distribution-summary">',
                esc_attr($counts['failed'] ? 'warning' : 'success'),
                esc_html__('Distribution complete.', 'publishpress')
            );
            printf(
                '<li><strong>%1$s</strong> %2$s</li>',
                esc_html__('Workflow:', 'publishpress'),
                esc_html($workflowTitle)
            );
            printf(
                '<li><strong>%1$s</strong> %2$s</li>',
                esc_html__('When to notify:', 'publishpress'),
                esc_html($triggerSummary)
            );
            printf(
                '<li><strong>%1$s</strong> %2$s</li>',
                esc_html__('For which content:', 'publishpress'),
                esc_html($contentScope)
            );
            printf(
                '<li><strong>%1$s</strong> %2$s</li>',
                esc_html__('Who to notify:', 'publishpress'),
                esc_html__('Recipients are configured separately on each site.', 'publishpress')
            );
            echo '</ul><p><strong>' . esc_html__('Distribution results', 'publishpress') . '</strong></p><ul class="ppno-network-distribution-results">';
            foreach ($results as $result) {
                echo '<li>' . esc_html($result) . '</li>';
            }
            echo '</ul></div>';

            return;
        } else {
            $messages = [
                'invalid_template' => __('Choose an available workflow template.', 'publishpress'),
                'complete_fields' => __('Enter a workflow name, email subject, and message.', 'publishpress'),
                'choose_sites' => __('Select at least one site or choose every site in the network.', 'publishpress'),
            ];
            if (! isset($messages[$notice])) {
                return;
            }
            $message = $messages[$notice];
            $type = 'error';
        }

        printf(
            '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>',
            esc_attr($type),
            esc_html($message)
        );
    }

    /**
     * Return human-readable labels for the selected template's triggers.
     *
     * @param array<int, mixed> $eventMetaKeys Event-selection meta keys.
     * @param string            $fallback Fallback label for custom templates.
     * @return string
     */
    private static function get_trigger_summary($eventMetaKeys, $fallback)
    {
        $labelsByMetaKey = [];
        foreach (\PublishPress\Notifications\Workflow\Step\Event\Event_Registry::get_definitions() as $definition) {
            if (is_array($definition) && isset($definition['meta_key'], $definition['label'])) {
                $labelsByMetaKey[(string) $definition['meta_key']] = (string) $definition['label'];
            }
        }

        $labelsByMetaKey[\PublishPress\Notifications\Workflow\Step\Event\Post_Update::META_KEY_SELECTED] = __('When the content is updated', 'publishpress');
        $labelsByMetaKey[\PublishPress\Notifications\Workflow\Step\Event\Comment_Added::META_KEY_SELECTED] = __('When a new comment is published', 'publishpress');
        $labelsByMetaKey[\PublishPress\Notifications\Workflow\Step\Event\Comment_Awaiting_Moderation::META_KEY_SELECTED] = __('When a comment is awaiting moderation', 'publishpress');

        $labels = [];
        foreach ($eventMetaKeys as $eventMetaKey) {
            if (! is_scalar($eventMetaKey)) {
                continue;
            }
            $eventMetaKey = sanitize_key((string) $eventMetaKey);
            if (isset($labelsByMetaKey[$eventMetaKey])) {
                $labels[] = $labelsByMetaKey[$eventMetaKey];
            }
        }
        $labels = array_values(array_unique($labels));

        if (empty($labels)) {
            return '' !== trim(wp_strip_all_tags($fallback))
                ? sanitize_text_field($fallback)
                : __('The selected workflow triggers', 'publishpress');
        }

        return implode(', ', $labels);
    }

    /**
     * Redirect back to the network template screen with a result code.
     *
     * @param string            $notice Notice identifier.
     * @param string            $templateId Template ID.
     * @param array<string,int> $counts Optional result counts.
     */
    private function redirect_to_page($notice, $templateId = '', $counts = [])
    {
        $args = [
            'page' => static::PAGE_SLUG,
            'ppno_network_notice' => sanitize_key($notice),
        ];
        if ('' !== $templateId) {
            $args['template'] = sanitize_key($templateId);
        }
        foreach ($counts as $key => $count) {
            $args[sanitize_key($key)] = absint($count);
        }

        wp_safe_redirect(add_query_arg($args, network_admin_url('settings.php')));
        exit;
    }
}
