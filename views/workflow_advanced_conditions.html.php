<?php
/**
 * Advanced workflow condition builder.
 *
 * @package PublishPress\Notifications
 */

defined('ABSPATH') || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are scoped to this view.
$ppnotifSettings = $context['settings'];
$ppnotifFieldName = $context['field_name'];
$ppnotifGroups = $ppnotifSettings['groups'];
?>
<div
    class="ppnotif-condition-builder<?php echo empty($ppnotifSettings['enabled']) ? ' is-disabled' : ''; ?>"
    data-ppnotif-condition-builder
    data-group-label="<?php
    /* translators: %d: condition group number. */
    esc_attr_e('Condition group %d', 'publishpress');
    ?>"
    data-rule-removed-label="<?php esc_attr_e('Rule removed', 'publishpress'); ?>"
    data-group-removed-label="<?php esc_attr_e('Condition group removed', 'publishpress'); ?>"
>
    <p class="description">
        <?php
        esc_html_e(
            'Run this notification only when its event data matches the rules below. Each value can be plain text, a number, a date, or a notification shortcode.',
            'publishpress'
        );
        ?>
    </p>

    <label class="ppnotif-condition-builder__toggle">
        <input
            type="checkbox"
            name="<?php echo esc_attr($ppnotifFieldName); ?>[enabled]"
            value="1"
            data-ppnotif-conditions-enabled
            <?php checked(! empty($ppnotifSettings['enabled'])); ?>
        />
        <strong>
            <?php esc_html_e('Enable advanced conditional logic', 'publishpress'); ?>
        </strong>
    </label>

    <div class="ppnotif-condition-builder__content">
        <p class="ppnotif-condition-builder__disabled-notice">
            <?php
            esc_html_e(
                'Advanced conditional logic is off. You can still edit these rules; they apply only after you enable it.',
                'publishpress'
            );
            ?>
        </p>
        <div class="ppnotif-condition-builder__group-relation">
            <label for="ppnotif-condition-groups-relation">
                <?php esc_html_e('Between condition groups', 'publishpress'); ?>
            </label>
            <select
                id="ppnotif-condition-groups-relation"
                name="<?php echo esc_attr($ppnotifFieldName); ?>[relation]"
            >
                <?php foreach ($context['relations'] as $ppnotifRelation => $ppnotifRelationLabel) : ?>
                    <option
                        value="<?php echo esc_attr($ppnotifRelation); ?>"
                        <?php selected($ppnotifSettings['relation'], $ppnotifRelation); ?>
                    >
                        <?php echo esc_html($ppnotifRelationLabel); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="ppnotif-condition-groups" data-ppnotif-condition-groups>
            <?php foreach ($ppnotifGroups as $ppnotifGroupIndex => $ppnotifGroup) : ?>
                <section
                    class="ppnotif-condition-group"
                    data-ppnotif-condition-group
                >
                    <div class="ppnotif-condition-group__header">
                        <h3 data-ppnotif-condition-group-title>
                            <?php
                            echo esc_html(
                                sprintf(
                                    /* translators: %d: condition group number. */
                                    __('Condition group %d', 'publishpress'),
                                    $ppnotifGroupIndex + 1
                                )
                            );
                            ?>
                        </h3>
                        <button
                            type="button"
                            class="button-link-delete"
                            data-ppnotif-condition-action="remove-group"
                        >
                            <?php esc_html_e('Remove group', 'publishpress'); ?>
                        </button>
                    </div>

                    <div class="ppnotif-condition-group__relation">
                        <label for="ppnotif-condition-group-<?php echo esc_attr($ppnotifGroupIndex); ?>-relation">
                            <?php esc_html_e('Within this group', 'publishpress'); ?>
                        </label>
                        <select
                            id="ppnotif-condition-group-<?php echo esc_attr($ppnotifGroupIndex); ?>-relation"
                            name="<?php
                            echo esc_attr(
                                $ppnotifFieldName
                                . '[groups][' . $ppnotifGroupIndex . '][relation]'
                            );
                            ?>"
                        >
                            <?php foreach ($context['group_relations'] as $ppnotifRelation => $ppnotifRelationLabel) : ?>
                                <option
                                    value="<?php echo esc_attr($ppnotifRelation); ?>"
                                    <?php selected($ppnotifGroup['relation'], $ppnotifRelation); ?>
                                >
                                    <?php echo esc_html($ppnotifRelationLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="ppnotif-condition-rules" data-ppnotif-condition-rules>
                        <?php foreach ($ppnotifGroup['rules'] as $ppnotifRuleIndex => $ppnotifRule) : ?>
                            <?php
                            $ppnotifLeftId = sprintf(
                                'ppnotif-condition-%d-%d-left',
                                $ppnotifGroupIndex,
                                $ppnotifRuleIndex
                            );
                            $ppnotifRightId = sprintf(
                                'ppnotif-condition-%d-%d-right',
                                $ppnotifGroupIndex,
                                $ppnotifRuleIndex
                            );
                            $ppnotifRuleName = $ppnotifFieldName
                                . '[groups][' . $ppnotifGroupIndex . ']'
                                . '[rules][' . $ppnotifRuleIndex . ']';
                            $ppnotifNeedsExpected = PublishPress\Notifications\Workflow\Advanced_Condition_Comparator::requires_expected_value(
                                $ppnotifRule['operator']
                            );
                            $ppnotifSupportsCase = PublishPress\Notifications\Workflow\Advanced_Condition_Comparator::supports_case_sensitivity(
                                $ppnotifRule['operator']
                            );
                            ?>
                            <div class="ppnotif-condition-rule" data-ppnotif-condition-rule>
                                <div class="ppnotif-condition-rule__field">
                                    <label for="<?php echo esc_attr($ppnotifLeftId); ?>">
                                        <?php esc_html_e('Value to check', 'publishpress'); ?>
                                    </label>
                                    <div class="ppnotif-condition-rule__input">
                                        <input
                                            type="text"
                                            id="<?php echo esc_attr($ppnotifLeftId); ?>"
                                            name="<?php echo esc_attr($ppnotifRuleName); ?>[left]"
                                            value="<?php echo esc_attr($ppnotifRule['left']); ?>"
                                            maxlength="<?php echo esc_attr(PublishPress\Notifications\Workflow\Advanced_Conditions::MAX_OPERAND_LENGTH); ?>"
                                            placeholder="<?php esc_attr_e('Shortcode or literal value', 'publishpress'); ?>"
                                            data-ppnotif-condition-left
                                        />
                                        <button
                                            type="button"
                                            class="button"
                                            data-ppnotif-open-shortcode-browser
                                            data-ppnotif-shortcode-target="<?php echo esc_attr($ppnotifLeftId); ?>"
                                            data-ppnotif-shortcode-target-label="<?php esc_attr_e('condition value', 'publishpress'); ?>"
                                        >
                                            <?php esc_html_e('Browse shortcodes', 'publishpress'); ?>
                                        </button>
                                    </div>
                                </div>

                                <div class="ppnotif-condition-rule__operator">
                                    <label>
                                        <?php esc_html_e('Operator', 'publishpress'); ?>
                                        <select
                                            name="<?php echo esc_attr($ppnotifRuleName); ?>[operator]"
                                            data-ppnotif-condition-operator
                                        >
                                            <?php foreach ($context['operator_groups'] as $ppnotifOperatorGroup => $ppnotifOperators) : ?>
                                                <optgroup label="<?php echo esc_attr($ppnotifOperatorGroup); ?>">
                                                    <?php foreach ($ppnotifOperators as $ppnotifOperator => $ppnotifOperatorLabel) : ?>
                                                        <option
                                                            value="<?php echo esc_attr($ppnotifOperator); ?>"
                                                            data-requires-value="<?php
                                                            echo esc_attr(
                                                                PublishPress\Notifications\Workflow\Advanced_Condition_Comparator::requires_expected_value(
                                                                    $ppnotifOperator
                                                                ) ? '1' : '0'
                                                            );
                                                            ?>"
                                                            data-supports-case="<?php
                                                            echo esc_attr(
                                                                PublishPress\Notifications\Workflow\Advanced_Condition_Comparator::supports_case_sensitivity(
                                                                    $ppnotifOperator
                                                                ) ? '1' : '0'
                                                            );
                                                            ?>"
                                                            <?php selected($ppnotifRule['operator'], $ppnotifOperator); ?>
                                                        >
                                                            <?php echo esc_html($ppnotifOperatorLabel); ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </optgroup>
                                            <?php endforeach; ?>
                                        </select>
                                    </label>
                                </div>

                                <div
                                    class="ppnotif-condition-rule__field"
                                    data-ppnotif-condition-expected
                                    <?php echo $ppnotifNeedsExpected ? '' : 'hidden'; ?>
                                >
                                    <label for="<?php echo esc_attr($ppnotifRightId); ?>">
                                        <?php esc_html_e('Comparison value', 'publishpress'); ?>
                                    </label>
                                    <div class="ppnotif-condition-rule__input">
                                        <input
                                            type="text"
                                            id="<?php echo esc_attr($ppnotifRightId); ?>"
                                            name="<?php echo esc_attr($ppnotifRuleName); ?>[right]"
                                            value="<?php echo esc_attr($ppnotifRule['right']); ?>"
                                            maxlength="<?php echo esc_attr(PublishPress\Notifications\Workflow\Advanced_Conditions::MAX_OPERAND_LENGTH); ?>"
                                            placeholder="<?php esc_attr_e('Shortcode or literal value', 'publishpress'); ?>"
                                            data-ppnotif-condition-right
                                        />
                                        <button
                                            type="button"
                                            class="button"
                                            data-ppnotif-open-shortcode-browser
                                            data-ppnotif-shortcode-target="<?php echo esc_attr($ppnotifRightId); ?>"
                                            data-ppnotif-shortcode-target-label="<?php esc_attr_e('comparison value', 'publishpress'); ?>"
                                        >
                                            <?php esc_html_e('Browse shortcodes', 'publishpress'); ?>
                                        </button>
                                    </div>
                                </div>

                                <div class="ppnotif-condition-rule__footer">
                                    <label
                                        class="ppnotif-condition-rule__case"
                                        data-ppnotif-condition-case
                                        <?php echo $ppnotifSupportsCase ? '' : 'hidden'; ?>
                                    >
                                        <input
                                            type="checkbox"
                                            name="<?php echo esc_attr($ppnotifRuleName); ?>[case_sensitive]"
                                            value="1"
                                            <?php checked(! empty($ppnotifRule['case_sensitive'])); ?>
                                        />
                                        <?php esc_html_e('Case-sensitive comparison', 'publishpress'); ?>
                                    </label>
                                    <button
                                        type="button"
                                        class="button-link-delete"
                                        data-ppnotif-condition-action="remove-rule"
                                    >
                                        <?php esc_html_e('Remove rule', 'publishpress'); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <button
                        type="button"
                        class="button"
                        data-ppnotif-condition-action="add-rule"
                    >
                        <?php esc_html_e('Add rule', 'publishpress'); ?>
                    </button>
                </section>
            <?php endforeach; ?>
        </div>

        <button
            type="button"
            class="button button-secondary"
            data-ppnotif-condition-action="add-group"
        >
            <?php esc_html_e('Add condition group', 'publishpress'); ?>
        </button>

        <p class="description ppnotif-condition-builder__note">
            <?php
            esc_html_e(
                'Conditions are evaluated before recipients are selected, so recipient shortcodes are not available. Enter regular expressions without delimiters.',
                'publishpress'
            );
            ?>
        </p>
    </div>
</div>
<?php // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound ?>
