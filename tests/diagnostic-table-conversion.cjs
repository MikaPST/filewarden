/** Single-table conversion with a real, oversized MyISAM postmeta fixture. */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

assert.equal(process.env.FILEWARDEN_TESTING, '1');
const base = process.env.FILEWARDEN_URL;
assert.equal(new URL(base).hostname, '127.0.0.1');

async function verifyConversion(page, request) {
    await page.goto(base + '/wp-admin/admin.php?page=filewarden-settings#fw-settings-diagnostic');
    const diagnostic = page.locator('#fw-settings-diagnostic');
    const run = diagnostic.locator('[data-diagnostic-run]');
    const json = diagnostic.locator('.fw-diagnostic-report pre');
    const table = name => diagnostic.locator('[data-diagnostic-table="' + name + '"]');
    const readReport = async () => JSON.parse(await json.textContent());
    const restoration = report => report.checks.find(row => row.id === 'wp_tables').state;

    await run.click();
    await table('posts').getByRole('button').waitFor();
    const before = await readReport();
    assert.equal(restoration(before), 'blocked');
    assert.equal(before.wordpress_tables.tables.options.state, 'verified');
    assert.equal(before.wordpress_tables.tables.postmeta.state, 'limited');
    assert.equal(await table('postmeta').getByRole('button', { name: 'Préparer la conversion vers InnoDB', exact: true }).count(), 0);

    const config = await page.evaluate(() => globalThis.filewardenWordPressTables);
    const post = (name, operation, fields = {}) => request.post(config.endpoint, {
        form: {
            action: config.diagnosticAction,
            _ajax_nonce: config.diagnosticNonce,
            table: name,
            operation,
            ...fields,
        },
    });
    const deny = await post('posts', 'preflight', { _ajax_nonce: config.nonce });
    assert.equal(deny.status(), 403);
    const unknown = await post('users', 'preflight');
    assert.equal(unknown.status(), 400);
    assert.equal((await unknown.json()).data.reference, 'FWDB_SCOPE');
    const oversized = await post('postmeta', 'preflight');
    assert.equal(oversized.status(), 400);
    assert.equal((await oversized.json()).data.reference, 'FWDB_TABLE_LIMIT');

    const prepared = (await (await post('posts', 'preflight')).json()).data;
    const review = { reviewed_at: prepared.reviewed_at, proof: prepared.proof, disk_confirmed: '1' };
    const unconfirmed = await post('posts', 'convert', review);
    assert.equal(unconfirmed.status(), 400);
    const wrongTable = await post('options', 'convert', { ...review, confirmed: '1' });
    assert.equal(wrongTable.status(), 400);
    assert.equal((await wrongTable.json()).data.reference, 'FWDB_REVIEW');

    await table('posts').getByRole('button').click();
    const panel = diagnostic.locator('#fw-diagnostic-table-conversion');
    const convert = panel.locator('[data-wp-table-convert]');
    await panel.locator('[data-wp-table-check]').click();
    await panel.locator('[data-wp-table-review]').waitFor();
    assert.ok(await convert.isDisabled());
    await panel.locator('[data-wp-table-backup]').check();
    assert.ok(await convert.isDisabled());
    await panel.locator('[data-wp-table-maintenance]').check();
    const disk = panel.locator('[data-wp-table-disk]');
    if (await disk.isVisible()) {
        assert.ok(await convert.isDisabled());
        await disk.check();
    }
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: 900 });
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 1));
    }
    await convert.click();
    await diagnostic.locator('.fw-diagnostic-converted').waitFor();
    const after = await readReport();
    assert.equal(restoration(after), 'blocked');
    assert.equal(after.wordpress_tables.tables.posts.state, 'verified');
    assert.equal(after.wordpress_tables.tables.posts.engine, 'innodb');
    assert.equal(after.wordpress_tables.tables.postmeta.state, 'limited');
    assert.equal(after.wordpress_tables.tables.postmeta.engine, 'myisam');
    assert.equal(after.checks.find(row => row.id === 'jobs').state, 'good');
}

(async () => {
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ reducedMotion: 'reduce' });
        await context.request.get(base + '/wp-login.php');
        await context.request.post(base + '/wp-login.php', {
            form: { log: 'fw_admin', pwd: 'disposable-test-password', testcookie: '1' },
        });
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await verifyConversion(page, context.request);
        assert.deepEqual(errors, []);
        console.log('PASS Diagnostic: scoped confirmations and nonce, small posts converted, oversized postmeta still blocks restoration.');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
