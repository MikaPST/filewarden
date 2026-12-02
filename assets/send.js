(() => {
    const button = document.getElementById('fw-copy-text');
    const text = document.getElementById('fw-send-text');
    const kind = document.querySelector('.fw-send-console [name=kind]');
    if (kind) {
        const section = document.getElementById('fw-send-create');
        const trigger = document.getElementById('fw-send-new');
        const cancel = document.getElementById('fw-send-cancel');
        if (typeof HTMLDialogElement !== 'undefined' && trigger && section && cancel) {
            const dialog = document.createElement('dialog');
            dialog.setAttribute('aria-labelledby', 'fw-send-heading');
            section.before(dialog);
            dialog.append(section);
            trigger.hidden = cancel.hidden = false;
            trigger.addEventListener('click', () => dialog.showModal());
            cancel.addEventListener('click', () => dialog.close());
            dialog.addEventListener('close', () => trigger.focus());
            if (new URL(location.href).searchParams.has('document')) dialog.showModal();
        }
        const toggle = () => {
            const warning = section.querySelector("[data-file-warning]");
            if (warning) warning.hidden = kind.value !== "file";
            for (const name of ['document','external','text']) {
                const field = kind.form.elements[name];
                if (!field) continue;
                const container = field.closest('.fw-send-picker, p');
                container.hidden = (name === 'text') !== (kind.value === 'text');
                field.disabled = container.hidden;
            }
        };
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
        let sequence = 0, cursor = 0, timer;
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
        }
        async function load(append = false) {
            const current = ++sequence;
            more.hidden = true;
            if (!append) results.replaceChildren();
            path.replaceChildren();
            if (!search.value.trim()) trail.forEach((folder, i) => {
                if (i) path.append(' › ');
                path.append(button(folder.name, () => { trail.splice(i+1); load(); }));
            });
            try {
                const response = await fetch(window.ajaxurl, {method:'POST', body:new URLSearchParams({
                    action:'filewarden_send_picker', nonce:picker.dataset.nonce, folder:trail.at(-1).id,
                    query:search.value.trim(), cursor:append ? cursor : 0
                })});
                const payload = await response.json();
                if (current !== sequence) return;
                if (!response.ok || !payload.success) throw Error();
                for (const folder of payload.data.folders) {
                    results.append(button(folder.name + ' ›', () => { trail.push(folder); load(); }));
                }
                for (const doc of payload.data.documents) {
                    const label = doc.name + ' · ' + doc.path;
                    const option = button(label, () => {
                        picker.querySelector('[name=document]').value = doc.uuid;
                        picked.textContent = label;
                        show(false);
                        choose.focus();
                    });
                    const icon = document.createElement('img');
                    icon.src = doc.icon; icon.alt = ''; icon.width = 22;
                    option.prepend(icon);
                    results.append(option);
                }
                if (!results.childElementCount) results.textContent = picker.dataset.empty;
                cursor = payload.data.next;
                more.hidden = !cursor;
            } catch {
                if (current === sequence) results.textContent = picker.dataset.error;
            }
        }
        choose.onclick = () => show(panel.hidden);
        more.onclick = () => load(true);
        search.oninput = () => { ++sequence; clearTimeout(timer); timer = setTimeout(load, 200); };
        search.onkeydown = event => {
            if (event.key === 'Enter') { event.preventDefault(); clearTimeout(timer); load(); }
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
        const dialog = document.createElement('dialog');
        dialog.setAttribute('aria-labelledby', 'fw-edit-heading');
        edit.before(dialog);
        dialog.append(edit);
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
    document.querySelectorAll('.fw-send-password').forEach(group => {
        const toggle = group.querySelector('[name=protect]');
        const field = group.querySelector('[name=password]');
        const output = group.querySelector('output');
        const levels = JSON.parse(output.dataset.levels);
        const refresh = () => {
            const value = field.value;
            const level = passwordLevel(value);
            output.textContent = value ? levels[level] : '';
            output.dataset.strength = String(level);
        };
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
            } catch {
                input.hidden = false;
                input.focus();
                input.select();
            }
        });
    });
    document.querySelectorAll('[data-fw-dialog]').forEach(trigger => {
        trigger.addEventListener('click', () => document.getElementById(trigger.dataset.fwDialog)?.showModal());
    });
    document.querySelectorAll('[data-fw-close]').forEach(trigger => {
        trigger.addEventListener('click', () => trigger.closest('dialog').close());
    });
    document.querySelectorAll('.fw-receive [name=protected]').forEach(toggle => {
        const input = toggle.form.elements.password;
        const output = input.parentElement.querySelector('output');
        const meter = input.parentElement.querySelector('meter');
        input.addEventListener('input', () => {
            const level = passwordLevel(input.value);
            meter.value = input.value ? level + 1 : 0;
            output.textContent = input.value ? JSON.parse(output.dataset.levels)[level] : '';
        });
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
    document.querySelectorAll('.fw-receive .fw-send-table').forEach(table => {
        const headers = Array.from(table.tHead.rows[0].cells);
        headers.slice(0, -1).forEach((header, index) => {
            const sort = document.createElement('button');
            sort.type = 'button';
            sort.textContent = header.textContent + ' ⌄';
            header.replaceChildren(sort);
            sort.addEventListener('click', () => {
                const descending = header.getAttribute('aria-sort') === 'ascending';
                headers.forEach(cell => cell.removeAttribute('aria-sort'));
                header.setAttribute('aria-sort', descending ? 'descending' : 'ascending');
                const body = table.tBodies[0];
                const value = row => row.cells[index].dataset.order ?? row.cells[index].textContent.trim();
                const rows = Array.from(body.rows).filter(row => row.cells.length === headers.length);
                rows.sort((a,b) => value(a).localeCompare(value(b), document.documentElement.lang, {numeric:true}) * (descending ? -1 : 1));
                body.append(...rows);
            });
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
