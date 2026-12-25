(function () {
    'use strict';

    document.addEventListener('click', function (event) {
        var button = event.target.closest(
            '.publishpress-notifications-workflow-restore, .publishpress-notifications-workflow-delete'
        );
        if (!button) {
            return;
        }

        var confirmation = button.getAttribute('data-confirm');
        if (confirmation && !window.confirm(confirmation)) {
            event.preventDefault();
            return;
        }

        event.preventDefault();

        var form = document.createElement('form');
        form.method = 'post';
        form.action = button.getAttribute('data-endpoint');
        form.style.display = 'none';

        [
            ['action', button.getAttribute('data-action')],
            ['workflow_id', button.getAttribute('data-workflow-id')],
            ['revision_id', button.getAttribute('data-revision-id')],
            ['_wpnonce', button.getAttribute('data-nonce')],
        ].forEach(function (field) {
            var input = document.createElement('input');
            input.type = 'hidden';
            input.name = field[0];
            input.value = field[1];
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
    });
})();
