(function () {
    'use strict';

    function toArray(items) {
        return Array.prototype.slice.call(items);
    }

    function getSelectedOption(select) {
        return select.options[select.selectedIndex] || null;
    }

    function resetRule(rule) {
        rule.querySelectorAll('input[type="text"]').forEach(function (input) {
            input.value = '';
            input.setCustomValidity('');
        });
        rule.querySelectorAll('input[type="checkbox"]').forEach(function (input) {
            input.checked = false;
        });

        var operator = rule.querySelector('[data-ppnotif-condition-operator]');
        if (operator) {
            operator.value = 'equals';
        }
    }

    function updateIndexedAttribute(element, attribute, groupIndex, ruleIndex) {
        var value = element.getAttribute(attribute);

        if (! value) {
            return;
        }

        value = value
            .replace(
                /\[groups\]\[\d+\]/g,
                '[groups][' + groupIndex + ']'
            )
            .replace(
                /ppnotif-condition-group-\d+-/g,
                'ppnotif-condition-group-' + groupIndex + '-'
            );

        if ('number' === typeof ruleIndex) {
            value = value
                .replace(
                    /\[rules\]\[\d+\]/g,
                    '[rules][' + ruleIndex + ']'
                )
                .replace(
                    /ppnotif-condition-\d+-\d+-/g,
                    'ppnotif-condition-' + groupIndex + '-' + ruleIndex + '-'
                );
        }

        element.setAttribute(attribute, value);
    }

    function updateRuleState(rule, enabled) {
        var operator = rule.querySelector('[data-ppnotif-condition-operator]');
        var option = operator ? getSelectedOption(operator) : null;
        var requiresValue = ! option
            || '0' !== option.getAttribute('data-requires-value');
        var supportsCase = option
            && '1' === option.getAttribute('data-supports-case');
        var expected = rule.querySelector('[data-ppnotif-condition-expected]');
        var caseControl = rule.querySelector('[data-ppnotif-condition-case]');
        var left = rule.querySelector('[data-ppnotif-condition-left]');
        var right = rule.querySelector('[data-ppnotif-condition-right]');

        if (expected) {
            expected.hidden = ! requiresValue;
        }
        if (caseControl) {
            caseControl.hidden = ! supportsCase;
        }
        if (left) {
            left.required = enabled;
        }
        if (right) {
            right.required = enabled && requiresValue;
            if (! right.required) {
                right.setCustomValidity('');
            }
        }
    }

    function reindexBuilder(builder) {
        var groups = toArray(
            builder.querySelectorAll('[data-ppnotif-condition-group]')
        );
        var enabledControl = builder.querySelector(
            '[data-ppnotif-conditions-enabled]'
        );
        var enabled = enabledControl && enabledControl.checked;
        var labelTemplate = builder.getAttribute('data-group-label')
            || 'Condition group %d';

        builder.classList.toggle('is-disabled', ! enabled);

        groups.forEach(function (group, groupIndex) {
            var title = group.querySelector(
                '[data-ppnotif-condition-group-title]'
            );
            var rules = toArray(
                group.querySelectorAll('[data-ppnotif-condition-rule]')
            );
            var groupRemove = group.querySelector(
                '[data-ppnotif-condition-action="remove-group"]'
            );

            if (title) {
                title.textContent = labelTemplate.replace(
                    '%d',
                    groupIndex + 1
                );
            }
            if (groupRemove) {
                groupRemove.disabled = 1 === groups.length;
            }

            group.querySelectorAll('[name], [id], [for]').forEach(function (element) {
                ['name', 'id', 'for'].forEach(function (attribute) {
                    updateIndexedAttribute(
                        element,
                        attribute,
                        groupIndex
                    );
                });
            });

            rules.forEach(function (rule, ruleIndex) {
                var remove = rule.querySelector(
                    '[data-ppnotif-condition-action="remove-rule"]'
                );

                rule.querySelectorAll(
                    '[name], [id], [for], [data-ppnotif-shortcode-target]'
                ).forEach(function (element) {
                    [
                        'name',
                        'id',
                        'for',
                        'data-ppnotif-shortcode-target'
                    ].forEach(function (attribute) {
                        updateIndexedAttribute(
                            element,
                            attribute,
                            groupIndex,
                            ruleIndex
                        );
                    });
                });

                if (remove) {
                    remove.disabled = 1 === rules.length;
                }
                updateRuleState(rule, enabled);
            });
        });
    }

    function addRule(builder, group) {
        var container = group.querySelector(
            '[data-ppnotif-condition-rules]'
        );
        var source = container
            ? container.querySelector('[data-ppnotif-condition-rule]')
            : null;

        if (! container || ! source) {
            return;
        }

        var rule = source.cloneNode(true);
        resetRule(rule);
        container.appendChild(rule);
        reindexBuilder(builder);

        var firstInput = rule.querySelector('[data-ppnotif-condition-left]');
        if (firstInput) {
            firstInput.focus();
        }
    }

    function addGroup(builder) {
        var container = builder.querySelector(
            '[data-ppnotif-condition-groups]'
        );
        var source = container
            ? container.querySelector('[data-ppnotif-condition-group]')
            : null;

        if (! container || ! source) {
            return;
        }

        var group = source.cloneNode(true);
        var rules = toArray(
            group.querySelectorAll('[data-ppnotif-condition-rule]')
        );

        rules.slice(1).forEach(function (rule) {
            rule.remove();
        });
        resetRule(rules[0]);

        var relation = group.querySelector(
            '.ppnotif-condition-group__relation select'
        );
        if (relation) {
            relation.value = 'all';
        }

        container.appendChild(group);
        reindexBuilder(builder);

        var firstInput = group.querySelector('[data-ppnotif-condition-left]');
        if (firstInput) {
            firstInput.focus();
        }
    }

    function handleAction(builder, button) {
        var action = button.getAttribute('data-ppnotif-condition-action');
        var group = button.closest('[data-ppnotif-condition-group]');
        var rule = button.closest('[data-ppnotif-condition-rule]');

        if ('add-group' === action) {
            addGroup(builder);
        } else if ('add-rule' === action && group) {
            addRule(builder, group);
        } else if ('remove-group' === action && group && ! button.disabled) {
            var groupFocusTarget = getGroupRemovalFocusTarget(builder, group);

            group.remove();
            reindexBuilder(builder);
            focusAndAnnounce(
                groupFocusTarget,
                builder.getAttribute('data-group-removed-label') || 'Condition group removed'
            );
        } else if ('remove-rule' === action && rule && ! button.disabled) {
            var ruleFocusTarget = getRuleRemovalFocusTarget(group, rule);

            rule.remove();
            reindexBuilder(builder);
            focusAndAnnounce(
                ruleFocusTarget,
                builder.getAttribute('data-rule-removed-label') || 'Rule removed'
            );
        }
    }

    function getFirstControl(container) {
        return container
            ? container.querySelector('input:not([type="hidden"]), select, textarea, button')
            : null;
    }

    /**
     * After a rule is removed, focus the previous rule's first control, or
     * the next rule's, or the group's "Add rule" button.
     */
    function getRuleRemovalFocusTarget(group, rule) {
        var rules = toArray(group.querySelectorAll('[data-ppnotif-condition-rule]'));
        var index = rules.indexOf(rule);
        var neighbour = rules[index - 1] || rules[index + 1] || null;

        return getFirstControl(neighbour)
            || group.querySelector('[data-ppnotif-condition-action="add-rule"]');
    }

    /**
     * After a group is removed, focus the previous group's last rule, or the
     * next group's first rule, or the "Add condition group" button.
     */
    function getGroupRemovalFocusTarget(builder, group) {
        var groups = toArray(builder.querySelectorAll('[data-ppnotif-condition-group]'));
        var index = groups.indexOf(group);
        var target = null;

        if (groups[index - 1]) {
            var previousRules = groups[index - 1].querySelectorAll('[data-ppnotif-condition-rule]');
            target = getFirstControl(previousRules[previousRules.length - 1]);
        } else if (groups[index + 1]) {
            target = getFirstControl(groups[index + 1].querySelector('[data-ppnotif-condition-rule]'));
        }

        return target
            || builder.querySelector('[data-ppnotif-condition-action="add-group"]');
    }

    function focusAndAnnounce(target, message) {
        if (target && typeof target.focus === 'function') {
            target.focus();
        }
        if (window.wp && window.wp.a11y && typeof window.wp.a11y.speak === 'function') {
            window.wp.a11y.speak(message);
        }
    }

    function initBuilder(builder) {
        builder.addEventListener('click', function (event) {
            var button = event.target.closest(
                '[data-ppnotif-condition-action]'
            );

            if (! button || ! builder.contains(button)) {
                return;
            }

            event.preventDefault();
            handleAction(builder, button);
        });

        builder.addEventListener('change', function (event) {
            if (
                event.target.matches('[data-ppnotif-conditions-enabled]')
                || event.target.matches('[data-ppnotif-condition-operator]')
            ) {
                reindexBuilder(builder);
            }
        });

        reindexBuilder(builder);
    }

    function init() {
        document.querySelectorAll(
            '[data-ppnotif-condition-builder]'
        ).forEach(initBuilder);
    }

    if ('loading' === document.readyState) {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
}());
