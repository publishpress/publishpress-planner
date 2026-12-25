(function ($) {
    'use strict';

    $(function () {
        var $container = $('.ppnotif-preview-test');

        if (!$container.length || typeof publishpressNotificationsPreviewTest === 'undefined') {
            return;
        }

        var $buttons = $('#ppnotif-preview-button, #ppnotif-test-button');
        var $spinner = $container.find('.spinner');
        var $notice = $('#ppnotif-preview-notice');
        var $result = $('#ppnotif-preview-result');
        var $event = $('#ppnotif-preview-event');
        var $contentControl = $('[data-ppnotif-preview-content-control]');
        var $content = $('#ppnotif-preview-post');
        var previewFrame = document.getElementById('ppnotif-preview-body');

        function updateContentControl() {
            var requiresContent = $event.find(':selected').data('requires-content') !== 0;

            $contentControl.prop('hidden', !requiresContent);
            $content.prop('disabled', !requiresContent);
        }

        // aria-disabled (with the click guard in run()) instead of disabled,
        // so the button keeps keyboard focus while the request runs.
        function setBusy(isBusy) {
            if (isBusy) {
                $buttons.attr('aria-disabled', 'true');
            } else {
                $buttons.removeAttr('aria-disabled');
            }
            $spinner.toggleClass('is-active', isBusy);
        }

        function isBusy() {
            return $buttons.filter('[aria-disabled="true"]').length > 0;
        }

        function escapeAttribute(value) {
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/"/g, '&quot;')
                .replace(/</g, '&lt;');
        }

        // The preview document uses the admin screen's language and direction.
        function getHtmlOpenTag() {
            var root = document.documentElement,
                lang = root.getAttribute('lang') || '',
                dir = root.getAttribute('dir') || '',
                tag = '<html';

            if (lang) {
                tag += ' lang="' + escapeAttribute(lang) + '"';
            }
            if (dir) {
                tag += ' dir="' + escapeAttribute(dir) + '"';
            }

            return tag + '>';
        }

        function showNotice(message, isError) {
            $notice
                .text(message)
                .toggleClass('notice-error', isError)
                .toggleClass('notice-success', !isError)
                .addClass('notice inline');
        }

        function showResult(data) {
            $('#ppnotif-preview-result-event').text(data.event || '');
            $('#ppnotif-preview-result-recipient').text(data.recipient || '');
            $('#ppnotif-preview-result-subject').text(
                data.subject || publishpressNotificationsPreviewTest.messages.noSubject
            );
            $('#ppnotif-preview-result-format').text(data.format || '');
            $('#ppnotif-preview-result-from').text(
                data.from || publishpressNotificationsPreviewTest.messages.notSet
            );
            $('#ppnotif-preview-result-reply-to').text(
                data.replyTo || publishpressNotificationsPreviewTest.messages.notSet
            );
            $('#ppnotif-preview-result-cc').text(
                data.cc || publishpressNotificationsPreviewTest.messages.notSet
            );
            $('#ppnotif-preview-result-bcc').text(
                data.bcc || publishpressNotificationsPreviewTest.messages.notSet
            );

            previewFrame.srcdoc = [
                '<!doctype html>' + getHtmlOpenTag() + '<head><meta charset="utf-8">',
                '<meta name="viewport" content="width=device-width, initial-scale=1">',
                '<style>body{box-sizing:border-box;margin:0;padding:20px;',
                'font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;',
                'color:#1d2327;overflow-wrap:anywhere}img{max-width:100%;height:auto}',
                'table{max-width:100%}</style></head><body>',
                data.body || '',
                '</body></html>'
            ].join('');

            $result.prop('hidden', false);
        }

        function run(action) {
            if (isBusy()) {
                return;
            }

            setBusy(true);
            showNotice(publishpressNotificationsPreviewTest.messages.working, false);

            $.post(publishpressNotificationsPreviewTest.ajaxUrl, {
                action: action,
                nonce: publishpressNotificationsPreviewTest.nonce,
                workflow_id: $container.data('workflow-id'),
                sample_post_id: $content.prop('disabled') ? 0 : $content.val(),
                receiver_user_id: $('#ppnotif-preview-recipient').val(),
                event: $('#ppnotif-preview-event').val()
            }).done(function (response) {
                if (!response || !response.success) {
                    var message = response && response.data && response.data.message
                        ? response.data.message
                        : publishpressNotificationsPreviewTest.messages.error;
                    showNotice(message, true);
                    return;
                }

                showResult(response.data);
                showNotice(response.data.message, false);
            }).fail(function (xhr) {
                var message = publishpressNotificationsPreviewTest.messages.error;

                if (
                    xhr.responseJSON
                    && xhr.responseJSON.data
                    && xhr.responseJSON.data.message
                ) {
                    message = xhr.responseJSON.data.message;
                }

                showNotice(message, true);
            }).always(function () {
                setBusy(false);
            });
        }

        $('#ppnotif-preview-button').on('click', function () {
            run(publishpressNotificationsPreviewTest.actions.preview);
        });

        $('#ppnotif-test-button').on('click', function () {
            run(publishpressNotificationsPreviewTest.actions.test);
        });

        $event.on('change', updateContentControl);
        updateContentControl();
    });
})(jQuery);
