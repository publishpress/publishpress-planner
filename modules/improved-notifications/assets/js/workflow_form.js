/**
 * @package PublishPress
 * @author PublishPress
 *
 * Copyright (c) 2022 PublishPress
 *
 * This file is part of PublishPress
 *
 * PublishPress is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * PublishPress is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with PublishPress.  If not, see <http://www.gnu.org/licenses/>.
 */
(function ($) {
    $(function () {
        function setupFieldFilters(name) {
            // "When the content is moved to a new status"'s filters
            if ($('#publishpress_notif_' + name).length > 0) {
                var $chkb = $('#publishpress_notif_' + name),
                    $filters = $('.publishpress_notif_' + name + '_filters');

                // Add event to the checkbox
                $chkb.on('change', function () {
                    if ($chkb.is(':checked')) {
                        $filters.show();
                        $filters.find('select').multipleSelect('refresh');
                    } else {
                        $filters.hide();
                    }
                });
            }
        }

        // Make this method public for add-ons.
        window.publishpressSetupFieldFilters = setupFieldFilters;

        setupFieldFilters('event_post_save');
        setupFieldFilters('event_content_post_type');
        setupFieldFilters('event_content_category');
        setupFieldFilters('event_content_taxonomy');
        setupFieldFilters('event_content_custom_field');
        setupFieldFilters('event_taxonomy_update');
        setupFieldFilters('event_post_meta_change');
        setupFieldFilters('event_user_meta_change');
        setupFieldFilters('user');
        setupFieldFilters('role');
        setupFieldFilters('group');
        setupFieldFilters('email_address');
        setupFieldFilters('custom_field_email');

        function setupEventSelector() {
            var $selector = $('#publishpress-notifications-event-selector'),
                $eventInputs = $(
                    '#psppno-workflow-metabox-section-event input[type="checkbox"]'
                    + '[name="publishpress_notif[event][]"]'
                ),
                $eventLabels = $();

            if ($selector.length === 0 || $eventInputs.length === 0) {
                return;
            }

            $eventInputs.each(function () {
                var $input = $(this),
                    $label = $('label[for="' + this.id + '"]').first();

                $('<option>')
                    .val($input.val())
                    .text($.trim($label.text()) || $input.val())
                    .prop('selected', $input.is(':checked'))
                    .appendTo($selector);

                $eventLabels = $eventLabels.add($label);
            });

            $selector.on('change.publishpressNotificationsEvents', function () {
                var selected = $(this).val() || [];

                $eventInputs.each(function () {
                    var $input = $(this),
                        isSelected = $.inArray($input.val(), selected) !== -1;

                    if ($input.is(':checked') !== isSelected) {
                        $input.prop('checked', isSelected).trigger('change');
                    }
                });
            });

            /* Keep the original controls usable if Select2 cannot initialize. */
            if (typeof $.fn.pp_select2 !== 'function') {
                $selector.remove();
                return;
            }

            try {
                $selector.removeAttr('hidden').pp_select2({
                    closeOnSelect: false,
                    placeholder: workflowFormData.messages.selectEventsPlaceholder,
                    width: '100%'
                });
            } catch (error) {
                $selector.next('.pp_select2-container').remove();
                $selector.remove();
                return;
            }

            $eventInputs.addClass('publishpress-notifications-event-source-field');
            $eventLabels.addClass('publishpress-notifications-event-source-label');

            $eventInputs.on('change.publishpressNotificationsEventSelector', function () {
                var selected = $eventInputs.filter(':checked').map(function () {
                    return this.value;
                }).get();

                $selector.val(selected).trigger('change.pp_select2');
            });
        }

        function setupRecipientExclusions() {
            var $toggle = $('#publishpress-notifications-exclusions-toggle'),
                $panel = $('#publishpress-notifications-exclusions-panel'),
                $fields = $panel.find('select, textarea');

            if ($toggle.length === 0 || $panel.length === 0) {
                return;
            }

            function updateExclusions() {
                var isEnabled = $toggle.is(':checked');

                $panel.prop('hidden', !isEnabled);
                $fields.prop('disabled', !isEnabled);

                $panel.find('select').each(function () {
                    var $select = $(this);

                    if ($select.data('multipleSelect')) {
                        $select.multipleSelect(isEnabled ? 'enable' : 'disable');
                    }
                });
            }

            $toggle.on('change.publishpressNotificationsExclusions', updateExclusions);
            updateExclusions();
        }

        setupEventSelector();
        setupRecipientExclusions();

        $('[data-ppnotif-custom-field-operator]').each(function () {
            var $operator = $(this);
            var $valueRow = $operator.closest('.ppnotif-custom-field-controls')
                .find('[data-ppnotif-custom-field-value]');

            function updateCustomFieldValueVisibility() {
                var operator = $operator.val();
                var requiresValue = ['any', 'is_empty', 'is_not_empty'].indexOf(operator) === -1;

                $valueRow.prop('hidden', !requiresValue);
            }

            $operator.on('change', updateCustomFieldValueVisibility);
            updateCustomFieldValueVisibility();
        });

        function getEditor() {
            var editor = tinymce.activeEditor;

            for (var editorIndex = 0; editorIndex < tinymce.editors.length; editorIndex++) {
                if (tinymce.editors[editorIndex].id === 'input_id') {
                    return tinymce.editors[editorIndex];
                }
            }

            return editor;
        }

        function getEditorContent() {
            var editor = getEditor();
            var content = '';

            if (editor !== null) {
                content = editor.getContent();
            } else {
                content = $('#input_id').val();
            }

            return content.trim();
        }

        // List search
        $('.publishpress-filter-checkbox-list select').multipleSelect({
            filter: true,
            filterPlaceholder: workflowFormData.messages.listSearchPlaceholder || 'Search',
            filterLabel: workflowFormData.messages.listSearchLabel || 'Search the list'
        });

        /**
         * The elements that carry a field's state: the field and, for a select
         * replaced by a widget, the widget's focusable control.
         */
        function getFieldTargets($field) {
            var $targets = $field;

            $field.each(function () {
                var $this = $(this);

                $targets = $targets
                    .add($this.next('.ms-parent').find('.ms-choice'))
                    .add($this.next('.pp_select2-container, .select2-container').find('.pp_select2-selection, .select2-selection'));
            });

            return $targets;
        }

        function markFieldInvalid($fields, messageId) {
            $fields.each(function () {
                var $field = $(this);

                getFieldTargets($field).each(function () {
                    var $target = $(this),
                        describedBy = ($target.attr('aria-describedby') || '').split(/\s+/).filter(Boolean);

                    if (describedBy.indexOf(messageId) === -1) {
                        describedBy.push(messageId);
                    }

                    $target.attr('aria-invalid', 'true')
                        .attr('aria-describedby', describedBy.join(' '));
                });

                $field.attr('data-publishpress-notifications-invalid', '1');
            });
        }

        function clearFieldErrors($fields) {
            $fields.each(function () {
                var $field = $(this);

                getFieldTargets($field).each(function () {
                    var $target = $(this),
                        describedBy = ($target.attr('aria-describedby') || '').split(/\s+/).filter(function (id) {
                            return id && id.indexOf('publishpress-notifications-error-') !== 0;
                        });

                    $target.removeAttr('aria-invalid');
                    if (describedBy.length) {
                        $target.attr('aria-describedby', describedBy.join(' '));
                    } else {
                        $target.removeAttr('aria-describedby');
                    }
                });

                $field.removeAttr('data-publishpress-notifications-invalid');
            });
        }

        // Clear a field's error state as soon as it is changed.
        $('form#post').on(
            'input change',
            '[data-publishpress-notifications-invalid]',
            function () {
                var $field = $(this);

                // A checkbox's value is never empty, so it counts as fixed only once checked.
                var filled = $field.is(':checkbox, :radio')
                    ? $field.is(':checked')
                    : $.trim(String($field.val() || '')) !== '';

                if (filled) {
                    clearFieldErrors($field);
                }
            }
        );

        // Form validation
        $('form#post').on('submit', function (event) {
            var selected,
                sections = ['event', 'event_content'],
                errors = [];

            /**
             * Record a validation message and the field(s) it refers to.
             *
             * @param {string} message
             * @param {jQuery} [$fields]
             */
            function addError(message, $fields) {
                errors.push({text: message, $fields: $fields && $fields.length ? $fields : $()});
            }

            clearFieldErrors($('form#post [data-publishpress-notifications-invalid]'));

            /**
             * Set the validation status to the given section.
             *
             * @param section
             * @param status
             */
            function set_validation_status(section, status) {
                var selector = '#psppno-workflow-metabox-section-' + section + ' .psppno_workflow_metabox_section_header';

                if (status) {
                    $(selector).removeClass('invalid')
                        .find('.publishpress-notifications-section-error').remove();
                } else {
                    $(selector).addClass('invalid');
                    if ($(selector).find('.publishpress-notifications-section-error').length === 0) {
                        $(selector).append(
                            $('<span class="publishpress-notifications-section-error"></span>')
                                .append('<span class="dashicons dashicons-warning" aria-hidden="true"></span> ')
                                .append(document.createTextNode(
                                    workflowFormData.messages.sectionHasErrors || '(has errors)'
                                ))
                        );
                    }
                }
            }

            function set_tooltip(section) {
                var selector = '#psppno-workflow-metabox-section-' + section + ' .psppno_workflow_metabox_section_header';

                $(selector).tooltip();
            }

            // Check the Event and Event Content sections
            $.each(sections, function (index, section) {
                // Check if the "When" and "Which content" filter has at least one selected option.
                selected = $('[name="publishpress_notif[' + section + '][]"]:checked').length;

                if (selected === 0) {
                    set_validation_status(section, false);

                    addError(workflowFormData.messages['selectAllIn_' + section]);
                } else {
                    set_validation_status(section, true);
                }
            });

            var $selectedEvents = $('[name="publishpress_notif[event][]"]:checked');
            var hasSystemEvent = $selectedEvents.filter(
                '[data-event-scope="system"]'
            ).length > 0;
            var hasContentEvent = $selectedEvents.filter(function () {
                return $(this).data('event-scope') !== 'system';
            }).length > 0;
            var systemScopeSelected = $(
                '#publishpress_notif_event_content_system:checked'
            ).length > 0;
            var contentScopeSelected = $(
                '[name="publishpress_notif[event_content][]"]:checked'
            ).not('#publishpress_notif_event_content_system').length > 0;

            if (hasSystemEvent && !systemScopeSelected) {
                set_validation_status('event_content', false);
                addError(workflowFormData.messages.selectSystemScope, $('#publishpress_notif_event_content_system'));
            }

            if (hasContentEvent && !contentScopeSelected) {
                set_validation_status('event_content', false);
                addError(workflowFormData.messages.selectContentScope);
            }

            // Check if any status was selected for "moving to new status"
            if ($('#publishpress_notif_event_post_save:checked').length > 0) {
                if ($('#publishpress_notif_event_post_save_filters_post_status_from').val() == null
                    || $('#publishpress_notif_event_post_save_filters_post_status_to').val() == null) {

                    set_validation_status('event', false);

                    if ($('#publishpress_notif_event_post_save_filters_post_status_from').val() == null) {
                        addError(workflowFormData.messages['selectAPreviousStatus'], $('#publishpress_notif_event_post_save_filters_post_status_from'));
                    }

                    if ($('#publishpress_notif_event_post_save_filters_post_status_to').val() == null) {
                        addError(workflowFormData.messages['selectANewStatus'], $('#publishpress_notif_event_post_save_filters_post_status_to'));
                    }
                } else {
                    set_validation_status('event', true);
                }
            }

            // Check the custom-field-change event settings.
            if ($('#publishpress_notif_event_post_meta_change:checked').length > 0) {
                var customFieldEventKey = $('#publishpress_notif_event_post_meta_change_filters_custom_field_key');
                var customFieldEventChanges = $(
                    '[name="publishpress_notif[event_post_meta_change_filters][custom_field][change_types][]"]:checked'
                );
                var customFieldEventOperator = $(
                    '#publishpress_notif_event_post_meta_change_filters_custom_field_operator'
                ).val();
                var customFieldEventValue = $(
                    '#publishpress_notif_event_post_meta_change_filters_custom_field_value'
                );
                var customFieldEventNeedsValue = [
                    'any',
                    'is_empty',
                    'is_not_empty'
                ].indexOf(customFieldEventOperator) === -1;

                if (customFieldEventKey.val().trim() === '') {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.enterCustomFieldName, customFieldEventKey);
                }

                if (customFieldEventChanges.length === 0) {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.selectCustomFieldChange);
                }

                if (customFieldEventNeedsValue && customFieldEventValue.val().trim() === '') {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.enterCustomFieldValue, customFieldEventValue);
                }
            }

            // Check the user custom-field-change event settings.
            if ($('#publishpress_notif_event_user_meta_change:checked').length > 0) {
                var userCustomFieldEventKey = $(
                    '#publishpress_notif_event_user_meta_change_filters_custom_field_key'
                );
                var userCustomFieldEventChanges = $(
                    '[name="publishpress_notif[event_user_meta_change_filters][custom_field][change_types][]"]:checked'
                );
                var userCustomFieldEventOperator = $(
                    '#publishpress_notif_event_user_meta_change_filters_custom_field_operator'
                ).val();
                var userCustomFieldEventValue = $(
                    '#publishpress_notif_event_user_meta_change_filters_custom_field_value'
                );
                var userCustomFieldEventNeedsValue = [
                    'any',
                    'is_empty',
                    'is_not_empty'
                ].indexOf(userCustomFieldEventOperator) === -1;

                if (userCustomFieldEventKey.val().trim() === '') {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.enterCustomFieldName, userCustomFieldEventKey);
                }

                if (userCustomFieldEventChanges.length === 0) {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.selectCustomFieldChange);
                }

                if (
                    userCustomFieldEventNeedsValue
                    && userCustomFieldEventValue.val().trim() === ''
                ) {
                    set_validation_status('event', false);
                    addError(workflowFormData.messages.enterCustomFieldValue, userCustomFieldEventValue);
                }
            }

            // Check if any post type was selected (if checked)
            if ($('#publishpress_notif_event_content_post_type:checked').length > 0) {
                if ($('#publishpress_notif_event_content_post_type_filters_post_type').val() == null) {
                    set_validation_status('event_content', false);

                    addError(workflowFormData.messages['selectPostType'], $('#publishpress_notif_event_content_post_type_filters_post_type'));
                } else {
                    set_validation_status('event_content', true);
                }
            }

            // Check if any category was selected (if checked)
            if ($('#publishpress_notif_event_content_category:checked').length > 0) {
                if ($('#publishpress_notif_event_content_category_filters_category').val() == null) {
                    set_validation_status('event_content', false);

                    addError(workflowFormData.messages['selectCategory'], $('#publishpress_notif_event_content_category_filters_category'));
                } else {
                    set_validation_status('event_content', true);
                }
            }

            // Check if any taxonomy was selected (if checked)
            if ($('#publishpress_notif_event_content_taxonomy:checked').length > 0) {
                if ($('#publishpress_notif_event_content_taxonomy_filters_term').val() == null) {
                    set_validation_status('event_content', false);

                    addError(workflowFormData.messages['selectTaxonomy'], $('#publishpress_notif_event_content_taxonomy_filters_term'));
                } else {
                    set_validation_status('event_content', true);
                }
            }

            // Check the current custom-field content condition.
            if ($('#publishpress_notif_event_content_custom_field:checked').length > 0) {
                var customFieldConditionKey = $(
                    '#publishpress_notif_event_content_custom_field_filters_custom_field_key'
                );
                var customFieldConditionOperator = $(
                    '#publishpress_notif_event_content_custom_field_filters_custom_field_operator'
                ).val();
                var customFieldConditionValue = $(
                    '#publishpress_notif_event_content_custom_field_filters_custom_field_value'
                );
                var customFieldConditionNeedsValue = [
                    'any',
                    'is_empty',
                    'is_not_empty'
                ].indexOf(customFieldConditionOperator) === -1;

                if (customFieldConditionKey.val().trim() === '') {
                    set_validation_status('event_content', false);
                    addError(workflowFormData.messages.enterCustomFieldName, customFieldConditionKey);
                }

                if (
                    customFieldConditionNeedsValue
                    && customFieldConditionValue.val().trim() === ''
                ) {
                    set_validation_status('event_content', false);
                    addError(workflowFormData.messages.enterCustomFieldValue, customFieldConditionValue);
                }
            }

            // Check the Receivers section
            if ($('#psppno-workflow-metabox-section-receiver input[type="checkbox"][name^="publishpress_notif"]:checked').length === 0) {
                set_validation_status('receiver', false);

                addError(workflowFormData.messages['selectAReceiver']);
            } else {
                set_validation_status('receiver', true);
            }

            // Check if any user was selected (if checked)
            if ($('#publishpress_notif_user:checked').length > 0) {
                if ($('#publishpress_notif_user_list').val() == null) {
                    set_validation_status('receiver', false);

                    addError(workflowFormData.messages['selectAUser'], $('#publishpress_notif_user_list'));
                } else {
                    set_validation_status('receiver', true);
                }
            }

            // Check if any role was selected (if checked)
            if ($('#publishpress_notif_role:checked').length > 0) {
                if ($('#publishpress_notif_roles').val() == null) {
                    set_validation_status('receiver', false);

                    addError(workflowFormData.messages['selectARole'], $('#publishpress_notif_roles'));
                } else {
                    set_validation_status('receiver', true);
                }
            }

            // Check if at least one valid direct email address was entered.
            if ($('#publishpress_notif_email_address:checked').length > 0) {
                var rawEmailAddresses = $('#publishpress_notif_email_address_list').val() || '';
                var emailAddresses = rawEmailAddresses.split(/[\s,;]+/).filter(Boolean);
                var validEmailAddresses = emailAddresses.filter(function (emailAddress) {
                    var emailInput = document.createElement('input');
                    emailInput.type = 'email';
                    emailInput.value = emailAddress;

                    return emailInput.checkValidity();
                });

                if (validEmailAddresses.length === 0) {
                    set_validation_status('receiver', false);
                    addError(workflowFormData.messages['selectAnEmailAddress'], $('#publishpress_notif_email_address_list'));
                }
            }

            if (
                $('#publishpress_notif_custom_field_email:checked').length > 0
                && $('#publishpress_notif_custom_field_email_key').val().trim() === ''
            ) {
                set_validation_status('receiver', false);
                addError(workflowFormData.messages.enterCustomFieldEmailKey, $('#publishpress_notif_custom_field_email_key'));
            }

            // Check the Content section
            if ($('#publishpress_notification_content_main_subject').val().trim() == ''
                || getEditorContent() === '') {
                set_validation_status('content', false);

                if ($('#publishpress_notification_content_main_subject').val().trim() == '') {
                    addError(workflowFormData.messages['setASubject'], $('#publishpress_notification_content_main_subject'));
                }

                if (getEditorContent() === '') {
                    addError(workflowFormData.messages['setABody'], $('#input_id'));
                }
            } else {
                set_validation_status('content', true);
            }

            var valid = $('form#post .invalid').length === 0;

            if (!valid) {
                if (errors.length > 0) {
                    $('#error_messages').remove();
                    var $messageBox = $(
                        '<div id="error_messages" class="notice notice-error" role="alert" tabindex="-1"></div>'
                    );
                    $('.wp-header-end').after($messageBox);

                    for (var i = 0; i < errors.length; i++) {
                        var messageId = 'publishpress-notifications-error-' + i;
                        var $element = $('<p>').attr('id', messageId).text(errors[i].text);

                        $messageBox.append($element);
                        markFieldInvalid(errors[i].$fields, messageId);
                    }

                    $messageBox.trigger('focus');
                }
            } else {
                $('#error_messages').remove();
            }

            return valid;
        });
    });
})(jQuery);
