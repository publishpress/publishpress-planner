(function ($) {
    'use strict';

    $(function () {
        var $form = $('[data-wizard-form]');
        if (!$form.length) {
            return;
        }

        var $panels = $form.find('[data-wizard-panel]');
        var $progress = $('.ppnotif-setup-wizard__progress [data-wizard-progress]');
        var $error = $form.find('[data-wizard-error]');
        var $roleRecipient = $('#ppnotif-wizard-role-recipient');
        var $rolesField = $('#ppnotif-wizard-roles-field');
        var $rolesSelect = $('#ppnotif-wizard-roles');
        var currentStep = 0;
        var rolesEnhanced = false;

        function showError(message) {
            $error.text(message).prop('hidden', false);
        }

        function clearError() {
            $error.text('').prop('hidden', true);
        }

        function toggleRoles() {
            if (!$roleRecipient.length || !$rolesField.length || !$rolesSelect.length) {
                return;
            }

            var show = $roleRecipient.is(':checked');
            $rolesField.prop('hidden', !show);
            $rolesSelect.prop('disabled', !show);

            if (show && !rolesEnhanced && typeof $.fn.pp_select2 === 'function') {
                $rolesSelect.pp_select2({
                    closeOnSelect: false,
                    placeholder: workflowSetupWizardData.rolesPlaceholder,
                    width: '100%'
                });
                rolesEnhanced = true;
            }
        }

        function updateReview() {
            var recipients = [];
            $form.find('input[name="notification[recipients][]"]:checked').each(function () {
                var label = $(this).closest('label').text().trim();
                if ('role' === this.value && $rolesSelect.length) {
                    var selectedRoles = $rolesSelect.find('option:selected').map(function () {
                        return $(this).text();
                    }).get();
                    if (selectedRoles.length) {
                        label += ': ' + selectedRoles.join(', ');
                    }
                }
                recipients.push(label);
            });

            $form.find('[data-review-title]').text($('#ppnotif-wizard-title').val());
            $form.find('[data-review-recipients]').text(recipients.join(', '));
            $form.find('[data-review-subject]').text($('#ppnotif-wizard-subject').val());
            $form.find('[data-review-channel]').text($('#ppnotif-wizard-channel option:selected').text());
        }

        function setStep(step) {
            currentStep = Math.max(0, Math.min(step, $panels.length - 1));
            $panels.each(function (index) {
                $(this).prop('hidden', index !== currentStep);
            });
            $progress.each(function (index) {
                $(this).toggleClass('is-current', index === currentStep + 1);
                $(this).toggleClass('is-complete', index < currentStep + 1);
                if (index === currentStep + 1) {
                    $(this).attr('aria-current', 'step');
                } else {
                    $(this).removeAttr('aria-current');
                }
            });
            clearError();
            if (2 === currentStep) {
                updateReview();
            }
            var $heading = $panels.eq(currentStep).find('h1').first();
            if ($heading.length) {
                $heading.attr('tabindex', '-1').trigger('focus');
            }
        }

        function validateCurrentStep() {
            var panel = $panels.get(currentStep);
            var invalid = $(panel).find(':input[required]').filter(function () {
                return !this.checkValidity();
            }).first();
            if (invalid.length) {
                invalid.get(0).reportValidity();
                return false;
            }

            if (0 === currentStep) {
                if (!$form.find('input[name="notification[recipients][]"]:checked').length) {
                    showError(workflowSetupWizardData.recipientRequired);
                    return false;
                }
                if ($roleRecipient.is(':checked') && $rolesSelect.length && !$rolesSelect.val()) {
                    showError(workflowSetupWizardData.roleRequired);
                    $rolesSelect.next('.pp_select2-container').find('.pp_select2-selection').trigger('focus');
                    return false;
                }
            }

            return true;
        }

        $form.addClass('is-enhanced');
        toggleRoles();
        if ($roleRecipient.length) {
            $roleRecipient.on('change', toggleRoles);
        }

        $form.on('click', '[data-wizard-next]', function () {
            if (validateCurrentStep()) {
                setStep(currentStep + 1);
            }
        });
        $form.on('click', '[data-wizard-back]', function () {
            setStep(currentStep - 1);
        });
        $form.on('input change', 'input, textarea, select', function () {
            if (2 === currentStep) {
                updateReview();
            }
            clearError();
        });
        $form.on('submit', function (event) {
            if (!validateCurrentStep()) {
                event.preventDefault();
            }
        });

        setStep(0);
    });
})(jQuery);
