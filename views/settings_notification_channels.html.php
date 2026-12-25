<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<table class="psppno_workflow_user_fields psppno_workflows">
    <thead>
        <tr>
            <th scope="col" class="psppno_workflow_column_header psppno_workflows"><?php echo esc_html($context['labels']['workflows']); ?></th>
            <th scope="col" class="psppno_workflow_column_header psppno_channels"><?php echo esc_html($context['labels']['channels']); ?></th>
            <th scope="col" class="psppno_workflow_column_header psppno_options"><span class="screen-reader-text"><?php esc_html_e('Options', 'publishpress'); ?></span></th>
        </tr>
    </thead>
    <tbody>

    <?php foreach ($context['workflows'] as $workflow) : ?>
        <tr class="psppno_workflow_<?php echo esc_attr($workflow->ID); ?>">
            <th scope="row" class="psppno_workflow_title"><?php echo esc_html($workflow->post_title); ?></th>
            <td class="psppno_workflow_channel">
                <?php foreach ($context['channels'] as $channel) : ?>
                <div class="psppno_workflow_channel_field">
                    <input
                        type="radio"
                        id="psppno_workflow_channel_<?php echo esc_attr($workflow->ID); ?>_<?php echo esc_attr($channel->name); ?>"
                        name="publishpress_improved_notifications_options[default_channels][<?php echo esc_attr($workflow->ID); ?>]"
                        value="<?php echo esc_attr($channel->name); ?>"
                        data-workflow-id="<?php echo esc_attr($workflow->ID); ?>"
                        <?php checked( $channel->name, $context['selected_channels'][$workflow->ID]); ?> />

                    <label for="psppno_workflow_channel_<?php echo esc_attr($workflow->ID); ?>_<?php echo esc_attr($channel->name); ?>">
                        <?php if (! empty($channel->icon)) : ?>
                            <img src="<?php echo esc_url($channel->icon); ?>" alt="">
                        <?php else : ?>
                            <span class="dashicons dashicons-share" aria-hidden="true"></span>
                        <?php endif; ?>
                        <span><?php echo esc_html($channel->label); ?></span>
                    </label>
                </div>
                <?php endforeach; ?>
                <?php
                /**
                 * Fires after a workflow's channel options on the Settings screen, so an
                 * add-on can draw more of them.
                 *
                 * @param WP_Post $workflow The workflow.
                 */
                do_action('publishpress_notifications_settings_channel_options', $workflow);
                ?>
            </td>

        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
