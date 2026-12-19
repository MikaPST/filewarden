// Real administrator workflow. Use only a disposable loopback installation.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const baseURL = process.env.FILEWARDEN_URL;
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(baseURL).hostname, '127.0.0.1');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ baseURL });
        page.setDefaultTimeout(75000);
        const errors = [];
        page.on('pageerror', e => errors.push(e.name));
        const client = page.request;
        await client.get('/wp-login.php');
        await client.post('/wp-login.php', {form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'}});
        await page.goto('/wp-admin/admin.php?page=filewarden-settings#fw-settings-storage');
        const panel = page.locator('#fw-migrate-storage');
        const start = panel.getByRole('button');
        const status = panel.getByRole('status');
        await start.waitFor();
        assert.equal(await start.isDisabled(), true);
        const action = 'filewarden_migrate_storage';
        const nonce = await panel.getAttribute('data-nonce');
        const request = '/wp-admin/admin-ajax.php';
        assert.equal((await client.get(request, {params:{action,nonce,confirmed:'1'}})).status(), 405);
        for (const form of [{action,nonce}, {action,nonce:'invalid',confirmed:'1'},
            {action,nonce,confirmed:'<b>1</b>'}, {action,nonce,confirmed:' 1'}, {action,nonce,'confirmed[]':'1'}]) {
            assert.equal((await client.post('/wp-admin/admin-ajax.php', {form})).status(), 403);
        }
        let count = 0;
        await page.route('**/admin-ajax.php', route => {
            if (route.request().postData()?.includes(action) && ++count === 2) return route.abort();
            return route.continue();
        });
        await panel.getByRole('checkbox').check();
        await start.click();
        await page.waitForFunction(() => {
            const panel = document.querySelector('#fw-migrate-storage');
            return panel.querySelector('[role=status]').textContent === panel.dataset.error;
        });
        assert.equal(count, 2);
        await page.reload();
        await start.waitFor();
        assert.match(await status.textContent(), /^[1-9]\d* \/ 27$/);
        await panel.getByRole('checkbox').check();
        await start.click();
        await page.waitForFunction(() => {
            const panel = document.querySelector('#fw-migrate-storage');
            return panel.querySelector('[role=status]').textContent.includes(panel.dataset.success);
        });
        await page.reload();
        assert.equal(await panel.count(), 0);
        assert.equal(await page.locator('[data-storage-status]').getAttribute('data-storage-status'), 'verified');
        assert.deepEqual(errors, []);
        console.log('PASS consent, nonce, interruption, persisted progress, resume and verified settings.');
    } finally { await browser.close(); }
})().catch(error => { console.error(error.message.slice(0,320)); process.exitCode = 1; });
