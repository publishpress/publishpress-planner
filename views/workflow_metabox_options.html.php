<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included inside a method (View::render() or its caller), so its variables are local, not globals.
?>
<?php foreach ($context['options'] as $option) : ?>
    <?php echo $option->render(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The option template escapes its form fields. ?>
<?php endforeach;
