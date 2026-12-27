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

    function copyFallback(input, value, label) {
        var field = input;
        var temporary = !field;
        if (temporary) {
            field = document.createElement('textarea');
            field.value = value;
            field.setAttribute('aria-label', label);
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

    // The review page opens in a new tab; the request is already closed for this user.
    document.addEventListener('submit', function (event) {
        if (event.submitter && event.submitter.hasAttribute('data-mqwc-review')) {
            var card = event.target.closest('.mqwc-review');
            setTimeout(function () {
                card.hidden = true;
            }, 0);
        }
    });

    document.addEventListener('click', function (event) {
        var button = event.target.closest('[data-mqwc-copy],[data-mqwc-value]');
        if (button) {
            var input = button.dataset.mqwcCopy ? document.getElementById(button.dataset.mqwcCopy) : null;
            var value = input ? input.value : button.dataset.mqwcValue;
            var labels = window.mqwcClipboard;
            if (typeof value !== 'string') {
                return;
            }
            var fallback = function () {
                feedback(button, copyFallback(input, value, labels.copyValue) ? labels.copied : labels.select);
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
