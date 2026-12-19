/* Explicit review and confirmation; one real server-verified DDL unit per request. */
(() => {
    'use strict';
    const config = globalThis.filewardenWordPressTables;
    if (!config) return;

    function mount(root, {engines, table, onBusy = () => {}, onComplete = () => {}} = {}) {
        const check = root.querySelector('[data-wp-table-check]');
        const convert = root.querySelector('[data-wp-table-convert]');
        if (!check || !convert) return;

        const status = root.querySelector('[data-wp-table-status]');
        const backup = root.querySelector('[data-wp-table-backup]');
        const maintenance = root.querySelector('[data-wp-table-maintenance]');
        const disk = root.querySelector('[data-wp-table-disk]');
        const reviewPanel = root.querySelector('[data-wp-table-review]');
        const recheck = root.querySelector('[data-wp-table-recheck]');
        let review = null;
        let busy = false;

        function showEngines(values) {
            const list = root.querySelector('[data-wp-table-engines]');
            list.replaceChildren();
            for (const name of ['options', 'posts', 'postmeta']) {
                if (!values?.[name]) continue;
                const item = document.createElement('li');
                const label = document.createElement('code');
                label.textContent = name;
                item.append(label, ' — ' + values[name]);
                list.append(item);
            }
        }

        function updateConfirmation() {
            convert.disabled = busy || !review || !backup.checked || !maintenance.checked || (!review.disk_measured && !disk.checked);
        }

        function setBusy(active) {
            busy = active;
            check.disabled = active;
            for (const input of [backup, maintenance, disk]) input.disabled = active;
            updateConfirmation();
            onBusy(active);
        }

        function failure(message, reference = '', table = '') {
            return Object.assign(new Error(message), {reference, table});
        }

        function showStatus(message) {
            status.classList.remove('fw-table-error');
            status.textContent = message;
        }

        function showFailure(error, preflight) {
            const heading = document.createElement('strong');
            heading.textContent = preflight ? config.preflightFailed : config.conversionFailed;
            const message = document.createElement('span');
            message.dataset.wpTableErrorMessage = '';
            message.textContent = error.message || (preflight ? config.checkError : config.error);
            status.classList.add('fw-table-error');
            status.replaceChildren(heading, message);
            if (['options', 'posts', 'postmeta'].includes(error.table)) {
                const table = document.createElement('code');
                table.textContent = error.table;
                status.append(table);
            }
            if (typeof error.reference === 'string' && /^FWDB_[A-Z_]+$/.test(error.reference)) {
                const code = document.createElement('code');
                code.textContent = error.reference;
                status.append(code);
            }
        }

        async function request(operation) {
            const body = new FormData();
            body.set('action', table ? config.diagnosticAction : config.action);
            body.set('_ajax_nonce', table ? config.diagnosticNonce : config.nonce);
            if (table) body.set('table', table);
            body.set('operation', operation);
            if (operation === 'convert') {
                body.set('proof', review.proof);
                body.set('reviewed_at', review.reviewed_at);
                body.set('confirmed', backup.checked && maintenance.checked ? '1' : '0');
                body.set('disk_confirmed', disk.checked ? '1' : '0');
            }
            const fallback = operation === 'preflight' ? config.checkError : config.error;
            let response, payload;
            try {
                response = await fetch(config.endpoint, {method: 'POST', credentials: 'same-origin', body});
                if (response.status === 401 || response.status === 403) throw failure(config.requestDenied, 'FWDB_REQUEST');
                payload = await response.json();
            } catch (error) {
                throw error?.reference ? error : failure(fallback, 'FWDB_RESPONSE');
            }
            if (!response.ok || !payload?.success) {
                const feedback = payload?.data;
                throw failure(feedback?.message || fallback, feedback?.reference || 'FWDB_RESPONSE', feedback?.table);
            }
            return payload.data;
        }

        const showProgress = count => showStatus(table ? config.tableVerified : config.progress.replace('%d', String(count)));
        for (const input of [backup, maintenance, disk]) input.addEventListener('change', updateConfirmation);
        if (engines) showEngines(engines);

        check.addEventListener('click', async () => {
            if (busy) return;
            setBusy(true);
            showStatus(config.working);
            try {
                review = await request('preflight');
                showEngines(review.engines);
                reviewPanel.hidden = false;
                root.querySelector('[data-wp-table-capacity]').textContent = review.disk_measured ? config.measured : config.unknown;
                root.querySelector('[data-wp-table-disk-label]').hidden = review.disk_measured;
                if (review.completed) showProgress(review.completed);
                else showStatus('');
            } catch (error) {
                review = null;
                reviewPanel.hidden = true;
                showFailure(error, true);
            } finally {
                setBusy(false);
            }
        });

        convert.addEventListener('click', async () => {
            if (convert.disabled) return;
            setBusy(true);
            showStatus(config.working);
            let completed = false;
            try {
                let result;
                do {
                    result = await request('convert');
                    showEngines(result.engines);
                    showProgress(result.completed);
                } while (!result.done);
                completed = true;
                review = null;
                reviewPanel.hidden = true;
                if (recheck) {
                    showStatus(config.done);
                    recheck.hidden = false;
                }
            } catch (error) {
                showFailure(error, false);
            } finally {
                setBusy(false);
            }
            if (completed) onComplete();
        });

        recheck?.addEventListener('click', () => setTimeout(() => document.querySelector('[data-diagnostic-run]')?.click(), 0));
    }

    const settingsPanel = document.querySelector('.fw-wp-conversion');
    if (settingsPanel) mount(settingsPanel);
    globalThis.filewardenMountWordPressTables = mount;
})();
