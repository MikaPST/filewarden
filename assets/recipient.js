(() => {
    const eye = document.querySelector('.fw-pass-eye');
    if (eye) {
        const input = document.getElementById('fw-recipient-pass');
        eye.hidden = false;
        eye.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            eye.setAttribute('aria-label', show ? eye.dataset.hide : eye.dataset.show);
            eye.classList.toggle('showing', show);
        });
    }
    const retry = document.querySelector('[data-retry-after]');
    if (retry) {
        const ready = () => {
            retry.hidden = false;
            document.querySelector('[data-wait-time]').hidden = true;
            document.querySelector('[data-block-heading]').textContent = retry.dataset.heading;
            document.querySelector('[data-block-info]').textContent = retry.dataset.info;
        };
        setTimeout(ready, Number(retry.dataset.retryAfter) * 1000);
        retry.addEventListener('click', () => location.assign(location.href));
    }
    const textForm = document.querySelector('form[data-open-text]');
    if (textForm && !document.prerendering) textForm.requestSubmit();
})();
