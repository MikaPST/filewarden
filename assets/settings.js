/* Accessible local category navigation; all form values remain submitted together. */
(() => {
    const nav = document.querySelector('.fw-settings-nav');
    if (!nav) return;
    const links = [...nav.querySelectorAll('a[data-settings-section]')];
    const panels = [...document.querySelectorAll('.fw-settings-panel')];
    const select = (link, focus = false) => {
        for (const item of links) {
            item.setAttribute('aria-selected', String(item === link));
            item.tabIndex = item === link ? 0 : -1;
        }
        for (const panel of panels) panel.hidden = '#' + panel.id !== link.getAttribute('href');
        const save = nav.closest('.fw-settings-layout').querySelector('form .submit');
        if (save) save.hidden = ['backup', 'diagnostic', 'roles', 'notifications', 'accessibility','storage'].includes(link.dataset.settingsSection);
        if (focus) document.querySelector(link.getAttribute('href')).querySelector('h2').focus();
    };
    const tablist = nav.querySelector('.fw-settings-links') || nav;
    tablist.setAttribute('role', 'tablist');
    tablist.setAttribute('aria-orientation', 'vertical');
    tablist.setAttribute('aria-label', nav.getAttribute('aria-label'));
    links.forEach((link, i) => {
        link.id = 'fw-settings-tab-' + link.dataset.settingsSection;
        link.setAttribute('role', 'tab');
        link.setAttribute('aria-controls', link.hash.substring(1));
        const panel = document.querySelector(link.hash);
        panel.setAttribute('role', 'tabpanel');
        panel.setAttribute('aria-labelledby', link.id);
        link.addEventListener('click', event => { event.preventDefault(); select(link); history.replaceState(null, '', link.hash); });
        link.addEventListener('keydown', event => {
            let index = i;
            if (event.key === 'ArrowDown') index = (i + 1) % links.length;
            else if (event.key === 'ArrowUp') index = (i + links.length - 1) % links.length;
            else if (event.key === 'Home') index = 0;
            else if (event.key === 'End') index = links.length - 1;
            else return;
            event.preventDefault(); select(links[index]); links[index].focus();
        });
    });
    const initialHash = location.hash === '#fw-settings-documents' ? '#fw-settings-storage' : location.hash;
    select(links.find(link => link.hash === initialHash) || links[0]);
    window.addEventListener('hashchange', () => {
        const target = links.find(link => link.hash === location.hash);
        if (target) select(target);
    });
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-fw-open-storage]'); if (!link) return;
        const target = links.find(item => item.dataset.settingsSection === 'storage');
        if (target) {
            const helper = document.getElementById(link.dataset.fwRepairTarget || 'fw-wp-table-conversion');
            // A fresh diagnostic can discover an anomaly absent when the page was rendered.
            if (!helper) return;
            event.preventDefault(); target.click(); select(target, true);
            if (helper) { helper.classList.add('fw-helper-highlight'); helper.scrollIntoView({block:'center'}); helper.focus({preventScroll:true}); }
        }
    });
    const switches = [...document.querySelectorAll('.fw-access-card input[role=switch]')];
    switches.forEach(control => control.addEventListener('change', async () => {
        const requested = control.checked;
        control.checked = control.defaultChecked;
        switches.forEach(item => item.disabled = true);
        try {
            const body = new URLSearchParams({action:'filewarden_accessibility',
                nonce:control.closest('.fw-access-grid').dataset.nonce, option:control.dataset.option,
                value:requested ? '1' : '0'});
            const response = await fetch(window.ajaxurl, {method:'POST', body, keepalive:true});
            const result = await response.json();
            if (!response.ok || !result.success) throw new Error();
            let style = document.getElementById('filewarden-controls-inline-css');
            if (!style) {style = document.createElement('style'); style.id='filewarden-controls-inline-css'; document.head.append(style);}
            style.textContent = result.data.css;
            control.defaultChecked = control.checked = requested;
            const state = control.closest('label').querySelector(requested ? '.fw-switch-on' : '.fw-switch-off');
            window.FileWardenNotices?.show({type:'success', message:control.getAttribute('aria-label') + ' · ' + state.textContent});
        } catch {
            window.FileWardenNotices?.show({type:'error', message:window.filewardenNotices.failed});
        } finally {
            switches.forEach(item => item.disabled = false);
        }
    }));
    const repair = new URL(location.href).searchParams.get('repair');
    if (['wordpress','plugin'].includes(repair)) {
        const helper = document.getElementById(repair === 'wordpress' ? 'fw-wp-table-conversion' : 'fw-database-repair-section');
        if (helper) { helper.classList.add('fw-helper-highlight'); helper.scrollIntoView({block:'center'}); }
    }
    nav.closest('.fw-settings-layout').querySelector('form').addEventListener('invalid', event => {
        const panel = event.target.closest('.fw-settings-panel');
        const link = links.find(link => link.hash === '#' + panel?.id);
        if (link) select(link);
    }, true);
    nav.dataset.fwSettingsReady = 'true';
})();

/* A confirmation prepares the opt-in; only the nonce-protected save persists it. */
(() => {
    const checkbox = document.getElementById('fw-allow-all-types');
    const dialog = document.querySelector('.fw-import-dialog');
    if (!checkbox || !dialog) return;
    const form = checkbox.form;
    const confirmation = document.createElement('input');
    confirmation.type = 'hidden'; confirmation.name = 'all_types_confirmed'; confirmation.value = '0';
    form.append(confirmation);
    const ask = () => {
        checkbox.checked = false;
        if (typeof dialog.showModal === 'function') {
            dialog.returnValue = '';
            dialog.showModal();
        } else {
            checkbox.checked = window.confirm(dialog.querySelector('#fw-import-dialog-description').textContent);
            confirmation.value = checkbox.checked ? '1' : '0';
        }
    };
    checkbox.addEventListener('change', () => {
        if (checkbox.checked && checkbox.dataset.fwEnabled !== 'true' && confirmation.value !== '1') ask();
        else if (!checkbox.checked) confirmation.value = '0';
    });
    dialog.querySelector('[data-fw-import-cancel]').addEventListener('click', () => dialog.close('cancel'));
    dialog.querySelector('[data-fw-import-confirm]').addEventListener('click', () => dialog.close('confirm'));
    dialog.addEventListener('close', () => {
        checkbox.checked = dialog.returnValue === 'confirm';
        confirmation.value = checkbox.checked ? '1' : '0';
    });
    form.addEventListener('submit', event => {
        if (checkbox.checked && checkbox.dataset.fwEnabled !== 'true' && confirmation.value !== '1') {
            event.preventDefault(); ask();
        }
    });
})();

document.querySelectorAll('[data-fw-grants]').forEach(form => {
    const boxes = [...form.querySelectorAll('input[type=checkbox]')];
    const summary = form.querySelector('.fw-effective-grants');
    const library = boxes.find(box => box.value === 'library');
    const inherited = new Set(boxes.filter(box => box.disabled));
    function refresh() {
        const items = [];
        for (const box of boxes) {
            const prerequisite = box.value === 'send_library' ? boxes.find(item => item.value === 'send') : library;
            const dependent = !['library','deposit','send','receive'].includes(box.value);
            box.disabled = inherited.has(box) || (dependent && !prerequisite.checked);
            if (box.checked && (!dependent || prerequisite.checked)) {
                const item = document.createElement('li');
                item.textContent = box.parentElement.textContent.trim();
                items.push(item);
            }
        }
        summary.querySelector('ul').replaceChildren(...items);
        summary.hidden = !items.length;
    }
    form.addEventListener('change', refresh);
    refresh();
});

(() => {
    const form = document.querySelector('#fw-settings-notifications form');
    if (!form) return;
    const field = name => form.elements.namedItem(name);
    if (field('webhook')) {
        const sync = () => { const fields = form.querySelector('[data-fw-hook-fields]');
            fields.querySelectorAll('input,button').forEach(control => { control.disabled = !field('webhook').checked; });
            const help = fields.querySelector('#fw-hook-help');
            help.dataset.on ??= help.textContent;
            help.textContent = field('webhook').checked ? help.dataset.on : help.dataset.off;
            fields.classList.toggle('fw-channel-off', !field('webhook').checked); };
        field('webhook').addEventListener('change', sync);
        const copy = form.querySelector('[data-copy-secret]');
        copy?.addEventListener('click', async () => {
            const details = copy.closest('details');
            try {
                await navigator.clipboard.writeText(details.querySelector('code').textContent);
                details.querySelector('output').textContent = '✓';
            } catch {
                const range = document.createRange();
                range.selectNodeContents(details.querySelector('code'));
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
            }
        });
        sync();
        return;
    }
    const frame = form.querySelector('.fw-mail-preview');
    if (!frame) return;
    let mailSize;
    frame.addEventListener('load', () => {
        mailSize?.disconnect();
        const body = frame.contentDocument?.body;
        if (!body || !window.ResizeObserver) return;
        body.style.margin = '0';
        mailSize = new ResizeObserver(() => {
            const height = Math.ceil(body.getBoundingClientRect().height);
            if (height > 0) frame.style.height = height + 'px';
        });
        mailSize.observe(body);
    });
    const presets = JSON.parse(frame.dataset.presets);
    let logo = new DOMParser().parseFromString(frame.dataset.template, 'text/html').querySelector('img').src;
    function preview() {
        const custom = field('custom').checked;
        form.querySelector('[data-fw-mail-custom]').disabled = !custom;
        form.querySelector('[data-fw-mail-colors]').hidden = field('palette').value !== 'custom';
        if (!custom) { frame.srcdoc = frame.dataset.public; return; }
        const doc = new DOMParser().parseFromString(frame.dataset.template, 'text/html');
        const colors = presets[field('palette').value] || Object.fromEntries(
            [...form.querySelectorAll('input[type=color]')].map(input => [input.name.slice(7, -1), input.value])
        );
        const outer = doc.body.firstElementChild, inner = outer.querySelector('[data-mail-card]'), action = inner.querySelector('a');
        outer.style.backgroundColor = colors.background;
        inner.style.color = colors.text;
        inner.querySelector('[data-mail-detail]').style.backgroundColor = colors.background;
        inner.querySelector('[data-mail-button]').setAttribute('bgcolor',colors.button);
        for (const cell of inner.querySelectorAll('td[style*="border-"]')) cell.style.borderColor = colors.border;
        inner.style.borderColor = colors.border;
        inner.style.backgroundColor = colors.surface;
        inner.style.borderTopColor = colors.button;
        action.style.backgroundColor = colors.button;
        action.style.color = colors.button_text;
        const image = inner.querySelector('img');
        image.src = logo;
        image.removeAttribute('width');
        image.removeAttribute('height');
        image.style.maxWidth = '96px';
        image.style.height = '34px';
        image.style.objectFit = 'contain';
        const name = inner.querySelector('b');
        const showLogo = field('show_logo').checked;
        const showName = field('show_name').checked;
        image.closest('td').hidden = !showLogo;
        name.closest('td').hidden = !showName;
        name.closest('td').style.paddingLeft = showLogo ? '8px' : '0';
        image.closest('table').closest('tr').hidden = !showLogo && !showName;
        name.textContent = field('brand').value;
        frame.srcdoc = doc.body.innerHTML;
    }
    form.querySelectorAll('[data-preset]').forEach(button => button.addEventListener('click', () => {
        field('palette').value = button.dataset.preset;
        form.querySelectorAll('[data-preset]').forEach(item => item.setAttribute('aria-pressed', String(item === button)));
        preview();
    }));
    form.addEventListener('input', preview);
    form.querySelector('[data-fw-mail-reset]').addEventListener('click', () => {
        field('logo_id').value = 0;
        logo = frame.dataset.defaultLogo;
        preview();
    });
    const picker = form.querySelector('[data-fw-mail-logo]');
    picker.disabled = !window.wp?.media;
    picker.addEventListener('click', () => {
        const media = wp.media({library:{type:'image'},multiple:false});
        media.on('select', () => {
            const image = media.state().get('selection').first().toJSON();
            field('logo_id').value = image.id;
            logo = image.url;
            preview();
        });
        media.open();
    });
    preview();
})();

document.getElementById('fw-test-duration')?.addEventListener('click', event => {
    const button = event.currentTarget;
    const duration = Number(document.getElementById('fw-notification-seconds').value);
    window.FileWardenNotices?.show({type:'success', title:button.dataset.title, duration,
        message:button.dataset.message.replace('{seconds}', String(duration))});
});

(() => {
    const form = document.getElementById('fw-attempt-rule');
    if (!form) return;
    const note = document.querySelector('[data-attempt-summary]');
    const initial = note.textContent;
    function refresh() {
        const {enabled, limit, window: period, duration} = form.elements;
        for (const input of [limit,period,duration]) input.readOnly = !enabled.checked;
        note.textContent = enabled.checked ? note.dataset.template.replace('{limit}',limit.value).replace('{window}',period.value).replace('{duration}',duration.value) : initial;
    }
    [...form.elements].forEach(field=>field.addEventListener('input',refresh));
    refresh();
})();

document.getElementById('fw-setting-upload_mb')?.addEventListener('input', event => {
    document.querySelector('.fw-size-notice output').value = event.target.value || '—';
});

// The server owns the inventory and the commit point. Never retry a failed request automatically.
(() => {
    const panel = document.querySelector('#fw-migrate-storage');
    if (!panel) return;
    const consent = panel.querySelector('input');
    const start = panel.querySelector('button');
    const status = panel.querySelector('[role="status"]');
    consent.addEventListener('change', () => { start.disabled = !consent.checked; });
    start.addEventListener('click', async () => {
        if (start.disabled || !consent.checked) return;
        consent.disabled = start.disabled = true;
        status.textContent = start.textContent + '…';
        const body = new URLSearchParams({
            action: 'filewarden_migrate_storage', nonce: panel.dataset.nonce, confirmed: '1'
        });
        try {
            for (;;) {
                const response = await fetch(window.ajaxurl, {
                    method: 'POST', credentials: 'same-origin', mode: 'same-origin', body
                });
                const {success, data} = await response.json();
                if (!response.ok || !success) {
                    status.textContent = typeof data === 'string' ? data : panel.dataset.error;
                    break;
                }
                status.textContent = data.cursor + ' / ' + data.total;
                if (data.phase === 'active') {
                    status.textContent += ' — ' + panel.dataset.success;
                    return;
                }
                if (data.phase !== 'copy' || data.cursor >= data.total) throw new Error();
            }
        } catch {
            status.textContent = panel.dataset.error;
        }
        consent.disabled = false;
        consent.checked = false;
    });
})();
