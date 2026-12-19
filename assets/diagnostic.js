/* Only a server-confirmed, settings-authorized report is displayed or downloaded. */
(() => {
    'use strict';
    const c = globalThis.filewardenDiagnostic;
    const root = document.querySelector('.fw-diagnostic');
    if (!c || !root) return;
    const run = root.querySelector('[data-diagnostic-run]');
    const download = root.querySelector('[data-diagnostic-download]');
    const status = root.querySelector('[data-diagnostic-status]');
    const output = root.querySelector('[data-diagnostic-checks]');
    const details = root.querySelector('.fw-diagnostic-report');
    const template = root.querySelector('#fw-diagnostic-table-template');
    let report = null;
    run.disabled = false;
    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    };
    const advancedTemplate = root.querySelector('#fw-diagnostic-advanced-template');
    const a = c.advanced;
    const numbers = new Intl.NumberFormat(document.documentElement.lang || undefined, { maximumFractionDigits: 2 });
    const mib = bytes => numbers.format(Math.ceil(bytes / 1048576 * 100) / 100);

    async function advancedRequest(operation, fields = {}) {
        const body = new FormData();
        body.set('action', a.action);
        body.set('_ajax_nonce', a.nonce);
        body.set('operation', operation);
        for (const [key, value] of Object.entries(fields)) body.set(key, value);
        const response = await fetch(c.endpoint, {
            method: 'POST', credentials: 'same-origin', mode: 'same-origin', redirect: 'error',
            keepalive: operation === 'launch', body,
        });
        const payload = await response.json().catch(() => null);
        if (!response.ok || !payload?.success) throw new Error(payload?.data?.message || a.unavailable);
        return payload.data;
    }

    function mountAdvanced(row, actions, table, job, pending) {
        const size = table.size?.rows === undefined ? job.size : table.size;
        const summary = element('p', 'fw-postmeta-progress');
        summary.setAttribute('role', 'status');
        summary.tabIndex = -1;
        const content = element('div', 'fw-diagnostic-table-panel fw-postmeta-content');
        row.append(content);
        if (size?.rows !== undefined) {
            const observed = a.size.replace('%1$s', numbers.format(size.rows)).replace('%2$s', mib(size.bytes));
            content.append(element('p', '', observed));
            const reasons = [];
            if (size.rows > a.guided[0]) reasons.push(a.rowsLimit);
            if (size.bytes > a.guided[1]) reasons.push(a.bytesLimit);
            if (reasons.length && table.state !== 'verified' && !job.active) {
                content.append(element('p', 'fw-diagnostic-table-limit', reasons.join(' ')));
                const copy = element('button', 'button', a.host);
                copy.type = 'button';
                copy.addEventListener('click', async () => {
                    const text = [a.hostRequest, observed, ...reasons].join('\n');
                    try {
                        await navigator.clipboard.writeText(text);
                        globalThis.FileWardenNotices?.show({ type: 'info', message: a.copied });
                    } catch (_) {
                        const field = content.querySelector('textarea') || element('textarea');
                        field.readOnly = true;
                        field.setAttribute('aria-label', a.copyHint);
                        field.value = text;
                        content.append(field);
                        field.select();
                    }
                });
                actions.append(copy);
            }
        }
        const cliCommand = element('code', '', a.command);
        cliCommand.hidden = true;
        content.append(summary, cliCommand);
        function showPhase(phase) {
            const label = phase.waiting === 'direct' ? a.starting : (phase.waiting === 'cli' ? a.directFallback : a[phase.state]);
            const text = [label, phase.feedback?.message, phase.feedback?.reference].filter(Boolean).join(' ');
            if (summary.textContent !== text) summary.textContent = text;
            cliCommand.hidden = phase.waiting !== 'cli';
        }
        showPhase(job);
        let pollTimer;
        function follow() {
            pollTimer = setTimeout(async () => {
                if (!row.isConnected) return;
                try {
                    const state = await advancedRequest('status');
                    if (!row.isConnected) return;
                    showPhase(state);
                    if (state.active) follow();
                    else runDiagnostic(state.state === 'verified' ? 'postmeta' : '');
                } catch (_) {
                    if (row.isConnected) summary.textContent = a.unavailable;
                }
            }, 2000);
        }
        if (job.active) {
            follow();
            return;
        }
        if (!job.available || (table.state !== 'limited' && pending !== 'advanced-postmeta')) return;
        if (table.engine === 'myisam' && (size?.rows > a.limits[0] || size?.bytes > a.limits[1])) {
            content.append(element('p', 'fw-diagnostic-table-limit', a.overLimit));
            return;
        }
        if (!job.direct && !job.ready) {
            summary.textContent = a.worker;
            cliCommand.hidden = false;
            return;
        }
        if (!advancedTemplate) return;

        const prepare = element('button', 'button button-primary', a.prepare);
        prepare.type = 'button';
        prepare.setAttribute('aria-expanded', 'false');
        prepare.setAttribute('aria-controls', 'fw-postmeta-advanced');
        actions.append(prepare);
        const panel = advancedTemplate.content.firstElementChild.cloneNode(true);
        panel.id = 'fw-postmeta-advanced';
        panel.hidden = true;
        panel.querySelector('[data-advanced-launch-mode]').textContent = job.direct ? a.directMode : a.cliMode;
        content.append(panel);

        const check = panel.querySelector('[data-advanced-review]');
        const convert = panel.querySelector('[data-advanced-queue]');
        const confirmations = panel.querySelector('[data-advanced-confirm]');
        const inputs = [...confirmations.querySelectorAll('input')];
        const panelStatus = panel.querySelector('[data-advanced-status]');
        let busy = false;
        let review = null;
        function update() {
            check.disabled = busy;
            for (const input of inputs) input.disabled = busy;
            convert.disabled = busy || !review || inputs.some(input => !input.parentElement.hidden && !input.checked);
            prepare.disabled = busy;
        }
        prepare.addEventListener('click', () => {
            panel.hidden = !panel.hidden;
            prepare.setAttribute('aria-expanded', String(!panel.hidden));
            if (!panel.hidden) panel.focus();
        });
        for (const input of inputs) input.addEventListener('change', update);
        check.addEventListener('click', async () => {
            busy = true;
            review = null;
            confirmations.hidden = true;
            update();
            panelStatus.textContent = a.checking;
            try {
                review = await advancedRequest('review');
                for (const input of inputs) input.checked = false;
                panel.querySelector('[data-advanced-disk]').hidden = review.disk_measured;
                panel.querySelector('[data-advanced-capacity]').textContent = (review.disk_measured ? a.measured : a.unknown).replace('%s', mib(review.required_bytes));
                confirmations.hidden = false;
                panelStatus.textContent = '';
            } catch (error) {
                panelStatus.textContent = error.message || a.unavailable;
            } finally {
                busy = false;
                update();
            }
        });
        convert.addEventListener('click', async () => {
            if (convert.disabled) return;
            busy = true;
            update();
            try {
                const fields = { issued_at: review.issued_at, ticket: review.ticket };
                for (const input of inputs) fields[input.name] = input.checked ? '1' : '0';
                const { launch_token: token, ...queued } = await advancedRequest('queue', fields);
                // Dispatch once, even if a concurrent refresh replaced this row. Only status
                // may declare success or offer the fallback after an ambiguous response.
                if (token) {
                    advancedRequest('launch', { launch_token: token }).catch(() => {
                        if (row.isConnected && summary.textContent === a.starting) summary.textContent = a.checking;
                    });
                }
                if (!row.isConnected) return;
                showPhase(queued);
                panel.remove();
                prepare.remove();
                summary.focus();
                clearTimeout(pollTimer);
                follow();
            } catch (error) {
                panelStatus.textContent = error.message || a.unavailable;
                busy = false;
                update();
            }
        });
    }

    function renderWordPressTables(item, data) {
        const list = element('ul', 'fw-diagnostic-tables');
        const panelId = 'fw-diagnostic-table-conversion';
        let openButton = null;
        let panel = null;
        for (const name of ['options', 'posts', 'postmeta']) {
            const table = data.tables?.[name];
            if (!table) continue;
            const row = element('li', 'fw-diagnostic-table');
            row.dataset.diagnosticTable = name;
            const description = element('div');
            description.append(element('code', '', name));
            if (table.engine) description.append(' — ' + table.engine);
            const state = element('p', table.state === 'limited' ? 'fw-diagnostic-table-limit' : '', c.tableStates[table.state]);
            if (name !== 'postmeta' || table.state !== 'limited') description.append(state);
            const actions = element('div', 'fw-diagnostic-repair-actions');
            row.append(description, actions);
            if (table.action && template && globalThis.filewardenMountWordPressTables) {
                const button = element('button', 'button button-primary');
                button.type = 'button';
                button.setAttribute('aria-expanded', 'false');
                const icon = element('span', 'fw-action-icon fw-icon-rotate-ccw');
                icon.setAttribute('aria-hidden', 'true');
                button.append(icon, document.createTextNode(table.state === 'pending' ? c.resume : c.convert));
                button.addEventListener('click', () => {
                    const wasOpen = openButton === button;
                    if (openButton) {
                        openButton.setAttribute('aria-expanded', 'false');
                        openButton.removeAttribute('aria-controls');
                        panel.remove();
                    }
                    openButton = null;
                    if (wasOpen) return;

                    panel = template.content.firstElementChild.cloneNode(true);
                    panel.classList.add('fw-diagnostic-table-panel');
                    row.append(panel);
                    openButton = button;
                    button.setAttribute('aria-expanded', 'true');
                    button.setAttribute('aria-controls', panelId);
                    globalThis.filewardenMountWordPressTables(panel, {
                        table: name,
                        engines: { [name]: table.engine },
                        onBusy: busy => {
                            run.disabled = busy;
                            for (const control of list.querySelectorAll('button[aria-expanded]')) control.disabled = busy;
                        },
                        onComplete: () => runDiagnostic(name),
                    });
                    panel.focus();
                });
                actions.append(button);
            }
            if (name === 'postmeta' && data.advanced && (table.state === 'limited' || data.advanced.state || data.pending === 'advanced-postmeta')) {
                mountAdvanced(row, actions, table, data.advanced, data.pending);
            }
            list.append(row);
        }
        item.append(list);
        if (!data.pending || data.pending === 'advanced-postmeta') return;

        if (data.pending === 'setup' || data.pending === 'legacy') {
            const setup = data.pending === 'setup';
            const actions = element('div', 'fw-diagnostic-repair-actions');
            const link = element('a', 'button', setup ? c.wizard : c.legacy);
            link.href = setup ? c.wizardURL : c.storageURL;
            if (!setup) {
                link.dataset.fwOpenStorage = 'true';
                link.dataset.fwRepairTarget = 'fw-wp-table-conversion';
            }
            actions.append(link);
            item.append(actions);
        } else {
            item.append(element('p', '', c.inProgress));
        }
    }

    async function runDiagnostic(converted = '') {
        if (run.disabled) return;
        run.disabled = true; download.disabled = true; report = null;
        output.replaceChildren(); details.hidden = true; status.className = ''; status.textContent = c.working;
        try {
            const body = new FormData();
            body.set('action', 'filewarden_diagnostic'); body.set('_ajax_nonce', c.nonce);
            const response = await fetch(c.endpoint, { method: 'POST', credentials: 'same-origin', body });
            const payload = await response.json();
            if (!response.ok || !payload.success || !Array.isArray(payload.data?.checks)) throw new Error(c.failed);
            report = payload.data;
            const worst = report.checks.some(row => row.state === 'blocked') ? 'blocked' : report.checks.some(row => row.state !== 'good') ? 'unknown' : 'good';
            status.className = 'fw-diagnostic-summary fw-diagnostic-' + worst;
            status.textContent = c[worst] + ' (' + report.checks.length + ')';
            for (const [id, title] of Object.entries(c.groups)) {
                const checks = report.checks.filter(row => row.group === id);
                if (!checks.length) continue;
                const group = element('details', 'fw-diagnostic-group');
                const state = checks.some(row => row.state === 'blocked') ? 'blocked' : checks.some(row => row.state !== 'good') ? 'unknown' : 'good';
                group.open = state !== 'good' || (id === 'database' && Boolean(converted || report.wordpress_tables?.pending || report.wordpress_tables?.advanced?.state));
                const summary = element('summary');
                summary.append(element('span', '', title), element('span', 'fw-diagnostic-badge fw-diagnostic-' + state, c.states[state]));
                group.append(summary);
                for (const row of checks) {
                    const item = element('div', 'fw-diagnostic-check');
                    const rowState = ['good', 'blocked', 'unknown'].includes(row.state) ? row.state : 'unknown';
                    const heading = element('div');
                    heading.append(element('strong', '', row.label), element('span', 'fw-diagnostic-badge fw-diagnostic-' + rowState, c.states[rowState]));
                    item.append(heading, element('p', '', row.message));
                    if (row.id === 'wp_tables' && report.wordpress_tables) {
                        item.classList.add('fw-diagnostic-repair', 'fw-diagnostic-repair-' + rowState);
                        if (row.reference) item.append(element('code', '', row.reference));
                        renderWordPressTables(item, report.wordpress_tables);
                        if (converted) {
                            const result = element('p', 'fw-diagnostic-converted', c.converted.replace('%s', converted));
                            result.tabIndex = -1;
                            item.append(result);
                        }
                    } else if (row.action === 'plugin_tables') {
                        const actions = element('div', 'fw-diagnostic-repair-actions');
                        const link = element('a', 'button', c.storage);
                        const destination = new URL(c.storageURL, location.href);
                        destination.searchParams.set('repair', 'plugin');
                        link.href = destination.href;
                        link.dataset.fwOpenStorage = 'true';
                        link.dataset.fwRepairTarget = 'fw-database-repair-section';
                        actions.append(link);
                        if (row.reference) actions.append(element('code', '', row.reference));
                        item.append(actions);
                    } else if (row.reference) {
                        item.append(element('code', '', row.reference));
                    }
                    group.append(item);
                }
                output.append(group);
            }
            details.querySelector('pre').textContent = JSON.stringify(report, null, 2);
            details.hidden = false; download.disabled = false;
            if (converted) output.querySelector('.fw-diagnostic-converted')?.focus();
        } catch (_) {
            status.className = 'fw-diagnostic-summary fw-diagnostic-unknown'; status.textContent = c.failed;
            globalThis.FileWardenNotices?.show({ type: 'error', message: c.failed });
        } finally { run.disabled = false; }
    }
    run.addEventListener('click', () => runDiagnostic());
    if (root.hasAttribute('data-postmeta-follow') && location.hash === '#fw-settings-diagnostic') runDiagnostic();
    download.addEventListener('click', () => {
        if (!report || download.disabled) return;
        const url = URL.createObjectURL(new Blob([JSON.stringify(report, null, 2)], { type: 'application/json' }));
        const anchor = document.createElement('a'); anchor.href = url; anchor.download = 'filewarden-diagnostic.json';
        document.body.append(anchor); anchor.click(); anchor.remove();
        setTimeout(() => URL.revokeObjectURL(url), 1000);
        globalThis.FileWardenNotices?.show({ type: 'info', message: c.downloaded });
    });
})();
