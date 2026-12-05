const assert = require('node:assert/strict');
const {chromium} = require('playwright');

(async () => {
    const base = process.env.FILEWARDEN_URL;
    assert.equal(new URL(base).hostname, '127.0.0.1');
    assert.equal(process.env.FILEWARDEN_TESTING, '1');
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({baseURL:base,viewport:{width:1700,height:950},permissions:['clipboard-read','clipboard-write']});
        await page.request.get('/wp-login.php');
        await page.request.post('/wp-login.php', {form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'}});
        await page.goto('/wp-admin/admin.php?page=filewarden-settings#fw-settings-notifications');
        await page.locator('[data-settings-section=storage]').click();
        const types = page.locator('.fw-import-settings');
        const guard = page.locator('.fw-attempt-panel');
        assert.equal(await guard.count(), 1);
        assert.equal(await guard.locator('.fw-attempt-list').count(), 1);
        assert.equal(await types.locator('[name=upload_mb]').count(), 1);
        assert.ok((await types.boundingBox()).y < (await guard.boundingBox()).y);
        assert.equal(await page.locator('[data-settings-section=documents]').count(), 0);
        const guardSwitch = guard.locator('[role=switch]');
        const switchBox = await guardSwitch.boundingBox();
        const labelBox = await guard.locator('.fw-attempt-switch strong').boundingBox();
        assert.ok(switchBox.x >= labelBox.x + labelBox.width - 1);
        assert.ok(Math.abs((switchBox.y+switchBox.height/2)-(labelBox.y+labelBox.height/2)) < 4);
        const formats = types.locator('#fw-allow-all-types');
        if (!await formats.isChecked()) {
            await formats.click();
            await page.locator('.fw-import-dialog[open] .fw-modal-close').click();
            assert.ok(!await formats.isChecked());
        }
        await page.locator('[data-settings-section=retention]').click();
        assert.ok((await page.locator('[name=trash_days]').boundingBox()).width < 150);
        await page.locator('[data-settings-section=general]').click();
        await page.locator('#fw-notification-seconds').selectOption('5');
        await page.locator('#fw-test-duration').click();
        await page.locator('.fw-notice-message, .fw-notice-content p').filter({hasText:'5'}).first().waitFor();
        await page.locator('[data-settings-section=accessibility]').click();
        const accessibility = page.locator('#fw-settings-accessibility');
        assert.equal(await accessibility.getByRole('switch').count(), 4);
        const icons = accessibility.locator('.fw-access-example-actions i');
        const colors = await icons.evaluateAll(nodes => nodes.map(node => getComputedStyle(node).backgroundColor));
        assert.deepEqual(colors, Array(3).fill('rgb(28, 41, 66)'));
        assert.match(await icons.nth(1).evaluate(node => getComputedStyle(node).maskImage), /chain.svg/);
        const underline = accessibility.locator('[role=switch][data-option=underline_links]');
        if (!await underline.isChecked()) {
            await Promise.all([page.waitForResponse(r=>r.url().endsWith('admin-ajax.php') && r.request().postData()?.includes('filewarden_accessibility')),underline.click()]);
            await page.waitForFunction(()=>document.querySelector('[data-option=underline_links]').checked);
        }
        assert.match(await accessibility.locator('.fw-access-example-link').evaluate(el=>getComputedStyle(el).textDecorationLine), /underline/);
        await page.locator('[data-settings-section=notifications]').click();
        const panel = page.locator('#fw-settings-notifications');
        await panel.waitFor({state:'visible'});
        const hook = panel.locator('[name=webhook]');
        await hook.uncheck();
        assert.ok(await panel.locator('[name=url]').isVisible());
        assert.ok(await panel.locator('[name=url]').isDisabled());
        await hook.check();
        assert.ok(await panel.locator('[name=url]').isVisible());
        await panel.locator('a[href*="fw_notice_design"]').click();
        await panel.locator('[name=custom]').check();
        await panel.locator('[name=show_name]').check();
        await panel.locator('[name=brand]').fill('FileWarden test');
        await panel.locator('[data-preset=terracotta]').click();
        const preview = page.frameLocator('.fw-mail-preview');
        const layout = panel.locator('.fw-mail-layout');
        const envelope = panel.locator('.fw-mail-envelope');
        assert.ok(await envelope.isVisible());
        assert.ok((await layout.boundingBox()).width>950);
        const frameBox = await panel.locator('.fw-mail-window').boundingBox();
        const example = panel.locator('.fw-example-action button');
        const exampleBox = await example.boundingBox();
        assert.ok(Math.abs(frameBox.x+frameBox.width/2-exampleBox.x-exampleBox.width/2)<2);
        assert.equal(await example.evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(241, 245, 249)');

        await preview.getByText('FileWarden test', {exact:true}).waitFor();
        await page.setViewportSize({width:390,height:800});
        const fieldsBox = await panel.locator('[data-fw-mail-custom]').boundingBox();
        const mobileMail = await panel.locator('.fw-mail-window').boundingBox();
        assert.ok(mobileMail.y>=fieldsBox.y+fieldsBox.height);
        assert.ok(mobileMail.x+mobileMail.width<=391);
        await page.setViewportSize({width:1700,height:950});
        const mail = await browser.newPage();
        try {
            await mail.setViewportSize({width:375,height:720});
            await mail.setContent(await panel.locator('.fw-mail-preview').getAttribute('srcdoc'));
            const mailCard = await mail.locator('[data-mail-card]').boundingBox();
            assert.ok(mailCard.width <= 375 && mailCard.x >= 0);
            assert.ok((await mail.locator('[data-mail-button] a').boundingBox()).height >= 40);
            assert.ok(await mail.locator('[data-mail-detail]').isVisible());
        } finally { await mail.close(); }
        await panel.locator('[name=custom]').uncheck();
        assert.ok(await panel.locator('[data-preset=terracotta]').isDisabled());
        await page.locator('[data-settings-section=accessibility]').click();
        const field = accessibility.locator('[role=switch][data-option=large_targets]');
        const initial = await field.isChecked();
        const toggle = async expected => {
            await field.click();
            await page.waitForFunction(value => {
                const input = document.querySelector('[data-option=large_targets]');
                return !input.disabled && input.checked === value;
            },expected);
        };
        try {
            await toggle(!initial);
            await page.reload();
            await page.locator('[data-settings-section=accessibility]').click();
            assert.equal(await field.isChecked(), !initial);
        } finally {
            if (await field.isChecked() !== initial) await toggle(initial);
        }
        await page.goto('/wp-admin/admin.php?page=filewarden-send');
        await page.locator('#fw-send-new').click();
        const create = page.locator('form').filter({has:page.locator('[name=kind]')});
        const title = 'Display test ' + Date.now();
        await create.locator('[name=title]').fill(title);
        await create.locator('[name=kind]').selectOption('text');
        await create.locator('[name=text]').fill('Synthetic sample');
        await Promise.all([page.waitForNavigation({waitUntil:'domcontentloaded'}), create.locator('[type=submit]').click()]);
        const row = page.locator('.fw-send-table tr').filter({hasText:title});
        assert.equal(await row.locator('.fw-compact-action').count(), 4);
        assert.equal(await row.locator('.fw-send-copy .fw-icon-chain').evaluate(el=>getComputedStyle(el).color),'rgb(28, 41, 66)');
        assert.equal((await row.locator('td').nth(3).locator('.fw-state.live').innerText()).trim(),'0 / 1');
        const expectedLink = await row.locator('input[type=url]').inputValue();
        await page.waitForFunction(async link => await navigator.clipboard.readText() === link, expectedLink);
        assert.ok(await page.locator('.fw-send-scroll').evaluate(el=>el.scrollWidth <= el.clientWidth+1));
        assert.ok(await row.locator('.fw-send-copy .fw-icon-chain').isVisible());
        await page.evaluate(()=>Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async()=>{throw new Error('Denied');}}}));
        const messages = await page.locator('.fw-notice-region [role=status]').count();
        await row.locator('.fw-send-copy').click();
        assert.ok(await row.locator('input[type=url]').isHidden());
        assert.ok(await page.locator('.fw-notice-region [role=status]').count() <= messages);
        await row.locator('.fw-send-copy').focus();
        await row.locator('.fw-send-copy').hover();
        assert.ok(await row.locator('.fw-send-copy .fw-action-tooltip').isVisible());
        await row.locator('[data-fw-dialog^=revoke-]').first().click();
        await page.locator('dialog[open] [data-fw-close]').first().click();
        assert.ok(await row.locator('.fw-send-copy').isVisible());
        await row.locator('[data-fw-dialog^=revoke-]').click();
        await Promise.all([page.waitForNavigation(), page.locator('dialog[open] [name=revoke]').click()]);
        assert.equal(await row.count(),0);
        await page.goto('/wp-admin/admin.php?page=filewarden-receive');
        await page.locator('[data-fw-dialog="fw-edit-save"]').click();
        const deposit = page.locator('dialog[open] form');
        const depositTitle = 'Clipboard deposit ' + Date.now();
        await deposit.locator('[name=title]').fill(depositTitle);
        await Promise.all([page.waitForNavigation(),deposit.locator('button[type=submit],button.button-primary').last().click()]);
        const received = page.locator('.fw-send-table tr').filter({hasText:depositTitle});
        const link = await received.locator('input[type=url]').inputValue();
        await page.waitForFunction(async value => await navigator.clipboard.readText() === value, link);
        assert.ok(await received.locator('input[type=url]').isHidden());
        await page.reload();
        assert.equal(await page.locator('[data-auto-copy]').count(),0);
        await page.goto('/wp-admin/admin.php?page=filewarden-audit');
        const picker = page.locator('[data-audit-picker]').first();
        await picker.locator('summary').click();
        const all = picker.locator('[data-toggle-all]');
        await all.uncheck();
        assert.equal(await picker.locator('input[name]:checked').count(),0);
        await all.check();
        const choices = picker.locator('input[type=checkbox][name]');
        assert.equal(await picker.locator('input[name]:checked').count(),await choices.count());
        await choices.first().uncheck();
        assert.ok(await all.evaluate(el=>el.indeterminate));
        console.log('PASS notification settings, webhook configuration and live HTML mail preview');
    } finally { await browser.close(); }
})().catch(error => {console.error(error); process.exitCode = 1;});
