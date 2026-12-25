<?php defined('ABSPATH') || exit; ?>
<div id="psppno-workflow-metabox" class="pure-g">

    <!-- Events -->
    <?php echo $context['section_event']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form markup is escaped in the section templates. ?>

    <!-- Event Content -->
    <?php echo $context['section_event_content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form markup is escaped in the section templates. ?>

    <!-- Receiver -->
    <?php echo $context['section_receiver']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form markup is escaped in the section templates. ?>

    <!-- Content -->
    <?php echo $context['section_content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form markup is escaped in the section templates. ?>

    <!-- Channel -->
    <?php echo $context['section_channel']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Form markup is escaped in the section templates. ?>

</div>
