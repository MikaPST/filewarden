/* Public Send text only. Never load the administrative share editor here. */
(() => {
    'use strict';
    const textForm = document.querySelector('form[data-open-text]');
    if (textForm && !document.prerendering) textForm.requestSubmit();
    const button = document.getElementById('fw-copy-text');
    const text = document.getElementById('fw-send-text');
    if (!button || !text) return;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(text.value);
        } catch {
            text.focus();
            text.select();
        }
    });
})();
