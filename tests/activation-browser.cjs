/** Clean, disposable local WordPress with FileWarden installed but not yet activated. */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = process.env.FILEWARDEN_URL;
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(base).hostname, '127.0.0.1');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ reducedMotion: 'reduce' });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.setDefaultTimeout(15000);
        page.setDefaultNavigationTimeout(45000);
        await page.request.get(base + '/wp-login.php');
        await page.request.post(base + '/wp-login.php', {
            maxRedirects: 0, form: { log: 'fw_admin', pwd: 'disposable-test-password', testcookie: '1' },
        });
        const plugins = base + '/wp-admin/plugins.php';
        const invitation = page.locator('#filewarden-setup-invitation');
        const row = page.locator('tr[data-plugin="filewarden/filewarden.php"]');
        await page.goto(plugins);
        await row.locator('.activate a').click();
        await row.locator('.deactivate a').waitFor();
        assert.equal(new URL(page.url()).pathname, '/wp-admin/plugins.php');
        assert.doesNotMatch(await page.locator('body').innerText(), /Document is busy|unexpected output|Fatal error|Warning:|Notice:/i);
        const issue = process.env.FW_TEST_REQUIREMENT;
        if (issue) {
            const error = page.locator('.notice-error').filter({ hasText: 'FileWarden' });
            assert.match(await error.innerText(), issue === 'sqlite' ? /SQLite/ : /Fileinfo/);
            assert.equal(await page.locator('#toplevel_page_filewarden').count(), 0);
            assert.equal(await invitation.count(), 0);
            await page.goto(base + '/wp-admin/index.php');
            assert.equal(await error.count(), 0);
        } else {
            await invitation.waitFor();
            assert.equal(await page.locator('link[href*="/filewarden/assets/"],script[src*="/filewarden/assets/"]').count(), 0);
            assert.match(await page.locator('#toplevel_page_filewarden .wp-menu-image').evaluate(
                node => getComputedStyle(node, '::before').maskImage), /filewarden-menu-bouclier-cadenas/);
            const endpoint = base + '/wp-admin/admin-post.php';
            const action = 'filewarden_setup_invitation';
            const nonce = await invitation.locator('input[name="_wpnonce"]').inputValue();
            const submit = form => page.request.post(endpoint, { form: { action, ...form }, maxRedirects: 0 });
            assert.equal((await submit({ choice: 'later', _wpnonce: 'invalid' })).status(), 403);
            assert.equal((await submit({ choice: 'invalid', _wpnonce: nonce })).status(), 400);
            assert.equal((await page.request.get(endpoint + '?action=' + action + '&choice=later')).status(), 403);
            await page.reload();
            await invitation.locator('[value=later]').click();
            await page.waitForURL(plugins);
            await page.reload();
            assert.equal(await invitation.count(), 0);
            await row.locator('.deactivate a').click();
            await row.locator('.activate a').click();
            await row.locator('.deactivate a').waitFor();
            assert.equal(await invitation.count(), 0);
            await page.goto(base + '/wp-admin/admin.php?page=filewarden-settings#fw-settings-storage');
            await page.locator('a[href*="page=filewarden-setup"]').first().click();
            await page.locator('#fwsetup').waitFor();
        }
        assert.deepEqual(errors, []);
        console.log('PASS activation: ' + (issue || 'native invitation, nonce, Later, reactivation and manual setup'));
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
