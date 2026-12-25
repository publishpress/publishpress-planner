(function ($) {
    'use strict';

    $(function () {
        var $roleRecipient = $('#ppnotif-template-recipient-role');
        var $rolesField = $('#ppnotif-template-roles-field');
        var $rolesSelect = $('#ppnotif-template-roles');
        var rolesEnhanced = false;

        if (!$roleRecipient.length || !$rolesField.length || !$rolesSelect.length) {
            return;
        }

        function toggleRolesField() {
            var showRoles = $roleRecipient.is(':checked');
            $rolesField.prop('hidden', !showRoles);
            $rolesSelect.prop('disabled', !showRoles);

            if (showRoles && !rolesEnhanced && typeof $.fn.pp_select2 === 'function') {
                $rolesSelect.pp_select2({
                    closeOnSelect: false,
                    placeholder: workflowTemplatesData.rolesPlaceholder,
                    width: '100%'
                });
                rolesEnhanced = true;
            }
        }

        $roleRecipient.on('change', toggleRolesField);
        toggleRolesField();
    });
})(jQuery);
