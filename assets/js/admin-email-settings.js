(function ($) {
    'use strict';

    $(function () {
        var $toggle = $('#ppnotif-email-settings-enabled');
        var $fields = $('.ppnotif-email-settings__fields');

        if ($toggle.length && $fields.length) {
            function updateFields() {
                var enabled = $toggle.is(':checked');

                $fields
                    .toggleClass('is-disabled', !enabled)
                    .attr('aria-hidden', enabled ? 'false' : 'true');
                $fields.find('input, select, textarea').prop('disabled', !enabled);
            }

            $toggle.on('change', updateFields);
            updateFields();
        }

        var replacementConfig = window.ppNotifCoreEmailReplacement || {};
        var templates = replacementConfig.templates || {};
        var $replacementType = $('#ppnotif-core-email-type');
        var $loadTemplate = $('#ppnotif-load-core-email-template');
        var $requiredEvents = $('#ppnotif-core-email-required-events');
        var $subject = $('#publishpress_notification_content_main_subject');
        var editorId = 'publishpress_notification_content_main_';

        function updateTemplateButton() {
            var type = $replacementType.val();
            var template = templates[type];
            var eventLabels = template && template.eventLabels
                ? template.eventLabels
                : [];

            $loadTemplate.prop('disabled', !type || !template);
            if ($requiredEvents.length) {
                $requiredEvents.text(
                    eventLabels.length && replacementConfig.requiredEvents
                        ? ' ' + replacementConfig.requiredEvents.replace(
                            '%s',
                            eventLabels.join(' / ')
                        )
                        : ''
                );
            }
        }

        function setEditorBody(body) {
            if (
                window.tinymce
                && window.tinymce.get(editorId)
                && !window.tinymce.get(editorId).isHidden()
            ) {
                window.tinymce.get(editorId).setContent(body);
            }

            $('#' + editorId).val(body).trigger('input');
        }

        if ($replacementType.length && $loadTemplate.length) {
            $replacementType.on('change', updateTemplateButton);
            $loadTemplate.on('click', function () {
                var type = $replacementType.val();
                var template = templates[type];

                if (!template) {
                    return;
                }

                if (
                    replacementConfig.confirmOverwrite
                    && !window.confirm(replacementConfig.confirmOverwrite)
                ) {
                    return;
                }

                $subject.val(template.subject || '').trigger('input');
                setEditorBody(template.body || '');
            });
            updateTemplateButton();
        }
    });
})(jQuery);
