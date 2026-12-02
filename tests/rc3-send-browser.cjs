/** Exercise installed candidate on a disposable loopback WordPress site. */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');
const base = process.env.FILEWARDEN_URL;
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(base).hostname, '127.0.0.1');

(async () => {
    const browser = await chromium.launch();
    try {
        const admin = await browser.newContext();
        const visitor = await browser.newContext();
        const page = await admin.newPage();
        const publicPage = await visitor.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        publicPage.on('pageerror', error => errors.push(error.message));
        await admin.request.get(base + '/wp-login.php');
        await admin.request.post(base + '/wp-login.php', {form: {log:'fw_admin', pwd:'disposable-test-password', testcookie:'1'}});
        const consoleUrl = base + '/wp-admin/admin.php?page=filewarden-send';
        async function create(kind, pass) {
            await page.goto(consoleUrl);
            await page.locator('#fw-send-new').click();
            const form = page.locator('form').filter({has: page.locator('[name=kind]')});
            await form.locator('[name=title]').fill('RC3 test');
            await form.locator('[name=kind]').selectOption(kind);
            if (kind === 'text') {
                await form.locator('[name=text]').fill('RC3 recipient test');
            } else {
                await form.locator('[data-choose]').click();
                await form.locator('[data-picker-search]').fill('renamed.txt');
                await form.locator('[data-results] button').filter({hasText:'renamed.txt'}).first().click();
                assert.equal(await form.locator('[name=external]').count(), 0);
            }
            assert.ok(await form.locator('[name=password]').isHidden());
            if (pass) {
                await form.locator('[name=protect]').check();
                await form.locator('[name=password]').fill(pass);
                assert.ok(await form.locator('output').innerText());
            }
            assert.equal(await form.locator('[name=limit]').inputValue(), '1');
            const expiry = form.locator('select[name=hours]');
            assert.equal(await expiry.inputValue(), '168');
            assert.deepEqual(await expiry.locator('option').evaluateAll(options => options.map(o => o.value)),
                ['1','24','48','72','168','336','720']);
            await expiry.selectOption('1');
            await form.locator('[type=submit]').click();
            await page.waitForURL(consoleUrl);
            return await page.locator('input[type=url]').first().inputValue();
        }
        const text = await create('text', '');
        await page.locator('.fw-send-edit-link').first().click();
        const edit = page.locator('#fw-send-edit');
        await edit.locator('[name=protect]').check();
        await edit.locator('[name=password]').fill('rc3-test-pass');
        assert.ok(await edit.locator('output').innerText());
        await edit.locator('[name=password]').fill('Rc3-new-test!42');
        assert.equal(await edit.locator('output').getAttribute('data-strength'), '2');
        await edit.locator('[type=submit]').click();
        await page.waitForURL(consoleUrl);
        assert.equal(await page.locator('input[type=url]').first().inputValue(), text);
        await publicPage.goto(text);
        assert.equal(await publicPage.locator('textarea').count(), 0);
        await publicPage.locator('[name=password]').fill('incorrect');
        await publicPage.locator('form button').click();
        assert.equal(await publicPage.locator('textarea').count(), 0);
        await publicPage.goto(text);
        await publicPage.locator('[name=password]').fill('Rc3-new-test!42');
        await publicPage.locator('form button').click();
        assert.equal(await publicPage.locator('textarea').inputValue(), 'RC3 recipient test');
        assert.equal(await publicPage.locator('textarea').evaluate(el => getComputedStyle(el).backgroundColor), 'rgb(255, 255, 255)');
        const area = await publicPage.locator('textarea').boundingBox();
        const copy = await publicPage.locator('#fw-copy-text').boundingBox();
        assert.ok(copy.y >= area.y + area.height + 15);
        assert.equal((await visitor.request.get(text)).status(), 404);
        await publicPage.goto(text);
        assert.match(await publicPage.locator('main').innerText(), /access limit|maximal d’accès/i);
        assert.equal(await publicPage.locator('main a[href*="wp-login"]').count(), 0);

        const external = await create('file', '');
        const sharedRow = page.locator('.fw-send-table tr').filter({has:page.locator('input[type=url]')}).first();
        const count = await sharedRow.locator('td').nth(2).innerText();
        await sharedRow.locator('[data-fw-dialog]').click();
        await page.frameLocator('dialog[open] iframe').locator('button[disabled]').waitFor();
        await page.locator('dialog[open] [data-fw-close]').click();
        assert.equal(await sharedRow.locator('td').nth(2).innerText(),count);
        await publicPage.goto(external);
        assert.ok(await publicPage.locator('img.fw-send-file-icon[src*="/icons/txt.svg"]').isVisible());
        const nonce = await publicPage.locator('[name=_wpnonce]').inputValue();
        const download = await visitor.request.post(external, {form:{_wpnonce:nonce}});
        assert.equal(download.status(), 200);
        assert.equal(await download.text(), 'FileWarden RC3 acceptance');
        assert.equal((await visitor.request.get(external)).status(), 404);
        const revoked = await create('text', '');
        await page.locator('[name=revoke]').first().click();
        assert.equal((await visitor.request.get(revoked)).status(), 404);
        await publicPage.goto(revoked);
        assert.equal(await publicPage.locator('main a[href*="wp-login"]').count(), 0);
        await page.goto(base + '/wp-admin/admin.php?page=filewarden-settings&fw_mode=user#fw-settings-roles');
        const search = page.locator('[name=fw_search]');
        assert.ok(await page.locator('.fw-directory tr').filter({hasText:'fw_admin'}).count());
        assert.ok(await search.isVisible());
        await search.fill('rc3_portal_member');
        await search.press('Enter');
        await page.locator('#fw-settings-roles a').filter({hasText:'rc3_portal_member'}).first().click();
        const grants = page.locator('[data-fw-grants]');
        await grants.locator('[value=deposit]').check();
        await grants.locator('[name=save]').click();
        const member = await browser.newContext();
        await member.request.get(base + '/wp-login.php');
        await member.request.post(base + '/wp-login.php', {form:{log:'rc3_portal_member',pwd:'disposable-rc3-local',testcookie:'1'}});
        const portal = await member.newPage();
        await portal.goto(base + '/wp-admin/admin.php?page=filewarden-library');
        const deposit = portal.locator('form').filter({has:portal.locator('[name=op][value=deposit]')});
        await deposit.locator('[type=file]').setInputFiles({name:'deposit-'+ Date.now()+'.txt',mimeType:'text/plain',buffer:Buffer.from('RC3 '+Date.now())});
        await deposit.locator('[type=submit]').click();
        await portal.waitForURL(/page=filewarden-library/);
        assert.equal(await portal.locator('select[name=folder]').count(), 0);
        assert.equal((await member.request.get(consoleUrl)).status(), 403);
        await grants.locator('[value=send]').check();
        await grants.locator('[name=save]').click();
        await portal.goto(consoleUrl);
        assert.equal(await portal.locator('.fw-send-edit-link').count(), 0);
        await portal.locator('#fw-send-new').click();
        const delegated = portal.locator('#fw-send-create form');
        assert.equal(await delegated.locator('[name=external]').count(), 0);
        await delegated.locator('[name=kind]').selectOption('text');
        await delegated.locator('[name=title]').fill('Delegated Send');
        await delegated.locator('[name=text]').fill('Temporary delegated text');
        await delegated.locator('[type=submit]').click();
        const memberLink = await portal.locator('input[type=url]').first().inputValue();
        assert.equal((await visitor.request.get(memberLink)).status(), 200);
        await page.locator('[data-fw-grants] [name=remove]').click();
        assert.equal((await visitor.request.get(memberLink)).status(), 404);
        assert.equal((await member.request.get(base+'/wp-admin/admin.php?page=filewarden-library')).status(), 403);
        await member.close();
        await page.goto(base + '/wp-admin/admin.php?page=filewarden');
        const folderLink = page.getByRole('link', {name:/^RC3 shared/}).first();
        const folderUrl = await folderLink.getAttribute('href');
        await page.goto(new URL(folderUrl, base).href);
        const shortcut = page.locator('a.fw-send-shortcut').first();
        const shortcutUrl = new URL(await shortcut.getAttribute('href'),base);
        await page.goto(shortcutUrl.href);
        assert.equal(await page.locator('dialog[open] [name=document]').inputValue(), shortcutUrl.searchParams.get('document'));
        await page.goto(new URL(folderUrl, base).href);
        await page.locator('a[href*="panel=folder_rights"]').first().click();
        await page.locator('dialog[open] select[name=policy_type]').waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('dialog[open]').count(), 0);
        const folderId = new URL(folderUrl, base).searchParams.get('folder_id');
        await publicPage.goto(base + '/wp-admin/admin-post.php?action=filewarden_folder&folder_id=' + folderId);
        await publicPage.locator('.fw-empty-state .fw-login').waitFor();
        assert.equal(await publicPage.getByText('renamed.txt').count(), 0);
        assert.deepEqual(errors, []);
        console.log('PASS: password gate, text, limited downloads, restricted file, external file, revocation and settings navigation.');
    } finally {
        await browser.close();
    }
})().catch(error => {console.error(error.message);process.exitCode=1;});
