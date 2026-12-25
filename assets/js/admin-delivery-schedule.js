(function ($) {
    'use strict';

    $(function () {
        var $frequency = $('#ppnotif-digest-frequency');
        var $digestFields = $('.ppnotif-delivery-schedule__digest-fields');
        var $digestNotice = $('.ppnotif-delivery-schedule__digest-notice');
        var $followups = $('.ppnotif-delivery-schedule__followups');
        var $reminderToggle = $('#ppnotif-reminder-enabled');
        var $reminderFields = $('.ppnotif-delivery-schedule__reminder-fields');
        var $escalationToggle = $('#ppnotif-escalation-enabled');
        var $escalationFields = $('.ppnotif-delivery-schedule__escalation-fields');
        var $queue = $('.ppnotif-delivery-schedule__queue');
        var $sendNow = $('#ppnotif-send-digests-now');
        var $queueSummary = $('#ppnotif-digest-queue-summary');
        var $queueNotice = $('#ppnotif-digest-queue-notice');
        var $queueSpinner = $queue.find('.spinner');

        if (!$frequency.length) {
            return;
        }

        function updateDigest() {
            var digestEnabled = $frequency.val() !== 'none';

            $digestFields.toggle(digestEnabled);
            $digestNotice.toggle(digestEnabled);
            // The follow-up fields stay editable (their values are kept), so the
            // container only gets a class; the digest notice explains the state.
            $followups.toggleClass('is-inactive', digestEnabled);
        }

        function updateFollowupFields() {
            $reminderFields.toggle($reminderToggle.is(':checked'));
            $escalationFields.toggle($escalationToggle.is(':checked'));
        }

        function showQueueNotice(message, isError) {
            $queueNotice
                .text(message)
                .toggleClass('notice-error', isError)
                .toggleClass('notice-success', !isError)
                .addClass('notice inline');
        }

        function sendQueuedDigests() {
            var settings = window.publishpressNotificationsDeliverySchedule;

            if ($sendNow.attr('aria-disabled') === 'true') {
                return;
            }

            if (
                !settings
                || !window.confirm(settings.messages.confirm)
            ) {
                return;
            }

            // aria-disabled instead of disabled keeps keyboard focus on the button.
            $sendNow.attr('aria-disabled', 'true');
            $queueSpinner.addClass('is-active');
            $queue.attr('aria-busy', 'true');
            showQueueNotice(settings.messages.working, false);

            $.post(settings.ajaxUrl, {
                action: settings.action,
                nonce: settings.nonce,
                workflow_id: $queue.data('workflow-id')
            }).done(function (response) {
                if (!response || !response.success) {
                    var responseMessage = response && response.data && response.data.message
                        ? response.data.message
                        : settings.messages.error;
                    showQueueNotice(responseMessage, true);
                    return;
                }

                $queueSummary.text(response.data.summary);

                if (!response.data.hasQueuedDeliveries) {
                    var sendNowHadFocus = document.activeElement === $sendNow[0];

                    $sendNow.prop('hidden', true);

                    // The focused button has gone: move focus to the queue summary.
                    if (sendNowHadFocus) {
                        $queueSummary.attr('tabindex', '-1').trigger('focus');
                    }
                } else {
                    $sendNow.prop('hidden', false);
                }
                showQueueNotice(response.data.message, false);
            }).fail(function (xhr) {
                var message = settings.messages.error;

                if (
                    xhr.responseJSON
                    && xhr.responseJSON.data
                    && xhr.responseJSON.data.message
                ) {
                    message = xhr.responseJSON.data.message;
                }

                showQueueNotice(message, true);
            }).always(function () {
                $sendNow.removeAttr('aria-disabled');
                $queueSpinner.removeClass('is-active');
                $queue.removeAttr('aria-busy');
            });
        }

        $frequency.on('change', updateDigest);
        $reminderToggle.on('change', updateFollowupFields);
        $escalationToggle.on('change', updateFollowupFields);
        $sendNow.on('click', sendQueuedDigests);

        updateDigest();
        updateFollowupFields();
    });
})(jQuery);
