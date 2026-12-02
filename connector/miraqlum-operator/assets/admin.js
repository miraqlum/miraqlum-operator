/* MiraQlum admin controls. GPL-2.0-or-later. */
(function () {
    'use strict';

    function feedback(button, message) {
        var original = button.dataset.label || button.textContent;
        button.dataset.label = original;
        button.textContent = message;
        var card = button.closest('.mqwc-prompt-card');
        var status = card ? card.querySelector('[role="status"]') : null;
        if (status) {
            status.textContent = message;
        }
        setTimeout(function () {
            button.textContent = original;
        }, 1800);
    }

    function copyFallback(input, value) {
        var field = input;
        var temporary = !field;
        if (temporary) {
            field = document.createElement('textarea');
            field.value = value;
            field.setAttribute('aria-label', 'Copy value');
            field.style.position = 'fixed';
            field.style.opacity = '0';
            document.body.appendChild(field);
        }
        field.focus();
        field.select();
        field.setSelectionRange(0, field.value.length);
        var copied = false;
        try {
            copied = document.execCommand('copy');
        } catch (error) {
            copied = false;
        }
        if (temporary) {
            field.remove();
        }
        return copied;
    }

    document.addEventListener('input', function (event) {
        if (!event.target.matches('[data-mqwc-package-search]')) { return; }
        var search = event.target.value.toLocaleLowerCase().trim();
        document.querySelectorAll('[data-mqwc-package-row]').forEach(function (row) {
            row.hidden = search !== '' && row.textContent.toLocaleLowerCase().indexOf(search) === -1;
        });
    });

    document.addEventListener('click', function (event) {
        var selection = event.target.closest('[data-mqwc-package-select]');
        if (selection) {
            var permissions = selection.closest('[data-mqwc-package-permissions]');
            if (permissions) {
                permissions.querySelectorAll('input[name="packages[]"]:not(:disabled)').forEach(function (input) {
                    input.checked = selection.dataset.mqwcPackageSelect === 'all';
                });
            }
            return;
        }
        var button = event.target.closest('[data-mqwc-copy],[data-mqwc-value]');
        if (button) {
            var input = button.dataset.mqwcCopy ? document.getElementById(button.dataset.mqwcCopy) : null;
            var value = input ? input.value : button.dataset.mqwcValue;
            var labels = window.mqwcClipboard || { copied: 'Copied', select: 'Select text and copy' };
            if (typeof value !== 'string') {
                return;
            }
            var fallback = function () {
                feedback(button, copyFallback(input, value) ? labels.copied : labels.select);
            };
            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(value).then(function () {
                    feedback(button, labels.copied);
                }).catch(fallback);
            } else {
                fallback();
            }
        }
        var tab = event.target.closest('[data-mqwc-client]');
        if (tab) {
            document.querySelectorAll('[data-mqwc-client]').forEach(function (item) {
                item.setAttribute('aria-selected', item === tab ? 'true' : 'false');
            });
            document.querySelectorAll('.mqwc-client-panel').forEach(function (panel) {
                panel.hidden = panel.id !== 'mqwc-' + tab.dataset.mqwcClient;
            });
        }
    });
}());
