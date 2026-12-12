(() => {
    const button = document.getElementById('fw-copy-text');
    const text = document.getElementById('fw-send-text');
    const kind = document.querySelector('.fw-send-console [name=kind]');
    if (kind) {
        const section = document.getElementById('fw-send-create');
        const trigger = document.getElementById('fw-send-new');
        const cancel = document.getElementById('fw-send-cancel');
        if (typeof HTMLDialogElement !== 'undefined' && trigger && section && cancel) {
            const dialog = section.closest('dialog');
            trigger.disabled = false;
            trigger.hidden = cancel.hidden = false;
            trigger.addEventListener('click', () => dialog.showModal());
            cancel.addEventListener('click', () => dialog.close());
            dialog.addEventListener('close', () => trigger.focus());
            if (new URL(location.href).searchParams.has('document')) dialog.showModal();
        }
        const toggle = () => {
            const warning = section.querySelector("[data-file-warning]");
            if (warning) warning.hidden = kind.value === "text";
            for (const name of ['document','personal_file','text']) {
                const field = kind.form.elements[name];
                if (!field) continue;
                const container = field.closest('.fw-send-picker, p');
                container.hidden = kind.value !== ({document:'file',personal_file:'upload',text:'text'})[name];
                field.disabled = container.hidden;
                if (name === 'personal_file') field.required = !container.hidden;
            }
        };
        const upload = kind.form.elements.personal_file;
        const zone = upload.closest('p');
        const clearUploadError = () => {
            zone.querySelector('[role=alert]').textContent = '';
            upload.removeAttribute('aria-invalid');
        };
        upload.addEventListener('change', clearUploadError);
        kind.addEventListener('change', clearUploadError);
        zone.addEventListener('dragover', event => event.preventDefault());
        zone.addEventListener('drop', event => {
            event.preventDefault();
            if (event.dataTransfer.files.length === 1) {
                upload.files = event.dataTransfer.files;
                clearUploadError();
            }
        });
        kind.addEventListener('change', toggle);
        toggle();
    }
    const picker = document.querySelector('.fw-send-picker');
    if (picker) {
        const panel = picker.querySelector('[data-picker-panel]');
        const choose = picker.querySelector('[data-choose]');
        const search = picker.querySelector('input[type=search]');
        const picked = picker.querySelector('[data-picked]');
        const results = picker.querySelector('[data-results]');
        const path = picker.querySelector('[data-path]');
        const more = picker.querySelector('[data-more]');
        const trail = [{id:0, name:picker.dataset.root}];
        const confirmFile = picker.querySelector('[data-confirm-file]');
        let selected = null, sequence = 0, cursor = 0, timer;
        let pendingRead;
        function stopReading() {
            clearTimeout(timer);
            ++sequence;
            pendingRead?.abort();
            pendingRead = undefined;
        }
        function group(key) {
            let group = results.querySelector('[data-group="'+key+'"]');
            if (!group) {
                const heading = document.createElement('h3');
                heading.textContent = picker.dataset[key];
                group = document.createElement('div');
                group.dataset.group = key;
                results.append(heading,group);
            }
            return group;
        }
        confirmFile.onclick = () => {
            if (!selected) return;
            picker.querySelector('[name=document]').value = selected.uuid;
            picked.textContent = selected.name + ' · ' + selected.path;
            show(false);
            choose.focus();
        };
        function button(label, click) {
            const el = document.createElement('button');
            el.type = 'button';
            el.className = 'button';
            el.textContent = label;
            el.onclick = click;
            return el;
        }
        function show(open) {
            panel.hidden = !open;
            choose.setAttribute('aria-expanded', String(open));
            if (open) { search.focus(); load(); }
            else stopReading();
        }
        async function load(append = false) {
            stopReading();
            const current = sequence;
            const controller = new AbortController();
            pendingRead = controller;
            const query = search.value.trim();
            more.hidden = true;
            if (!append) {
                results.replaceChildren();
                selected = null;
                confirmFile.disabled = true;
            }
            path.replaceChildren();
            if (!query) trail.forEach((folder, i) => {
                if (i) path.append(' › ');
                if (i === trail.length - 1) {
                    const currentFolder = document.createElement('strong');
                    currentFolder.setAttribute('aria-current','location');
                    currentFolder.textContent = folder.name;
                    path.append(currentFolder);
                } else {
                    const parent = button(folder.name, () => { trail.splice(i+1); load(); });
                    parent.className = 'button-link';
                    path.append(parent);
                }
            });
            try {
                const response = await fetch(window.ajaxurl, {method:'POST', signal:controller.signal, body:new URLSearchParams({
                    action:'filewarden_send_picker', nonce:picker.dataset.nonce, folder:trail.at(-1).id,
                    query, cursor:append ? cursor : 0
                })});
                if (!response.ok) throw Error();
                const payload = await response.json();
                if (current !== sequence) return;
                if (!payload.success) throw Error();
                for (const folder of payload.data.folders) {
                    const entry = button(folder.name, () => { trail.push(folder); load(); });
                    const icon = document.createElement('span');
                    icon.className = 'fw-action-icon fw-icon-folder-open';
                    icon.setAttribute('aria-hidden','true');
                    entry.prepend(icon);
                    group('folders').append(entry);
                }
                for (const doc of payload.data.documents) {
                    const option = button(doc.name, () => {
                        selected = doc;
                        for (const row of results.querySelectorAll('[aria-pressed]')) row.setAttribute('aria-pressed',String(row===option));
                        confirmFile.disabled = false;
                    });
                    option.setAttribute('aria-pressed','false');
                    const info = document.createElement('small');
                    info.textContent = [doc.size, query ? doc.path : ''].filter(Boolean).join(' · ');
                    option.append(info);
                    const icon = document.createElement('img');
                    icon.src = doc.icon; icon.alt = ''; icon.width = 22;
                    option.prepend(icon);
                    group('files').append(option);
                }
                if (!results.childElementCount) results.textContent = picker.dataset.empty;
                cursor = payload.data.next;
                more.hidden = !cursor;
            } catch {
                if (current === sequence) results.textContent = picker.dataset.error;
            } finally {
                if (current === sequence) pendingRead = undefined;
            }
        }
        choose.onclick = () => show(panel.hidden);
        more.onclick = () => load(true);
        search.oninput = () => {
            stopReading();
            selected = null;
            confirmFile.disabled = true;
            results.replaceChildren();
            more.hidden = true;
            timer = setTimeout(load, 200);
        };
        search.onkeydown = event => {
            if (event.key === 'Enter') { event.preventDefault(); load(); }
        };
        picker.closest('form').addEventListener('submit', event => {
            if (kind.value === 'file' && !picker.querySelector('[name=document]').value) {
                event.preventDefault();
                show(true);
            }
        });
    }
    const edit = document.getElementById('fw-send-edit');
    if (edit && typeof HTMLDialogElement !== 'undefined') {
        const dialog = edit.closest('dialog');
        dialog.showModal();
        dialog.addEventListener('close', () => location.assign(edit.querySelector('.fw-send-footer a').href));
    }
    function passwordLevel(value) {
        const variety = [/\p{Ll}/u, /\p{Lu}/u, /\p{N}/u, /[^\p{L}\p{N}\s]/u].filter(rule => rule.test(value)).length;
        const length = Array.from(value).length;
        let level = 0;
        if (length >= 16 && variety >= 3 || length >= 12 && variety === 4) level = 2;
        else if (length >= 10 && variety >= 2 || length >= 16) level = 1;
        return level;
    }
    function updateStrength(input, meter, output) {
        const level = passwordLevel(input.value);
        meter.hidden = !input.value;
        meter.value = input.value ? level + 1 : 0;
        output.textContent = input.value ? JSON.parse(output.dataset.levels)[level] : '';
        output.dataset.strength = String(level);
    }
    document.querySelectorAll('.fw-send-password').forEach(group => {
        const toggle = group.querySelector('[name=protect]');
        const field = group.querySelector('[name=password]');
        const output = group.querySelector('output');
        const refresh = () => updateStrength(field, group.querySelector('meter'), output);
        const sync = () => {
            field.parentElement.parentElement.hidden = !toggle.checked;
            field.required = toggle.checked;
            field.disabled = !toggle.checked;
            if (!toggle.checked) field.value = '';
            refresh();
        };
        toggle.addEventListener('change', sync);
        field.addEventListener('input', refresh);
        sync();
    });
    document.querySelectorAll('.fw-send-copy').forEach(copy => {
        const input = copy.parentElement.querySelector('input');
        input.hidden = true;
        copy.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(input.value);
                window.FileWardenNotices?.show({type:'success', message:window.filewardenNotices.copied});
            } catch {
                // Clipboard writes may be blocked by browser policy.
            }
        });
        if (copy.hasAttribute('data-auto-copy')) copy.click();
    });
    document.querySelectorAll('[data-fw-dialog]').forEach(trigger => {
        trigger.addEventListener('click', () => document.getElementById(trigger.dataset.fwDialog)?.showModal());
    });
    document.querySelectorAll('[data-fw-close], [data-editor-close]').forEach(trigger => {
        trigger.addEventListener('click', () => trigger.closest('dialog').close());
    });
    document.querySelectorAll('.fw-receive [name=protected]').forEach(toggle => {
        const input = toggle.form.elements.password;
        const output = input.parentElement.querySelector('output');
        const meter = input.parentElement.querySelector('meter');
        input.addEventListener('input', () => updateStrength(input, meter, output));
        const sync = () => { input.disabled = !toggle.checked; input.closest('label').hidden = !toggle.checked; };
        toggle.addEventListener('change', sync);
        sync();
    });
    document.querySelectorAll('[data-expiry]').forEach(note => {
        const select = note.parentElement.querySelector('select');
        const refresh = () => {
            note.textContent = Number(select.value) > 0 ? new Date(Date.now() + Number(select.value) * 3600000).toLocaleString(document.documentElement.lang) : '';
        };
        select.addEventListener('change', refresh);
        refresh();
    });
    document.querySelectorAll('.fw-send-console .fw-send-table').forEach(table => {
        const headers = Array.from(table.tHead.rows[0].cells);
        headers.slice(0, -1).forEach((header, index) => {
            const sort = document.createElement('button');
            sort.type = 'button';
            sort.textContent = header.textContent;
            const arrow = document.createElement('span');
            arrow.className = 'fw-sort-chevron';
            arrow.setAttribute('aria-hidden','true');
            sort.append(arrow);
            sort.className = 'fw-sort-heading';
            header.replaceChildren(sort);
            sort.addEventListener('click', () => {
                const descending = header.getAttribute('aria-sort') === 'ascending';
                headers.forEach(cell => {cell.removeAttribute('aria-sort'); if(cell.firstElementChild) cell.firstElementChild.dataset.sortState='none';});
                sort.dataset.sortState = descending ? 'descending' : 'ascending';
                header.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
                const body = table.tBodies[0];
                const value = row => row.cells[index].dataset.order ?? row.cells[index].textContent.trim();
                const rows = Array.from(body.rows).filter(row => row.cells.length === headers.length);
                rows.sort((a,b) => value(a).localeCompare(value(b), document.documentElement.lang, {numeric:true}) * (descending ? -1 : 1));
                body.append(...rows);
            });
        });
    });
    document.querySelectorAll('[data-file-panel=transfer] select[name=destination]').forEach(select => {
        const label = select.form.querySelector('[data-destination-access]');
        const update = () => { label.textContent = select.selectedOptions[0]?.dataset.access || ''; };
        select.addEventListener('change', update);
        update();
    });
    document.querySelectorAll('[data-file-action]').forEach(trigger => {
        trigger.addEventListener('click', () => {
            const row = trigger.closest('.fw-received-row');
            row.querySelectorAll('[data-file-panel]').forEach(panel => {
                panel.hidden = panel.dataset.filePanel !== trigger.dataset.fileAction;
                if (!panel.hidden) panel.querySelector('select,button').focus();
            });
        });
    });
    document.querySelectorAll('[data-file-cancel]').forEach(cancel => {
        cancel.addEventListener('click', () => {
            const panel = cancel.closest('[data-file-panel]');
            panel.hidden = true;
            panel.closest('.fw-received-row').querySelector('[data-file-action="'+panel.dataset.filePanel+'"]').focus();
        });
    });
    document.querySelectorAll('.fw-receive dialog form, #fw-send-create form, #fw-send-edit form, form#fw-send-edit').forEach(form => {
        if (form.elements.op?.value === 'download') return;
        form.addEventListener('submit', async event => {
            const personalUpload = form.elements.kind?.value === 'upload';
            if (form.closest('#fw-send-create') && !personalUpload) return;
            event.preventDefault();
            if (form.dataset.pending) return;
            form.dataset.pending = '1';
            try {
                const data = new FormData(form);
                data.set('fw_inline','1');
                const response = await fetch(form.getAttribute('action'),{method:'POST',body:data});
                const result = await response.json();
                if (personalUpload && !result.success && typeof result.data?.message === 'string') {
                    const upload = form.elements.personal_file;
                    upload.setAttribute('aria-invalid','true');
                    form.querySelector('#fw-send-upload-error').textContent = result.data.message;
                    upload.focus();
                    delete form.dataset.pending;
                    return;
                }
                if (!response.ok) throw new Error();
                if (!result.success || !result.data?.url) throw new Error();
                location.assign(result.data.url);
            } catch {
                let error = form.querySelector('[role=alert]');
                if (!error) {error=document.createElement('p');error.setAttribute('role','alert');form.append(error);}
                error.textContent = window.filewardenNotices.failed;
                delete form.dataset.pending;
            }
        });
    });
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

(() => {
    if (!document.querySelector('.fw-receive') || !/^#files-[a-f0-9-]{36}$/.test(location.hash)) return;
    const dialog = document.getElementById(location.hash.slice(1));
    if (dialog instanceof HTMLDialogElement && !dialog.open) dialog.showModal();
})();

document.querySelectorAll('.fw-notify-recipient').forEach(panel => {
    const fields = panel.closest('form').elements;
    function refreshRecipient() {
        panel.hidden = !fields.notify.checked;
        fields.custom_recipient.disabled = panel.hidden;
        const enabled = !panel.hidden && fields.custom_recipient.checked;
        fields.notify_email.closest('label').hidden = !enabled;
        fields.notify_email.disabled = !enabled;
        fields.notify_email.required = enabled;
    }
    fields.notify.addEventListener('change', refreshRecipient);
    fields.custom_recipient.addEventListener('change', refreshRecipient);
    refreshRecipient();
});
