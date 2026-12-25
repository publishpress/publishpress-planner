<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<div>
    <input
            type="checkbox"
            name="<?php echo esc_attr($context['name']); ?>"
            id="<?php echo esc_attr($context['id']); ?>"
            value="<?php echo esc_attr($context['value']); ?>"
            data-event-scope="<?php
            echo esc_attr(
                isset($context['event_scope']) ? $context['event_scope'] : 'content'
            );
            ?>"
            <?php checked($context['meta']['selected'], 1); ?> />

    <label for="<?php echo esc_attr($context['id']); ?>" class="noselect"><?php echo esc_html($context['label']); ?></label>

    <?php if (! empty($context['event_filters'])) : ?>
        <ul class="<?php echo esc_attr($context['id']); ?>_filters publishpress-filter-checkbox-list"
            <?php if (! $context['meta']['selected']) : ?>style="display:none;"<?php endif; ?>>
            <?php foreach ($context['event_filters'] as $event_filter) : ?>
                <li>
                    <?php // render() prints its own output, filtered with wp_kses() in each filter. ?>
                    <?php $event_filter->render(); ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</div>
