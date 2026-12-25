(function ($) {
    'use strict';

    $(function () {
        var notifyMessages = window.publishpressNotificationsFollowLinks || {};

        function notifySpeak(message, politeness) {
            if (window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function') {
                window.wp.a11y.speak(message, politeness);
            }
        }

        function notifyShowError(message) {
            var $notice = $('<div class="notice notice-error is-dismissible publishpress-notifications-follow-error"><p></p></div>'),
                $dismiss = $('<button type="button" class="notice-dismiss"><span class="screen-reader-text"></span></button>');

            $('.publishpress-notifications-follow-error').remove();
            $notice.find('p').text(message);
            $dismiss.find('.screen-reader-text').text(notifyMessages.dismiss || 'Dismiss this notice.');
            $dismiss.on('click', function () {
                $notice.remove();
            });
            $notice.append($dismiss);

            if ($('.wp-header-end').length) {
                $('.wp-header-end').first().after($notice);
            } else {
                $('#wpbody-content .wrap').first().prepend($notice);
            }

            notifySpeak(message, 'assertive');
        }

        $('.wp-list-table, #pp-calendar-view, #pp-story-budget-wrap').on(
            'click',
            '.pp_notify_link a',
            function (event) {
                event.preventDefault();

                var $link = $(this);

                $.ajax({
                    type: 'GET',
                    url: $link.attr('href'),
                    success: function (data) {
                        if (data && 'success' === data.status) {
                            $link.attr('href', data.message.link);
                            $link.attr('title', data.message.title);
                            $link.text(data.message.text);
                            $('.publishpress-notifications-follow-error').remove();
                            // A stop_notifying link means this request started following.
                            notifySpeak(
                                String(data.message.link).indexOf('method=stop_notifying') !== -1
                                    ? notifyMessages.following
                                    : notifyMessages.notFollowing
                            );
                            return;
                        }

                        notifyShowError(
                            data && typeof data.message === 'string' && data.message !== ''
                                ? data.message
                                : notifyMessages.error
                        );
                    },
                    error: function () {
                        notifyShowError(notifyMessages.error);
                    }
                });

                return false;
            }
        );
    });
})(jQuery);
