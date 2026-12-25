<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<?php include __DIR__ . '/workflow_receiver_checkbox_field.html.php'; ?>

<div
        id="publishpress_notif_user_list_filter"
        <?php if (! $context['meta']['selected']) : ?>style="display:none;"<?php endif; ?>
        class="<?php echo esc_attr($context['id']); ?>_filters publishpress-filter-checkbox-list">

    <?php if (! empty($context['users'])) : ?>
        <label class="screen-reader-text" for="<?php echo esc_attr($context['input_id']); ?>">
            <?php esc_html_e('Select users', 'publishpress'); ?>
        </label>
        <select multiple="multiple" class="<?php echo esc_attr($context['list_class']); ?>" name="<?php echo esc_attr($context['input_name']); ?>" id="<?php echo esc_attr($context['input_id']); ?>">
            <?php foreach ($context['users'] as $user) : ?>
                <?php $selected = isset($user->selected) ? $user->selected : false; ?>
                <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($selected, true ); ?>><?php
                    echo esc_html(
                        sprintf(
                            '%1$s — %2$s',
                            $user->display_name,
                            $user->user_email
                        )
                    );
                    ?></option>
            <?php endforeach; ?>
        </select>
    <?php endif; ?>
</div>
