/** First install on a disposable WordPress site whose options table starts in MyISAM. */
const assert = require('node:assert/strict');
const path = require('node:path');
const { chromium } = require('playwright');

assert.equal(process.env.FILEWARDEN_TESTING, '1');
const base = process.env.FILEWARDEN_URL;
assert.equal(new URL(base).hostname, '127.0.0.1');

(async () => {
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'reduce' });
        await context.request.get(base + '/wp-login.php');
        await context.request.post(base + '/wp-login.php', {
            form: { log: 'fw_admin', pwd: 'disposable-test-password', testcookie: '1' },
        });
        const page = await context.newPage();
        page.setDefaultTimeout(20000);
        const wizard = page.locator('#fwsetup');
        const action = name => wizard.locator('[data-act="' + name + '"]');
        const idle = () => page.waitForFunction(() => !document.querySelector('#fwsetup')?.hasAttribute('aria-busy'));
        const ajax = base + '/wp-admin/admin-ajax.php';
        const errors = [];
        context.on('page', tab => tab.on('pageerror', error => errors.push(error.message)));
        page.on('pageerror', error => errors.push(error.message));

        await page.goto(base + '/wp-admin/admin.php?page=filewarden-setup');
        await wizard.waitFor();
        const nonce = await page.evaluate(() => window.fwSetup.nonce);
        const setupConversion = await page.evaluate(() => ({
            action: globalThis.filewardenWordPressTables.action,
            nonce: globalThis.filewardenWordPressTables.nonce,
        }));
        const denied = await context.request.post(ajax, {
            form: { action: 'filewarden_setup', op: 'preflight', nonce: 'invalid' },
        });
        assert.equal(denied.status(), 403);
        const deniedRestoration = await context.request.post(ajax, {
            form: {action:'filewarden_wp_tables', operation:'preflight', _ajax_nonce:setupConversion.nonce},
        });
        assert.equal(deniedRestoration.status(), 403);
        const deniedAnonymous = await browser.newContext();
        try {
            const response = await deniedAnonymous.request.post(ajax, {
                form: { action: 'filewarden_setup', op: 'preflight', nonce },
            });
            assert.equal(response.status(), 400);
        } finally {
            await deniedAnonymous.close();
        }

        await action('auto').click();
        await action('next').click();
        await wizard.getByText('Base de données · Options WordPress', { exact: true }).waitFor();
        await idle();
        assert.ok(await action('next').isDisabled());
        assert.equal(await wizard.locator('nav .step-issue').count(), 0);
        await page.setViewportSize({ width: 390, height: 800 });
        assert.ok(await wizard.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
        if (process.env.FW_SETUP_SCREENSHOTS) await wizard.screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '01-prerequis.png')});
        await page.setViewportSize({ width: 1440, height: 900 });

        const diagnosticLink = wizard.getByRole('link', {name:'Ouvrir le Diagnostic'});
        const [diagnostic] = await Promise.all([page.waitForEvent('popup'), diagnosticLink.click()]);
        await diagnostic.locator('[data-diagnostic-run]').click();
        const repair = diagnostic.locator('.fw-diagnostic-repair-blocked');
        await repair.waitFor();
        const conversion = repair.locator('[data-diagnostic-table="options"]')
            .getByRole('button', {name:'Préparer la conversion vers InnoDB'});
        assert.ok(await conversion.evaluate(node => node.classList.contains('button-primary')));
        assert.ok(await repair.getByText('FWB_DATABASE', {exact:true}).isVisible());
        if (process.env.FW_SETUP_SCREENSHOTS) await repair.screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '02-diagnostic.png')});
        await diagnostic.close();

        await action('custom').click();
        await wizard.locator('[data-key="path"]').fill(process.env.FW_SETUP_PRIVATE);
        const prepare = action('table-conversion');
        assert.equal(await prepare.getAttribute('aria-expanded'), 'false');
        await prepare.click();
        const helper = wizard.locator('#fw-wp-table-conversion');
        await helper.waitFor();
        assert.equal(await prepare.getAttribute('aria-expanded'), 'true');
        assert.equal(await helper.evaluate(node => document.activeElement===node), true);
        assert.match(await helper.innerText(), /options — myisam/i);
        assert.deepEqual(await helper.locator('[data-wp-table-engines] code').allTextContents(), ['options']);
        assert.match(page.url(), /page=filewarden-setup/);
        assert.ok(await helper.locator('[data-wp-table-convert]').isDisabled());
        const reviewResponse = page.waitForResponse(response => {
            const body = response.request().postData() || '';
            return response.url()===ajax && body.includes(setupConversion.action) && body.includes('preflight');
        });
        await helper.locator('[data-wp-table-check]').click();
        if (process.env.FW_SETUP_LOCK_DENIED) {
            const status = helper.locator('[data-wp-table-status]');
            await status.getByText('FWDB_LOCK_PERMISSION', {exact:true}).waitFor();
            assert.match(await status.innerText(), /LOCK TABLES/);
            assert.ok(await helper.locator('[data-wp-table-convert]').isDisabled());
            assert.ok(await helper.locator('[data-wp-table-review]').isHidden());
            assert.match(await helper.innerText(), /options — myisam/i);
            if (process.env.FW_SETUP_SCREENSHOTS) await helper.screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '05-verrouillage-refuse.png')});
            assert.deepEqual(errors, []);
            console.log('PASS denied SQL locks: safe guided feedback and no conversion.');
            return;
        }
        await helper.locator('[data-wp-table-review]').waitFor();
        const review = await (await reviewResponse).json();
        assert.deepEqual(review.data.engines, {options:'myisam'});
        const capacity = await helper.locator('[data-wp-table-capacity]').innerText();
        const measured = await page.evaluate(() => globalThis.filewardenWordPressTables.measured);
        assert.equal(await helper.locator('[data-wp-table-disk-label]').isVisible(), capacity !== measured);
        if (process.env.FW_SETUP_DISK_RESTRICTED) {
            assert.notEqual(capacity, measured);
            assert.ok(await helper.locator('[data-wp-table-disk-label]').isVisible());
        }
        if (process.env.FW_SETUP_SCREENSHOTS) await helper.screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '04-conversion-assistant.png')});
        await page.setViewportSize({ width: 390, height: 800 });
        assert.ok(await wizard.evaluate(node => node.scrollWidth <= node.clientWidth + 1));
        await page.setViewportSize({ width: 1440, height: 900 });
        const confirm = async () => {
            await helper.locator('[data-wp-table-backup]').check();
            assert.ok(await helper.locator('[data-wp-table-convert]').isDisabled());
            await helper.locator('[data-wp-table-maintenance]').check();
            const disk = helper.locator('[data-wp-table-disk]');
            if (await disk.isVisible()) await disk.check();
        };
        await confirm();
        if (process.env.FW_SETUP_RESUME) {
            await context.route(ajax, async route => {
                const body = route.request().postData() || '';
                if (body.includes(setupConversion.action) && body.includes('\r\n\r\nconvert\r\n')) {
                    const response = await route.fetch();
                    const payload = await response.json();
                    assert.equal(payload.data.done, true);
                    assert.deepEqual(payload.data.engines, {options:'innodb'});
                    await route.abort();
                } else await route.continue();
            });
        }
        await helper.locator('[data-wp-table-convert]').click();
        if (process.env.FW_SETUP_ALTER_DENIED) {
            await helper.locator('[data-wp-table-status]').getByText('FWDB_ALTER_PERMISSION', {exact:true}).waitFor();
            assert.match(await helper.innerText(), /options — myisam/i);
            assert.deepEqual(errors, []);
            console.log('PASS denied ALTER: conversion interruption is distinct from a prerequisite failure.');
            return;
        }
        if (process.env.FW_SETUP_RESUME) {
            await page.waitForFunction(() => document.querySelector('[data-wp-table-error-message]')?.textContent === globalThis.filewardenWordPressTables.error);
            await context.unroute(ajax);
            await page.reload();
        }
        await wizard.getByText('Prérequis de la base de données vérifiés', {exact:true}).waitFor();
        assert.equal(await helper.count(), 0);
        assert.equal(await action('custom').getAttribute('aria-pressed'),'true');
        assert.equal(await wizard.locator('[data-key="path"]').inputValue(),process.env.FW_SETUP_PRIVATE);
        if (process.env.FW_SETUP_DISK_RESTRICTED) {
            assert.deepEqual(errors, []);
            console.log('PASS restricted disk measurement: manual acknowledgement and conversion.');
            return;
        }
        await action('managed').click();
        await idle();
        assert.ok(await action('next').isEnabled());
        assert.equal(await action('managed').getAttribute('aria-pressed'),'true');
        for (let step=1; step<6; step++) {
            await action('next').click();
            await idle();
        }
        const webhook = wizard.locator('[data-key="webhook"]');
        await webhook.check();
        await wizard.locator('[data-key="url"]').fill('https://localhost/');
        await action('next').click();
        await idle();
        await action('next').click();
        await wizard.locator('.review-issue [data-act="edit6"]').waitFor();
        await action('edit6').click();
        const url = wizard.locator('[data-key="url"]');
        assert.equal(await url.inputValue(), 'https://localhost/');
        assert.equal(await url.getAttribute('aria-invalid'), 'true');
        assert.equal(await url.evaluate(node => document.activeElement===node), true);
        await webhook.uncheck();
        await action('next').click();
        await idle();
        await wizard.getByRole('heading', {name:'Vérifier la configuration'}).waitFor();
        await action('next').click();
        await wizard.getByText('Contrôle HTTPS non concluant', {exact:true}).waitFor();
        assert.equal(await wizard.locator('.review-issue [data-act="edit1"]').count(), 1);
        assert.equal(await wizard.locator('#fwsetup-issue').evaluate(node => document.activeElement===node), true);
        if (process.env.FW_SETUP_SCREENSHOTS) await wizard.screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '03-recapitulatif.png')});
        await action('edit1').click();
        await wizard.getByRole('heading', {name:'Où souhaitez-vous stocker vos documents ?'}).waitFor();
        assert.ok(await wizard.getByRole('link', {name:'Ouvrir le Diagnostic'}).isVisible());
        await action('custom').click();
        await wizard.locator('[data-key="path"]').fill(process.env.FW_SETUP_PRIVATE);
        await action('verify').click();
        await idle();
        await action('next').click();
        await idle();
        await wizard.getByRole('heading', {name:'Vérifier la configuration'}).waitFor();
        await action('next').click();
        await wizard.getByRole('heading', {name:'Configuration appliquée'}).waitFor();
        if (process.env.FW_SETUP_LARGE_POSTMETA) {
            await page.goto(base + '/wp-admin/admin.php?page=filewarden-settings#fw-settings-diagnostic');
            await page.locator('[data-diagnostic-run]').click();
            await page.locator('.fw-diagnostic-report').waitFor();
            const report = page.locator('.fw-diagnostic-report pre');
            const checks = JSON.parse(await report.textContent()).checks;
            assert.equal(checks.find(row => row.id==='wp_tables').state,'blocked');
            assert.equal(checks.find(row => row.id==='plugin_tables').state,'good');
            assert.match(await page.locator('.fw-diagnostic-repair-blocked').innerText(), /restauration FileWarden reste bloquée/);
            if (process.env.FW_SETUP_SCREENSHOTS) await page.locator('.fw-diagnostic-repair-blocked').screenshot({path: path.join(process.env.FW_SETUP_SCREENSHOTS, '06-restauration-bloquee.png')});
            const restoreNonce = await page.evaluate(() => globalThis.filewardenWordPressTables.nonce);
            const blocked = await context.request.post(ajax, {
                form:{action:'filewarden_wp_tables', operation:'preflight', _ajax_nonce:restoreNonce},
            });
            assert.equal(blocked.status(), 400);
            const failure = (await blocked.json()).data;
            assert.equal(failure.reference, 'FWDB_TABLE_LIMIT');
            assert.equal(failure.table, 'postmeta');
            console.log('PASS large postmeta: setup completed while Diagnostic and the restoration converter remain blocked.');
        }
        assert.deepEqual(errors, []);
        console.log('PASS inline InnoDB conversion, explicit confirmation, automatic database recheck, preserved storage choices and setup error recovery.');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
