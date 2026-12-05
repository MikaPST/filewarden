(() => {
    const form = document.querySelector('form[data-remaining]');
    if (!form || typeof DataTransfer !== 'function') return;
    const input = form.elements['documents[]'];
    const panel = form.querySelector('.fw-selection');
    const submit = form.querySelector('button[type=submit],button.fw-login');
    const [title, remove, totalLabel, countLabel, limitError, formatError] = JSON.parse(panel.dataset.labels);
    const allowed = input.accept.toLowerCase().split(',').map(extension => extension.slice(1));
    const max = Number(form.dataset.max);
    const remaining = Number(form.dataset.remaining);
    const size = bytes => new Intl.NumberFormat(document.documentElement.lang, {
        style: 'unit', unit: bytes >= 1048576 ? 'megabyte' : 'kilobyte', maximumFractionDigits: 2
    }).format(bytes / (bytes >= 1048576 ? 1048576 : 1024));
    let files = [];
    function element(tag, text) {
        const node = document.createElement(tag);
        node.textContent = text;
        return node;
    }
    const status = element('p', '');
    status.setAttribute('role', 'status');
    panel.after(status);
    function render() {
        const transfer = new DataTransfer();
        files.forEach(file => transfer.items.add(file));
        input.files = transfer.files;
        const total = files.reduce((sum, file) => sum + file.size, 0);
        const list = document.createElement('ul');
        let invalid = total > remaining;
        files.forEach((file, index) => {
            const extension = file.name.split('.').pop().toLowerCase();
            const known = allowed.includes(extension) && file.name.includes('.');
            invalid ||= !known;
            const row = document.createElement('li');
            const icon = document.createElement('img');
            icon.alt = '';
            icon.src = form.dataset.icons + (known ? extension : 'file') + '.svg';
            const button = element('button', remove);
            button.type = 'button';
            button.setAttribute('aria-label', remove + ' · ' + file.name);
            button.addEventListener('click', () => {
                files.splice(index, 1);
                render();
                (panel.querySelectorAll('button')[index] || input).focus();
            });
            row.append(icon, element('span', file.name), element('small', size(file.size)), button);
            list.append(row);
        });
        panel.replaceChildren(element('strong', title), list);
        panel.hidden = !files.length;
        const error = files.length > max ? limitError : invalid ? formatError : '';
        status.classList.toggle('fw-receipt-error', Boolean(error));
        input.setCustomValidity(error);
        submit.disabled = !files.length || !!error;
        status.textContent = [countLabel + ' · ' + files.length + ' / ' + max, totalLabel + ' · ' + size(total), error].filter(Boolean).join(' — ');
    }
    function append(incoming) {
        files.push(...Array.from(incoming));
        render();
    }
    input.addEventListener('change', () => append(input.files));
    const zone = input.closest('label');
    zone.addEventListener('dragover', event => event.preventDefault());
    zone.addEventListener('drop', event => {
        event.preventDefault();
        append(event.dataTransfer.files);
    });
    render();
})();
