<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<fieldset class="ppnotif-custom-field-controls">
    <legend><?php esc_html_e('Custom field requirement', 'publishpress'); ?></legend>

    <p>
        <label for="<?php echo esc_attr($context['id']); ?>_key">
            <?php esc_html_e('Field name', 'publishpress'); ?>
        </label>
        <input
            type="text"
            id="<?php echo esc_attr($context['id']); ?>_key"
            name="<?php echo esc_attr($context['name']); ?>[key]"
            value="<?php echo esc_attr($context['field']); ?>"
            maxlength="191"
            autocomplete="off"
        />
        <span class="description">
            <?php esc_html_e('Only run this notification when the specified custom field matches this rule.', 'publishpress'); ?>
        </span>
    </p>

    <p>
        <label for="<?php echo esc_attr($context['id']); ?>_operator">
            <?php esc_html_e('Condition', 'publishpress'); ?>
        </label>
        <select
            id="<?php echo esc_attr($context['id']); ?>_operator"
            name="<?php echo esc_attr($context['name']); ?>[operator]"
            data-ppnotif-custom-field-operator
        >
            <?php foreach ($context['operators'] as $operator => $operatorLabel) : ?>
                <option value="<?php echo esc_attr($operator); ?>" <?php selected($context['operator'], $operator); ?>>
                    <?php echo esc_html($operatorLabel); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </p>

    <p
        class="ppnotif-custom-field-value"
        data-ppnotif-custom-field-value
        <?php if (! $context['requires_value']) : ?>hidden<?php endif; ?>
    >
        <label for="<?php echo esc_attr($context['id']); ?>_value">
            <?php esc_html_e('Comparison value', 'publishpress'); ?>
        </label>
        <input
            type="text"
            id="<?php echo esc_attr($context['id']); ?>_value"
            name="<?php echo esc_attr($context['name']); ?>[value]"
            value="<?php echo esc_attr($context['value']); ?>"
            maxlength="1000"
        />
    </p>
</fieldset>
