<?php
/**
 * Grouped conditional logic for notification workflows.
 *
 * @package PublishPress\Notifications
 */

namespace PublishPress\Notifications\Workflow;

defined('ABSPATH') || exit;

use PublishPress\Notifications\Traits\Dependency_Injector;
use WP_Post;

class Advanced_Conditions
{
    use Dependency_Injector;

    const META_KEY = '_psppno_advanced_conditions';

    const MAX_GROUPS = 10;

    const MAX_RULES_PER_GROUP = 20;

    const MAX_OPERAND_LENGTH = 1000;

    /**
     * Register editor, persistence, and runtime hooks.
     */
    public function init()
    {
        add_action(
            'add_meta_boxes_' . PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            [$this, 'add_metabox'],
            25
        );
        add_action(
            'publishpress_notif_save_workflow_metadata',
            [$this, 'save_settings'],
            25,
            2
        );
        add_filter(
            'publishpress_notifications_should_run_workflow',
            [$this, 'filter_should_run_workflow'],
            30,
            3
        );
        add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Add the condition builder below the primary workflow settings.
     */
    public function add_metabox()
    {
        add_meta_box(
            'publishpress_notif_advanced_conditions_div',
            __('Advanced conditional logic', 'publishpress'),
            [$this, 'render_metabox'],
            PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW,
            'advanced',
            'default'
        );
    }

    /**
     * Render the condition builder.
     *
     * @param WP_Post $post Workflow post.
     */
    public function render_metabox($post)
    {
        if (! $post instanceof WP_Post) {
            return;
        }

        $settings = static::get_settings($post->ID);
        if (empty($settings['groups'])) {
            $settings['groups'] = [static::get_empty_group()];
        }

        $context = [
            'settings' => $settings,
            'field_name' => 'publishpress_notif[advanced_conditions]',
            'operator_groups' => Advanced_Condition_Comparator::get_operator_groups(),
            'group_relations' => [
                'all' => __('Match all rules in this group', 'publishpress'),
                'any' => __('Match any rule in this group', 'publishpress'),
            ],
            'relations' => [
                'all' => __('Match all condition groups', 'publishpress'),
                'any' => __('Match any condition group', 'publishpress'),
            ],
        ];

        include PUBLISHPRESS_VIEWS_PATH
            . '/workflow_advanced_conditions.html.php';
    }

    /**
     * Save condition settings after the parent workflow nonce is verified.
     *
     * @param int     $workflowId Workflow post ID.
     * @param WP_Post $workflow Workflow post.
     */
    public function save_settings($workflowId, $workflow)
    {
        if (
            ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! current_user_can('edit_post', $workflowId)
        ) {
            return;
        }

        $submitted = [];
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- The parent workflow metabox verifies its nonce before this action runs.
        // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Every nested value is sanitized by normalize_settings().
        if (
            isset($_POST['publishpress_notif'])
            && is_array($_POST['publishpress_notif'])
            && isset($_POST['publishpress_notif']['advanced_conditions'])
            && is_array($_POST['publishpress_notif']['advanced_conditions'])
        ) {
            $submitted = wp_unslash(
                $_POST['publishpress_notif']['advanced_conditions']
            );
        }
        // phpcs:enable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        update_post_meta(
            $workflowId,
            static::META_KEY,
            static::normalize_settings($submitted)
        );
    }

    /**
     * Apply grouped conditions after the event and content query matches.
     *
     * @param bool    $shouldRun Whether the workflow should run.
     * @param WP_Post $workflow Workflow post.
     * @param array   $eventArgs Trigger arguments.
     *
     * @return bool
     */
    public function filter_should_run_workflow(
        $shouldRun,
        $workflow,
        $eventArgs
    ) {
        if (
            ! $shouldRun
            || ! $workflow instanceof WP_Post
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $workflow->post_type
            || ! is_array($eventArgs)
        ) {
            return $shouldRun;
        }

        $settings = static::get_settings($workflow->ID);
        if (empty($settings['enabled'])) {
            return $shouldRun;
        }

        if (empty($settings['groups'])) {
            return false;
        }

        $shortcodes = $this->get_service('shortcodes');
        $shortcodes->register($workflow, $eventArgs);

        try {
            return static::matches_settings(
                $settings,
                function ($operand) {
                    return $this->resolve_operand($operand);
                }
            );
        } finally {
            $shortcodes->unregister();
        }
    }

    /**
     * Return normalized workflow settings.
     *
     * @param int $workflowId Workflow post ID.
     *
     * @return array<string, mixed>
     */
    public static function get_settings($workflowId)
    {
        $settings = get_post_meta(
            $workflowId,
            static::META_KEY,
            true
        );

        return static::normalize_settings(
            is_array($settings) ? $settings : []
        );
    }

    /**
     * Normalize untrusted nested condition settings.
     *
     * @param mixed $settings Raw settings.
     *
     * @return array<string, mixed>
     */
    public static function normalize_settings($settings)
    {
        $settings = is_array($settings) ? $settings : [];
        $normalized = [
            'enabled' => ! empty($settings['enabled']),
            'relation' => static::sanitize_relation(
                isset($settings['relation']) ? $settings['relation'] : 'all'
            ),
            'groups' => [],
        ];
        $groups = isset($settings['groups']) && is_array($settings['groups'])
            ? array_slice($settings['groups'], 0, static::MAX_GROUPS)
            : [];

        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }

            $normalizedGroup = [
                'relation' => static::sanitize_relation(
                    isset($group['relation']) ? $group['relation'] : 'all'
                ),
                'rules' => [],
            ];
            $rules = isset($group['rules']) && is_array($group['rules'])
                ? array_slice($group['rules'], 0, static::MAX_RULES_PER_GROUP)
                : [];

            foreach ($rules as $rule) {
                $normalizedRule = static::normalize_rule($rule);
                if (null !== $normalizedRule) {
                    $normalizedGroup['rules'][] = $normalizedRule;
                }
            }

            if (! empty($normalizedGroup['rules'])) {
                $normalized['groups'][] = $normalizedGroup;
            }
        }

        return $normalized;
    }

    /**
     * Evaluate normalized condition settings with a value resolver.
     *
     * @param array    $settings Normalized settings.
     * @param callable $resolver Converts an operand expression into a value.
     *
     * @return bool
     */
    public static function matches_settings($settings, $resolver)
    {
        $settings = static::normalize_settings($settings);
        if (empty($settings['groups'])) {
            return false;
        }

        $groupResults = [];
        foreach ($settings['groups'] as $group) {
            $ruleResults = [];

            foreach ($group['rules'] as $rule) {
                $actual = call_user_func($resolver, $rule['left']);
                $expected = Advanced_Condition_Comparator::requires_expected_value(
                    $rule['operator']
                )
                    ? call_user_func($resolver, $rule['right'])
                    : '';
                $ruleResults[] = Advanced_Condition_Comparator::matches(
                    $actual,
                    $rule['operator'],
                    $expected,
                    $rule['case_sensitive']
                );
            }

            $groupResults[] = static::combine_results(
                $ruleResults,
                $group['relation']
            );
        }

        return static::combine_results(
            $groupResults,
            $settings['relation']
        );
    }

    /**
     * Load builder assets only on the notification editor.
     *
     * @param string $hookSuffix Current admin hook.
     */
    public function enqueue_assets($hookSuffix)
    {
        if (! in_array($hookSuffix, ['post.php', 'post-new.php'], true)) {
            return;
        }

        $screen = get_current_screen();
        if (
            ! $screen
            || PUBLISHPRESS_NOTIF_POST_TYPE_WORKFLOW !== $screen->post_type
        ) {
            return;
        }

        wp_enqueue_style(
            'publishpress-notifications-advanced-conditions',
            PUBLISHPRESS_URL . 'assets/css/admin-conditions.css',
            [],
            PUBLISHPRESS_VERSION
        );
        wp_enqueue_script(
            'publishpress-notifications-advanced-conditions',
            PUBLISHPRESS_URL . 'assets/js/admin-conditions.js',
            ['wp-a11y'],
            PUBLISHPRESS_VERSION,
            true
        );
    }

    /**
     * Normalize one rule or discard an empty left operand.
     *
     * @param mixed $rule Raw rule.
     *
     * @return array<string, mixed>|null
     */
    private static function normalize_rule($rule)
    {
        if (! is_array($rule)) {
            return null;
        }

        $left = static::sanitize_operand(
            isset($rule['left']) ? $rule['left'] : ''
        );
        if ('' === $left) {
            return null;
        }

        return [
            'left' => $left,
            'operator' => Advanced_Condition_Comparator::sanitize_operator(
                isset($rule['operator']) ? $rule['operator'] : 'equals'
            ),
            'right' => static::sanitize_operand(
                isset($rule['right']) ? $rule['right'] : ''
            ),
            'case_sensitive' => ! empty($rule['case_sensitive']),
        ];
    }

    /**
     * Sanitize one operand expression.
     *
     * @param mixed $operand Operand.
     *
     * @return string
     */
    private static function sanitize_operand($operand)
    {
        if (! is_scalar($operand)) {
            return '';
        }

        return substr(
            sanitize_textarea_field((string) $operand),
            0,
            static::MAX_OPERAND_LENGTH
        );
    }

    /**
     * Sanitize an ALL/ANY relation.
     *
     * @param mixed $relation Relation.
     *
     * @return string
     */
    private static function sanitize_relation($relation)
    {
        return 'any' === sanitize_key((string) $relation) ? 'any' : 'all';
    }

    /**
     * Combine boolean results using ALL or ANY logic.
     *
     * @param array<int, bool> $results Results.
     * @param string           $relation Relation.
     *
     * @return bool
     */
    private static function combine_results($results, $relation)
    {
        if (empty($results)) {
            return false;
        }

        if ('any' === static::sanitize_relation($relation)) {
            return in_array(true, $results, true);
        }

        return ! in_array(false, $results, true);
    }

    /**
     * Resolve plugin shortcodes and normalize the result for comparison.
     *
     * @param string $operand Operand expression.
     *
     * @return string
     */
    private function resolve_operand($operand)
    {
        $resolved = do_shortcode((string) $operand);
        $resolved = wp_strip_all_tags($resolved);

        return html_entity_decode(
            trim($resolved),
            ENT_QUOTES,
            get_bloginfo('charset') ?: 'UTF-8'
        );
    }

    /**
     * Return a blank group for a new builder.
     *
     * @return array<string, mixed>
     */
    private static function get_empty_group()
    {
        return [
            'relation' => 'all',
            'rules' => [
                [
                    'left' => '',
                    'operator' => 'equals',
                    'right' => '',
                    'case_sensitive' => false,
                ],
            ],
        ];
    }
}
