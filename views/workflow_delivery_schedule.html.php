<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.

$fieldName = $context['field_name'];
?>
<div class="ppnotif-delivery-schedule">
    <div class="ppnotif-delivery-schedule__section">
        <h3><?php esc_html_e('Digest delivery', 'publishpress'); ?></h3>
        <p class="description">
            <?php
            esc_html_e(
                'Group this notification’s messages into one scheduled delivery for each recipient.',
                'publishpress'
            );
            ?>
        </p>

        <p>
            <label for="ppnotif-digest-frequency">
                <strong><?php esc_html_e('Send as a digest', 'publishpress'); ?></strong>
            </label>
            <select
                    name="<?php echo esc_attr($fieldName); ?>[digest_frequency]"
                    id="ppnotif-digest-frequency">
                <option value="none" <?php selected('none', $context['digest_frequency']); ?>>
                    <?php esc_html_e('No — send each notification immediately', 'publishpress'); ?>
                </option>
                <option value="hourly" <?php selected('hourly', $context['digest_frequency']); ?>>
                    <?php esc_html_e('Hourly', 'publishpress'); ?>
                </option>
                <option value="daily" <?php selected('daily', $context['digest_frequency']); ?>>
                    <?php esc_html_e('Daily', 'publishpress'); ?>
                </option>
                <option value="weekly" <?php selected('weekly', $context['digest_frequency']); ?>>
                    <?php esc_html_e('Weekly', 'publishpress'); ?>
                </option>
                <option value="monthly" <?php selected('monthly', $context['digest_frequency']); ?>>
                    <?php esc_html_e('Monthly', 'publishpress'); ?>
                </option>
            </select>
            <span class="description">
                <?php
                esc_html_e(
                    'Hourly digests send at the start of the next hour. Daily, weekly, and monthly digests send at midnight in the site timezone.',
                    'publishpress'
                );
                ?>
            </span>
        </p>

        <p class="ppnotif-delivery-schedule__digest-fields">
            <label for="ppnotif-digest-subject">
                <strong><?php esc_html_e('Digest subject', 'publishpress'); ?></strong>
            </label>
            <input
                    type="text"
                    name="<?php echo esc_attr($fieldName); ?>[digest_subject]"
                    id="ppnotif-digest-subject"
                    value="<?php echo esc_attr($context['digest_subject']); ?>"
                    maxlength="250"
                    placeholder="<?php esc_attr_e('[{site_name}] {notification} digest', 'publishpress'); ?>" />
            <span class="description">
                <?php
                esc_html_e(
                    'Available placeholders: {site_name}, {notification}, and {count}.',
                    'publishpress'
                );
                ?>
            </span>
        </p>

        <p class="ppnotif-delivery-schedule__digest-fields">
            <label for="ppnotif-digest-unique-content">
                <input
                        type="checkbox"
                        name="<?php echo esc_attr($fieldName); ?>[digest_unique_content]"
                        id="ppnotif-digest-unique-content"
                        value="1"
                        <?php checked(! empty($context['digest_unique_content'])); ?> />
                <strong>
                    <?php
                    esc_html_e(
                        'Include each content item only once',
                        'publishpress'
                    );
                    ?>
                </strong>
            </label>
            <span class="description">
                <?php
                esc_html_e(
                    'When the same post, page, or custom post type triggers this notification more than once before delivery, its latest rendered message replaces the earlier item.',
                    'publishpress'
                );
                ?>
            </span>
        </p>

        <div
                class="ppnotif-delivery-schedule__digest-fields ppnotif-delivery-schedule__queue"
                data-workflow-id="<?php echo absint($context['workflow_id']); ?>">
            <h4><?php esc_html_e('Queued delivery', 'publishpress'); ?></h4>
            <p id="ppnotif-digest-queue-summary">
                <?php echo esc_html($context['queue_summary_text']); ?>
            </p>
            <p class="ppnotif-delivery-schedule__queue-actions">
                <button
                        type="button"
                        class="button"
                        id="ppnotif-send-digests-now"
                        <?php if ($context['queue_summary']['delivery_count'] < 1) : ?>
                            hidden
                        <?php endif; ?>>
                    <?php esc_html_e('Send Queued Digests Now', 'publishpress'); ?>
                </button>
                <span class="spinner" aria-hidden="true"></span>
            </p>
            <p class="description">
                <?php
                esc_html_e(
                    'This sends the saved queue immediately to its actual recipients. A maximum of 20 recipient digests is processed per click.',
                    'publishpress'
                );
                ?>
            </p>
            <div
                    id="ppnotif-digest-queue-notice"
                    role="status"
                    aria-live="polite"></div>
        </div>
    </div>

    <div class="ppnotif-delivery-schedule__digest-notice notice notice-info inline">
        <p>
            <?php
            esc_html_e(
                'Digest delivery replaces immediate delivery. Reminder and escalation settings below are kept but do not run while a digest is selected.',
                'publishpress'
            );
            ?>
        </p>
    </div>

    <div class="ppnotif-delivery-schedule__followups">
        <div class="ppnotif-delivery-schedule__section">
            <h3><?php esc_html_e('Reminders', 'publishpress'); ?></h3>
            <p>
                <label for="ppnotif-reminder-enabled">
                    <input
                            type="checkbox"
                            name="<?php echo esc_attr($fieldName); ?>[reminder_enabled]"
                            id="ppnotif-reminder-enabled"
                            value="1"
                            <?php checked(! empty($context['reminder_enabled'])); ?> />
                    <strong>
                        <?php
                        esc_html_e(
                            'Send follow-up reminders',
                            'publishpress'
                        );
                        ?>
                    </strong>
                </label>
            </p>

            <div class="ppnotif-delivery-schedule__reminder-fields">
                <div class="ppnotif-delivery-schedule__row">
                    <p>
                        <label for="ppnotif-reminder-delay">
                            <?php esc_html_e('Send after', 'publishpress'); ?>
                        </label>
                        <span class="ppnotif-delivery-schedule__delay">
                            <input
                                    type="number"
                                    name="<?php echo esc_attr($fieldName); ?>[reminder_delay]"
                                    id="ppnotif-reminder-delay"
                                    value="<?php echo esc_attr($context['reminder_delay']); ?>"
                                    min="1"
                                    max="999"
                                    step="1" />
                            <select
                                    name="<?php echo esc_attr($fieldName); ?>[reminder_unit]"
                                    aria-label="<?php esc_attr_e('Reminder delay unit', 'publishpress'); ?>">
                                <option value="minutes" <?php selected('minutes', $context['reminder_unit']); ?>>
                                    <?php esc_html_e('minutes', 'publishpress'); ?>
                                </option>
                                <option value="hours" <?php selected('hours', $context['reminder_unit']); ?>>
                                    <?php esc_html_e('hours', 'publishpress'); ?>
                                </option>
                                <option value="days" <?php selected('days', $context['reminder_unit']); ?>>
                                    <?php esc_html_e('days', 'publishpress'); ?>
                                </option>
                                <option value="weeks" <?php selected('weeks', $context['reminder_unit']); ?>>
                                    <?php esc_html_e('weeks', 'publishpress'); ?>
                                </option>
                            </select>
                        </span>
                    </p>
                    <p>
                        <label for="ppnotif-reminder-repeats">
                            <?php esc_html_e('Number of reminders', 'publishpress'); ?>
                        </label>
                        <input
                                type="number"
                                name="<?php echo esc_attr($fieldName); ?>[reminder_repeats]"
                                id="ppnotif-reminder-repeats"
                                value="<?php echo esc_attr($context['reminder_repeats']); ?>"
                                min="1"
                                max="10"
                                step="1" />
                    </p>
                </div>
                <p class="description">
                    <?php
                    esc_html_e(
                        'Repeated reminders use the same delay between each delivery.',
                        'publishpress'
                    );
                    ?>
                </p>
            </div>
        </div>

        <div class="ppnotif-delivery-schedule__section">
            <h3><?php esc_html_e('Escalation', 'publishpress'); ?></h3>
            <p>
                <label for="ppnotif-escalation-enabled">
                    <input
                            type="checkbox"
                            name="<?php echo esc_attr($fieldName); ?>[escalation_enabled]"
                            id="ppnotif-escalation-enabled"
                            value="1"
                            <?php checked(! empty($context['escalation_enabled'])); ?> />
                    <strong>
                        <?php
                        esc_html_e(
                            'Escalate to alternate recipients',
                            'publishpress'
                        );
                        ?>
                    </strong>
                </label>
            </p>

            <div class="ppnotif-delivery-schedule__escalation-fields">
                <p class="ppnotif-delivery-schedule__delay-field">
                    <label for="ppnotif-escalation-delay">
                        <?php esc_html_e('Escalate after', 'publishpress'); ?>
                    </label>
                    <span class="ppnotif-delivery-schedule__delay">
                        <input
                                type="number"
                                name="<?php echo esc_attr($fieldName); ?>[escalation_delay]"
                                id="ppnotif-escalation-delay"
                                value="<?php echo esc_attr($context['escalation_delay']); ?>"
                                min="1"
                                max="999"
                                step="1" />
                        <select
                                name="<?php echo esc_attr($fieldName); ?>[escalation_unit]"
                                aria-label="<?php esc_attr_e('Escalation delay unit', 'publishpress'); ?>">
                            <option value="minutes" <?php selected('minutes', $context['escalation_unit']); ?>>
                                <?php esc_html_e('minutes', 'publishpress'); ?>
                            </option>
                            <option value="hours" <?php selected('hours', $context['escalation_unit']); ?>>
                                <?php esc_html_e('hours', 'publishpress'); ?>
                            </option>
                            <option value="days" <?php selected('days', $context['escalation_unit']); ?>>
                                <?php esc_html_e('days', 'publishpress'); ?>
                            </option>
                            <option value="weeks" <?php selected('weeks', $context['escalation_unit']); ?>>
                                <?php esc_html_e('weeks', 'publishpress'); ?>
                            </option>
                        </select>
                    </span>
                </p>

                <div class="ppnotif-delivery-schedule__row">
                    <p>
                        <label for="ppnotif-escalation-roles">
                            <?php esc_html_e('Escalation roles', 'publishpress'); ?>
                        </label>
                        <select
                                name="<?php echo esc_attr($fieldName); ?>[escalation_roles][]"
                                id="ppnotif-escalation-roles"
                                multiple="multiple"
                                size="6">
                            <?php foreach ($context['roles'] as $roleName => $roleData) : ?>
                                <option
                                        value="<?php echo esc_attr($roleName); ?>"
                                        <?php selected(in_array($roleName, $context['escalation_roles'], true)); ?>>
                                    <?php echo esc_html(translate_user_role($roleData['name'])); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="description">
                            <?php
                            esc_html_e(
                                'Use Command/Ctrl to select multiple roles.',
                                'publishpress'
                            );
                            ?>
                        </span>
                    </p>
                    <p>
                        <label for="ppnotif-escalation-emails">
                            <?php esc_html_e('Escalation email addresses', 'publishpress'); ?>
                        </label>
                        <textarea
                                name="<?php echo esc_attr($fieldName); ?>[escalation_emails]"
                                id="ppnotif-escalation-emails"
                                rows="6"
                                maxlength="5000"
                                placeholder="<?php esc_attr_e('One email address per line', 'publishpress'); ?>"><?php
                            echo esc_textarea(implode("\n", $context['escalation_emails']));
                            ?></textarea>
                    </p>
                </div>
            </div>
        </div>

        <div class="ppnotif-delivery-schedule__section ppnotif-delivery-schedule__resolution">
            <p>
                <label for="ppnotif-require-trigger-status">
                    <input
                            type="checkbox"
                            name="<?php echo esc_attr($fieldName); ?>[require_trigger_status]"
                            id="ppnotif-require-trigger-status"
                            value="1"
                            <?php checked(! empty($context['require_trigger_status'])); ?> />
                    <strong>
                        <?php
                        esc_html_e(
                            'Only send follow-ups while the content remains in the triggering status',
                            'publishpress'
                        );
                        ?>
                    </strong>
                </label>
            </p>
            <p class="description">
                <?php
                esc_html_e(
                    'When content moves to another status before a reminder or escalation is due, that scheduled delivery is cancelled. Events without a content status continue normally.',
                    'publishpress'
                );
                ?>
            </p>
        </div>
    </div>

    <p class="description ppnotif-delivery-schedule__cron-note">
        <?php
        esc_html_e(
            'Scheduled delivery uses WP-Cron, so delivery can run later than the selected time on sites with low traffic.',
            'publishpress'
        );
        ?>
    </p>
</div>
