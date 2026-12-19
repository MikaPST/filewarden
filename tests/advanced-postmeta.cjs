/** Authenticated AJAX launch and WP-CLI fallback on a disposable MyISAM table. */
const assert = require('node:assert/strict');
const { execFile } = require('node:child_process');
const { promisify } = require('node:util');
const { chromium } = require('playwright');

assert.equal(process.env.FILEWARDEN_TESTING, '1');
const base = process.env.FILEWARDEN_URL;
assert.equal(new URL(base).hostname, '127.0.0.1');
const [php, ...cli] = JSON.parse(process.env.FW_TEST_WP_CLI);
const wp = (...args) => promisify(execFile)(php, [...cli, ...args], { timeout: 90000, windowsHide: true });
// Keep an expected restoration refusal distinct from an uncaught PHP error in the debug log.
const databaseCheck = () => wp('eval',
    'try { \\FileWarden\\BackupRestore::require_transactions(); } catch (\\RuntimeException $error) { \\WP_CLI::error($error->getMessage()); }');
const mode = process.env.FW_TEST_LAUNCH_MODE || 'fallback';
const direct = mode !== 'fallback';

async function login(context) {
    await context.request.get(base + '/wp-login.php');
    await context.request.post(base + '/wp-login.php', {
        form: { log: 'fw_admin', pwd: 'disposable-test-password', testcookie: '1' },
    });
}

async function verify(page, context) {
    const url = base + '/wp-admin/admin.php?page=filewarden-settings#fw-settings-diagnostic';
    const diagnostic = page.locator('#fw-settings-diagnostic');
    const run = diagnostic.locator('[data-diagnostic-run]');
    const row = diagnostic.locator('[data-diagnostic-table="postmeta"]');
    const report = async () => JSON.parse(await diagnostic.locator('.fw-diagnostic-report pre').textContent());
    const restoration = data => data.checks.find(item => item.id === 'wp_tables').state;
    await page.goto(url);
    await run.click();
    await row.waitFor();
    const prepare = row.getByRole('button', { name: /préparer.*avancée/i });
    const first = await report();
    const { rows, bytes } = first.wordpress_tables.tables.postmeta.size;
    const description = await row.innerText();
    assert.ok(rows > 200000 || bytes > 64 * 1024 * 1024);
    assert.equal(/200[^\d]?000/.test(description), rows > 200000);
    assert.equal(/64 Mio/.test(description), bytes > 64 * 1024 * 1024);
    assert.equal(restoration(first), 'blocked');
    assert.equal(first.wordpress_tables.advanced.direct, direct);
    assert.equal(first.wordpress_tables.advanced.ready, false);
    assert.equal(await prepare.count(), direct ? 1 : 0);
    if (!direct) assert.match(await row.innerText(), /WP-CLI/);
    const configuration = await page.evaluate(() => filewardenDiagnostic);
    const send = (operation, fields = {}) => context.request.post(configuration.endpoint, {
        form: { action: configuration.advanced.action, _ajax_nonce: configuration.advanced.nonce, operation, ...fields },
    });
    let response = await send('review', { _ajax_nonce: configuration.nonce });
    assert.equal(response.status(), 403);
    const launches = [];
    const isLaunch = request => request.url() === configuration.endpoint &&
        /name="operation"\s+launch\b/.test(request.postData() || '');
    page.on('request', request => {
        if (isLaunch(request)) launches.push(request);
    });
    let otherSession;
    let otherNonce;
    if (mode === 'unclaimed') {
        otherSession = await context.browser().newContext();
        await login(otherSession);
        const secondPage = await otherSession.newPage();
        await secondPage.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
        otherNonce = await secondPage.evaluate(() => filewardenDiagnostic.advanced.nonce);
        assert.notEqual(otherNonce, configuration.advanced.nonce);
        // Simulate a lost launch request, without modifying the queue or any database counter.
        await page.route(configuration.endpoint, route => isLaunch(route.request()) ? route.abort() : route.continue());
    }
    assert.equal((await send('launch')).status(), 403);
    assert.equal((await send('launch', { launch_token: 'a'.repeat(64) })).status(), 403);
    assert.equal((await context.request.get(configuration.endpoint, {
        params: { action: configuration.advanced.action, _ajax_nonce: configuration.advanced.nonce, operation: 'launch' },
    })).status(), 405);
    if (!direct) {
        response = await send('review');
        assert.equal((await response.json()).data.reference, 'FWDB_ADVANCED_WORKER');
        await wp('filewarden', 'postmeta-worker');
        await run.click();
    }
    async function confirm(exerciseChecks = false) {
        if (exerciseChecks) {
            const actions = row.locator('.fw-diagnostic-repair-actions > button');
            await prepare.waitFor();
            assert.equal(await actions.count(), 2);
            for (const width of [1440, 390, 320, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                const [copy, primary] = await actions.evaluateAll(buttons => buttons.map(button => button.getBoundingClientRect().toJSON()));
                if (width > 782) {
                    assert.equal(primary.left - copy.right, 12);
                    assert.equal(primary.top + primary.height / 2, copy.top + copy.height / 2);
                } else {
                    assert.equal(primary.top - copy.bottom, 12);
                    assert.equal(primary.width, copy.width);
                    assert.ok(copy.height >= 44 && primary.height >= 44);
                    assert.ok(copy.left >= 0 && primary.right <= width);
                }
            }
        }
        await prepare.click();
        const panel = diagnostic.locator('#fw-postmeta-advanced');
        const submit = panel.locator('[data-advanced-queue]');
        await panel.locator('[data-advanced-review]').click();
        await panel.locator('[data-advanced-confirm]').waitFor();
        assert.ok(await submit.isDisabled());
        await panel.locator('[name=backup]').check();
        await panel.locator('[name=maintenance]').check();
        assert.ok(await submit.isDisabled());
        await panel.locator('[name=advanced]').check();
        const disk = panel.locator('[name=disk]');
        if (await disk.isVisible()) {
            assert.ok(await submit.isDisabled());
            await disk.check();
        }
        if (exerciseChecks) {
            response = await send('queue', { backup: '1', maintenance: '1' });
            assert.equal((await response.json()).data.reference, 'FWDB_ADVANCED_CONFIRM');
            response = await send('queue', { backup: '1', maintenance: '1', advanced: '1', disk: '1', issued_at: '1', ticket: 'invalid' });
            assert.equal((await response.json()).data.reference, 'FWDB_REVIEW');
            for (const width of [1440, 390, 320]) {
                await page.setViewportSize({ width, height: 900 });
                assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
            }
        }
        const queued = page.waitForResponse(item =>
            item.url() === configuration.endpoint && /name="operation"\s+queue/.test(item.request().postData() || ''));
        const dispatch = direct && page.waitForRequest(isLaunch);
        await submit.click();
        const payload = await (await queued).json();
        assert.equal(payload.success, true);
        assert.equal(payload.data.state, 'queued');
        assert.equal(payload.data.waiting, direct ? 'direct' : '');
        if (!direct) {
            assert.ok(!('launch_token' in payload.data));
            return;
        }
        const launch = await dispatch;
        assert.equal(launch.method(), 'POST');
        assert.match(payload.data.launch_token, /^[a-f0-9]{64}$/);
        assert.ok(launch.postData().includes(payload.data.launch_token));
        return payload.data.launch_token;
    }
    let token = await confirm(true);
    if (mode === 'fallback') {
        await page.reload();
        await row.getByText(/en attente de la tâche serveur/i).waitFor();
        assert.equal(restoration(await report()), 'blocked');
        await assert.rejects(databaseCheck(), /Restoration requires transactional WordPress metadata tables/);
    } else if (mode === 'unclaimed') {
        const claim = { launch_token: token };
        // A valid nonce for the same administrator in another session cannot claim this operation.
        const crossSession = await otherSession.request.post(configuration.endpoint, {
            form: { action: configuration.advanced.action, _ajax_nonce: otherNonce, operation: 'launch', ...claim },
        });
        assert.equal(crossSession.status(), 403);
        assert.equal((await crossSession.json()).success, false);
        await otherSession.close();
        assert.equal((await send('launch', { ...claim, _ajax_nonce: configuration.nonce })).status(), 403);
        assert.equal((await send('launch', { launch_token: '0'.repeat(64) })).status(), 403);
        const state = (await (await send('status')).json()).data;
        assert.equal(state.waiting, 'direct');
        assert.ok(!('launch_token' in state) && !('launch_hash' in state));
        assert.ok(!JSON.stringify(state).includes(token));
        assert.equal((await (await send('review')).json()).data.reference, 'FWDB_ADVANCED_BUSY');
        await row.getByText(/démarrage direct n’a pas été confirmé/i).waitFor();
        assert.equal((await send('launch', claim)).status(), 403);
        await assert.rejects(databaseCheck(), /Restoration requires transactional WordPress metadata tables/);
    }

    if (process.env.FW_TEST_WP_INTERRUPT || mode === 'direct') {
        if (!direct) {
            await assert.rejects(wp('--require=' + process.env.FW_TEST_WP_INTERRUPT, 'filewarden', 'postmeta-worker'), { code: 91 });
        } else {
            // The fixture stops only the first AJAX worker after persisting its checkpoint.
            await page.reload();
        }
        await row.getByText(/conversion nécessite une intervention/i).waitFor();
        await page.waitForFunction(() => {
            const node = document.querySelector('.fw-diagnostic-report pre');
            try { return JSON.parse(node.textContent).wordpress_tables.advanced.state === 'interrupted'; }
            catch (_) { return false; }
        });
        const interrupted = await report();
        assert.equal(restoration(interrupted), 'blocked');
        assert.equal(interrupted.wordpress_tables.advanced.feedback.reference, 'FWDB_ADVANCED_INTERRUPTED');
        assert.equal(interrupted.wordpress_tables.tables.postmeta.engine, 'myisam');
        await assert.rejects(databaseCheck(), /Restoration requires transactional WordPress metadata tables/);
        if (direct) assert.equal((await send('launch', { launch_token: token })).status(), 403);
        const nextToken = await confirm();
        if (direct) assert.notEqual(nextToken, token);
        token = nextToken;
    }
    if (!direct || mode === 'unclaimed') await wp('filewarden', 'postmeta-worker');
    await row.getByText(/conversion vérifiée/i).waitFor();
    await page.waitForFunction(() => {
        const node = document.querySelector('.fw-diagnostic-report pre');
        try { return JSON.parse(node.textContent).checks.find(item => item.id === 'wp_tables').state === 'good'; }
        catch (_) { return false; }
    });
    assert.equal((await report()).wordpress_tables.tables.postmeta.engine, 'innodb');
    await databaseCheck();
    if (direct && mode !== 'unclaimed') {
        assert.equal((await report()).wordpress_tables.advanced.ready, false);
    }
    assert.equal(launches.length, mode === 'direct' ? 2 : Number(direct));
    if (token) {
        assert.equal((await send('launch', { launch_token: token })).status(), 403);
        assert.ok(!JSON.stringify(await report()).includes(token));
    }
    await wp('filewarden', 'postmeta-worker'); // A later tick does not replay the job.
}

(async () => {
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ reducedMotion: 'reduce' });
        await login(context);
        const page = await context.newPage();
        page.setDefaultTimeout(45000);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await verify(page, context);
        assert.deepEqual(errors, []);
        console.log('PASS advanced postmeta (' + mode + '): measured limits, nonce and confirmations, durable progress and restored eligibility.');
    } finally { await browser.close(); }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
