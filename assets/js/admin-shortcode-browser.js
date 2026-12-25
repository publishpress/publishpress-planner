(function () {
    'use strict';

    var config = window.publishpressNotificationsShortcodeBrowser || {};
    var messages = config.messages || {};
    var modal;
    var dialog;
    var searchInput;
    var status;
    var emptyState;
    var targetNotice;
    var activeFilter = 'all';
    var activeTarget = null;
    var opener = null;
    var editorBookmark = null;

    function getTargetEditor() {
        if (
            ! activeTarget
            || ! window.tinymce
            || 'function' !== typeof window.tinymce.get
        ) {
            return null;
        }

        return window.tinymce.get(activeTarget.id);
    }

    function getFocusableElements() {
        return Array.prototype.slice.call(
            dialog.querySelectorAll(
                'button:not([disabled]):not([hidden]), input:not([disabled]):not([hidden]), ' +
                '[href]:not([hidden]), [tabindex]:not([tabindex="-1"]):not([hidden])'
            )
        ).filter(function (element) {
            return ! element.closest('[hidden]');
        });
    }

    function announce(message) {
        status.textContent = '';
        window.setTimeout(function () {
            status.textContent = message;
        }, 20);
    }

    function speak(message) {
        if (window.wp && window.wp.a11y && 'function' === typeof window.wp.a11y.speak) {
            window.wp.a11y.speak(message);
        } else {
            announce(message);
        }
    }

    function getResultMessage(count) {
        if (0 === count) {
            return messages.noResults || 'No shortcodes found.';
        }

        if (1 === count) {
            return messages.oneResult || '1 shortcode found.';
        }

        return (messages.manyResults || '%d shortcodes found.').replace('%d', count);
    }

    function selectFilter(filter) {
        activeFilter = filter;

        modal.querySelectorAll('[data-ppnotif-shortcode-filter]').forEach(function (button) {
            var isActive = button.getAttribute('data-ppnotif-shortcode-filter') === filter;

            button.classList.toggle('is-active', isActive);
            button.setAttribute('aria-pressed', isActive ? 'true' : 'false');
        });

        updateResults();
    }

    function updateResults() {
        var query = searchInput.value.trim().toLowerCase();
        var visibleCount = 0;

        modal.querySelectorAll('[data-ppnotif-shortcode-group]').forEach(function (group) {
            var groupKey = group.getAttribute('data-ppnotif-shortcode-group');
            var groupMatches = 'all' === activeFilter || groupKey === activeFilter;
            var groupVisibleCount = 0;

            group.querySelectorAll('[data-ppnotif-shortcode-item]').forEach(function (item) {
                var searchText = item.getAttribute('data-ppnotif-shortcode-search').toLowerCase();
                var isVisible = groupMatches && (-1 !== searchText.indexOf(query));

                item.hidden = ! isVisible;
                if (isVisible) {
                    groupVisibleCount++;
                    visibleCount++;
                }
            });

            group.hidden = 0 === groupVisibleCount;
        });

        emptyState.hidden = 0 !== visibleCount;
        announce(getResultMessage(visibleCount));
    }

    function openBrowser(button) {
        var targetId = button.getAttribute('data-ppnotif-shortcode-target');
        var targetLabel = button.getAttribute('data-ppnotif-shortcode-target-label') || '';
        var insertMessage = messages.insertInto || 'Insert into %s';

        opener = button;
        activeTarget = document.getElementById(targetId);
        editorBookmark = null;

        if (! activeTarget) {
            return;
        }

        var editor = getTargetEditor();
        if (editor && ! editor.isHidden()) {
            editorBookmark = editor.selection.getBookmark(2, true);
        }

        targetNotice.textContent = insertMessage.replace('%s', targetLabel);
        modal.hidden = false;
        document.body.classList.add('ppnotif-shortcode-browser-open');
        searchInput.value = '';
        selectFilter('all');

        window.setTimeout(function () {
            searchInput.focus();
        }, 20);
    }

    function closeBrowser(focusTarget) {
        modal.hidden = true;
        document.body.classList.remove('ppnotif-shortcode-browser-open');

        if (focusTarget && activeTarget) {
            var editor = getTargetEditor();

            if (editor && ! editor.isHidden()) {
                editor.focus();
            } else {
                activeTarget.focus();
            }
        } else if (opener) {
            opener.focus();
        }
    }

    function dispatchInputEvents(target) {
        target.dispatchEvent(new Event('input', {bubbles: true}));
        target.dispatchEvent(new Event('change', {bubbles: true}));
    }

    function insertIntoTarget(shortcode) {
        var editor = getTargetEditor();

        if (editor && ! editor.isHidden()) {
            editor.focus();
            if (editorBookmark) {
                editor.selection.moveToBookmark(editorBookmark);
            }
            editor.execCommand('mceInsertContent', false, shortcode);
            editor.save();
            dispatchInputEvents(activeTarget);
        } else if (activeTarget) {
            var start = 'number' === typeof activeTarget.selectionStart
                ? activeTarget.selectionStart
                : activeTarget.value.length;
            var end = 'number' === typeof activeTarget.selectionEnd
                ? activeTarget.selectionEnd
                : start;

            activeTarget.value = activeTarget.value.substring(0, start)
                + shortcode
                + activeTarget.value.substring(end);
            activeTarget.setSelectionRange(start + shortcode.length, start + shortcode.length);
            dispatchInputEvents(activeTarget);
        }

        closeBrowser(true);
        // The modal (and its live region) closes here, so announce through wp.a11y.
        speak(messages.inserted || 'Shortcode inserted.');
    }

    function fallbackCopy(shortcode) {
        var copyField = document.createElement('textarea');
        var copied = false;

        copyField.value = shortcode;
        copyField.setAttribute('readonly', 'readonly');
        copyField.style.position = 'fixed';
        copyField.style.opacity = '0';
        document.body.appendChild(copyField);
        copyField.select();

        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }

        document.body.removeChild(copyField);

        if (copied) {
            announce(messages.copied || 'Shortcode copied.');
        } else {
            announce(messages.copyError || 'The shortcode could not be copied.');
        }
    }

    function copyShortcode(shortcode) {
        if (navigator.clipboard && 'function' === typeof navigator.clipboard.writeText) {
            navigator.clipboard.writeText(shortcode).then(function () {
                announce(messages.copied || 'Shortcode copied.');
            }).catch(function () {
                fallbackCopy(shortcode);
            });
            return;
        }

        fallbackCopy(shortcode);
    }

    function trapFocus(event) {
        var focusable;
        var first;
        var last;

        if ('Escape' === event.key) {
            event.preventDefault();
            closeBrowser(false);
            return;
        }

        if ('Tab' !== event.key) {
            return;
        }

        focusable = getFocusableElements();
        if (! focusable.length) {
            event.preventDefault();
            dialog.focus();
            return;
        }

        first = focusable[0];
        last = focusable[focusable.length - 1];

        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (! event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    }

    function placeEditorButtons() {
        document.querySelectorAll('[data-ppnotif-shortcode-editor-button]').forEach(function (button) {
            var targetId = button.getAttribute('data-ppnotif-shortcode-target');
            var editorTools = document.getElementById('wp-' + targetId + '-editor-tools');
            var mediaButtons;
            var editorTabs;
            var placeholder;

            if (! editorTools) {
                return;
            }

            mediaButtons = document.getElementById('wp-' + targetId + '-media-buttons');
            if (! mediaButtons) {
                mediaButtons = document.createElement('div');
                mediaButtons.id = 'wp-' + targetId + '-media-buttons';
                mediaButtons.className = 'wp-media-buttons';
                editorTabs = editorTools.querySelector('.wp-editor-tabs');
                editorTools.insertBefore(mediaButtons, editorTabs || editorTools.firstChild);
            }

            placeholder = button.closest('.ppnotif-shortcode-editor-button-row');
            mediaButtons.appendChild(button);

            if (placeholder) {
                placeholder.remove();
            }
        });
    }

    function init() {
        modal = document.getElementById('ppnotif-shortcode-browser');
        if (! modal) {
            return;
        }

        dialog = modal.querySelector('.ppnotif-shortcode-browser__dialog');
        searchInput = document.getElementById('ppnotif-shortcode-search');
        status = modal.querySelector('.ppnotif-shortcode-browser__status');
        emptyState = modal.querySelector('.ppnotif-shortcode-browser__empty');
        targetNotice = modal.querySelector('[data-ppnotif-shortcode-target-notice]');

        placeEditorButtons();

        document.addEventListener('click', function (event) {
            var button = event.target.closest(
                '[data-ppnotif-open-shortcode-browser]'
            );

            if (! button) {
                return;
            }

            event.preventDefault();
            openBrowser(button);
        });

        modal.querySelectorAll('[data-ppnotif-shortcode-close]').forEach(function (button) {
            button.addEventListener('click', function () {
                closeBrowser(false);
            });
        });

        modal.querySelectorAll('[data-ppnotif-shortcode-filter]').forEach(function (button) {
            button.addEventListener('click', function () {
                selectFilter(button.getAttribute('data-ppnotif-shortcode-filter'));
            });
        });

        modal.querySelectorAll('[data-ppnotif-shortcode-insert]').forEach(function (button) {
            button.addEventListener('click', function () {
                insertIntoTarget(button.getAttribute('data-ppnotif-shortcode-insert'));
            });
        });

        modal.querySelectorAll('[data-ppnotif-shortcode-copy]').forEach(function (button) {
            button.addEventListener('click', function () {
                copyShortcode(button.getAttribute('data-ppnotif-shortcode-copy'));
            });
        });

        searchInput.addEventListener('input', updateResults);
        dialog.addEventListener('keydown', trapFocus);
    }

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
