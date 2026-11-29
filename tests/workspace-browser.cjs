/* Real WordPress workspace acceptance, run by viewer-browser.cjs on disposable fixtures. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
module.exports = async ({ page, context, base, fixture, name }) => {
    await page.setViewportSize({ width: 1600, height: 1000 });
    const workspaceURL = base + '/wp-admin/admin.php?page=filewarden&folder_id=' + fixture.policy_folder;
    await page.goto(workspaceURL);
    const inspector = page.locator('.fw-inspector');
    const navigate = async link => {
        const target = await link.getAttribute('href');
        if (['rights','move','copy','trash','restore','delete_folder'].includes(new URL(target).searchParams.get('panel'))) {
            await link.click();
            await page.locator('dialog.fw-action-dialog .fw-inspector form').waitFor();
            return;
        }
        await Promise.all([page.waitForURL(target), link.click()]);
    };
    const openFolderRights = async () => {
        await navigate(page.locator('.fw-folder-heading').getByRole('link', { name: 'Edit access rules' }));
        await inspector.locator('#inspector-policy').waitFor();
    };
    const openAction = async (filename, label) => {
        const row = page.locator('tbody tr').filter({ hasText: filename });
        await row.locator('.fw-context summary').click();
        await navigate(row.locator('.fw-context-menu').getByRole('link', { name: label, exact: true }));
        await inspector.waitFor();
    };
    await openFolderRights();
    await inspector.locator('[name="policy_type"]').selectOption('authenticated');
    await inspector.getByRole('button', { name: 'Save access rules' }).click();
    await page.waitForURL(/result=policy_saved/);
    assert.ok((await page.locator('.fw-notice-success').textContent()).includes('Access rules saved'));
    const publicRow = page.locator('tbody tr').filter({ hasText: 'policy-public.pdf' });
    assert.ok((await publicRow.textContent()).includes('Not public: restricted by its folder.'));
    await openAction('policy-inherit.pdf', 'Edit access rules');
    await page.waitForFunction(() => document.querySelector('dialog.fw-action-dialog .fw-close') === document.activeElement);
    await inspector.locator('[name="policy_type"]').selectOption('public');
    assert.ok(await inspector.locator('.fw-public-warning').isVisible());
    await inspector.locator('[name="policy_type"]').selectOption('inherit');
    assert.equal(await inspector.locator('.fw-public-warning').isVisible(), false);
    fs.mkdirSync('build/screenshots', { recursive: true });
    await inspector.locator('[name="policy_type"]').selectOption('public');
    await page.screenshot({ path: 'build/screenshots/workspace-' + name + '.png', fullPage: true });
    await page.keyboard.press('Escape');
    await inspector.waitFor({ state: 'hidden' });
    await openFolderRights();
    await inspector.locator('[name="policy_type"]').selectOption('public');
    await inspector.getByRole('button', { name: 'Save access rules' }).click();
    await page.waitForURL(/result=policy_saved/);
    await openAction('policy-inherit.pdf', 'Edit access rules');
    await inspector.locator('[name="policy_type"]').selectOption('authenticated');
    await inspector.getByRole('button', { name: 'Save access rules' }).click();
    await page.waitForURL(/result=policy_saved/);
    await openAction('policy-inherit.pdf', 'Edit access rules');
    assert.equal(await inspector.locator('[name="policy_type"]').inputValue(), 'authenticated');
    await inspector.locator('[name="policy_type"]').selectOption('inherit');
    await inspector.getByRole('button', { name: 'Save access rules' }).click();
    await page.waitForURL(/result=policy_saved/);
    // Each mutation uses the real form and its nonce, never test-only server hooks.
    await openAction('policy-public.pdf', 'Copy');
    await inspector.locator('#fw-destination').selectOption(String(fixture.policy_folder));
    await Promise.all([
        inspector.locator('.fw-destination-review').waitFor(),
        inspector.getByRole('button', { name: 'Review destination' }).click()
    ]);
    await page.waitForLoadState('load');
    const copyName = 'workspace-copy-' + name + '-' + Date.now() + '.pdf';
    await inspector.locator('#fw-transfer-name').fill(copyName);
    assert.equal(await inspector.locator('#fw-transfer-name').inputValue(), copyName);
    const copyRequest = page.waitForRequest(request => request.method() === 'POST' && new URLSearchParams(request.postData() || '').get('operation') === 'copy');
    await inspector.getByRole('button', { name: 'Confirm copy' }).click();
    assert.equal(new URLSearchParams((await copyRequest).postData()).get('name'), copyName);
    await page.waitForURL(/result=success/);
    const permanentURL = await page.getByRole('link', { name: copyName, exact: true }).getAttribute('href');
    await openAction(copyName, 'Move');
    await inspector.locator('#fw-destination').selectOption(String(fixture.public_folder_id));
    await inspector.getByRole('button', { name: 'Review destination' }).click();
    await inspector.getByRole('button', { name: 'Confirm move' }).click();
    await page.waitForURL(/result=success/);
    assert.equal(new URL(page.url()).searchParams.get('folder_id'), String(fixture.public_folder_id));
    await page.goto(base + '/wp-admin/admin.php?page=filewarden&folder_id=' + fixture.public_folder_id + '&search=' + encodeURIComponent(copyName));
    assert.equal(await page.getByRole('link', { name: copyName, exact: true }).getAttribute('href'), permanentURL);
    await openAction(copyName, 'Move to trash');
    await inspector.getByRole('button', { name: 'Move to trash' }).click();
    await page.waitForURL(/result=success/);
    assert.equal(await page.getByRole('link', { name: copyName, exact: true }).count(), 0);
    assert.equal((await context.request.get(permanentURL)).status(), 404);
    await navigate(page.locator('.fw-tabs').getByRole('link', { name: 'Trash', exact: true }));
    await navigate(page.locator('tbody tr').filter({ hasText: copyName }).getByRole('link', { name: 'Restore', exact: true }));
    await page.locator('.fw-trash-confirm').waitFor({state:'visible'});
    await Promise.all([
        page.waitForResponse(response=>response.request().method()==='POST'&&new URLSearchParams(response.request().postData()||'').get('operation')==='restore'),
        page.locator('.fw-trash-confirm').getByRole('button', { name: 'Restore', exact: true }).click()
    ]);
    await page.waitForURL(/result=success/);
    await page.waitForLoadState('load');
    assert.equal((await context.request.get(permanentURL)).status(), 200);
    await page.goto(workspaceURL);
    await page.locator('.fw-creation-actions').getByRole('link', { name: 'Add documents', exact: true }).click();
    await page.locator('form[data-filewarden-upload]').waitFor({ state: 'visible' });
    assert.equal(await page.locator('form[data-filewarden-upload]').count(), 1);
    assert.equal(await page.locator('.filewarden-documents').count(), 0);
    await page.screenshot({ path: 'build/screenshots/workspace-add-' + name + '.png', fullPage: true });
    await page.locator('.fw-creation-actions').getByRole('link', { name: 'Create subfolder', exact: true }).click();
    await page.locator('#fw-name').waitFor({ state: 'visible' });
    assert.equal(await page.locator('#fw-name').count(), 1);
    assert.equal(await page.locator('form[data-filewarden-upload]').count(), 0);
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto(workspaceURL);
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    await page.screenshot({ path: 'build/screenshots/workspace-mobile-' + name + '.png', fullPage: true });
};
