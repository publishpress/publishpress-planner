jQuery(function ($) {
    var __ = wp.i18n.__;

    $('.filter-posts').pp_select2({
        placeholder: ppNotifLog.text.allPosts,
        allowClear: true,
        ajax: {
            url: ajaxurl,
            dataType: 'json',
            delay: 250,
            data: function (params) {
                var query = {
                    search: params.term,
                    page: params.page || 1,
                    action: 'publishpress_search_post',
                    nonce: ppNotifLog.nonce
                };

                return query;
            }
        }
    });

    $('.filter-workflows').pp_select2({
        placeholder: ppNotifLog.text.allWorkflows,
        allowClear: true,
        ajax: {
            url: ajaxurl,
            dataType: 'json',
            delay: 250,
            data: function (params) {
                var query = {
                    search: params.term,
                    page: params.page || 1,
                    action: 'publishpress_search_workflow',
                    nonce: ppNotifLog.nonce
                };

                return query;
            }
        }
    });

    $('.filter-actions').pp_select2({
        placeholder: ppNotifLog.text.allActions,
        allowClear: true
    });

    $('.filter-channels').pp_select2({
        placeholder: ppNotifLog.text.allChannels,
        allowClear: true
    });

    $('.filter-statuses').pp_select2({
        placeholder: ppNotifLog.text.allStatuses,
        allowClear: true
    });

    /* Select2 hides the labelled select, so name its focusable replacement. */
    $('.filter-posts, .filter-workflows, .filter-actions, .filter-channels, .filter-statuses')
        .each(function () {
            var $select = $(this);
            var labelId = $select.attr('id') + '-label';

            $select.next('.pp_select2-container')
                .find('.pp_select2-selection')
                .attr('aria-labelledby', labelId);
        });

    $('.view-log').on('click', function (event) {
        event.preventDefault();
        var $opener = $(event.currentTarget);
        var $dialog = $('<div class="notif-log-modal">Test!</div>');
        var notificationId = $opener.data('id');
        var receiver = $opener.data('receiver');
        var receiverText = $opener.data('receiver-text');
        var channel = $opener.data('channel');


        $('body').append($dialog);

        $dialog.text(ppNotifLog.text.loading);

        $dialog.dialog({
            title: ppNotifLog.text.dialogTitle + ': ' + notificationId + ' ' + __('for', 'publishpress') + ' ' + receiverText + ' ' + __('by', 'publishpress') + ' ' + channel,
            dialogClass: 'wp-dialog',
            autoOpen: false,
            draggable: true,
            width: '70%',
            modal: true,
            resizable: false,
            closeOnEscape: true,
            position: {
                my: 'center',
                at: 'center',
                of: window
            },
            open: function () {
                // close dialog by clicking the overlay behind it
                $('.ui-widget-overlay').bind('click', function () {
                    $dialog.dialog('close');
                });
            },
            create: function () {
                // style fix for WordPress admin
                $('.ui-dialog-titlebar-close').addClass('ui-button');
            },
            close: function () {
                $dialog.dialog('destroy').remove();
                $opener.trigger('focus');
            }
        });

        $dialog.dialog('open');

        $dialog.load(ajaxurl, {
            nonce: ppNotifLog.nonce,
            action: 'publishpress_view_notification',
            id: notificationId,
            receiver: receiver,
            channel: channel
        }, function () {
            if (!$dialog.hasClass('ui-dialog-content')) {
                return;
            }

            $dialog.dialog("option", "position", {my: "center", at: "center", of: window});
        });
    });

    $('.filter-date-begin').datepicker();
    $('.filter-date-end').datepicker();

    $('.publishpress-notifications-log-page .slide-closed-text').on('click', function () {
        var $button = $(this);
        var $content = $button.next('.slide');
        var expanded = 'true' === $button.attr('aria-expanded');

        $button.attr('aria-expanded', expanded ? 'false' : 'true');
        $button.find('.slide-closed-label').text(
            expanded ? $button.data('show-label') : $button.data('hide-label')
        );

        if (expanded) {
            $content.slideUp(function () {
                $content.attr('hidden', true);
            });
        } else {
            $content.removeAttr('hidden').hide().slideDown();
        }
    });
});
