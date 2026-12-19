// Real backup and configuration-only restoration, reserved for disposable loopback sites.
const assert = require('node:assert/strict');
const {randomBytes} = require('node:crypto');
const {chromium} = require('playwright');
const baseURL = process.env.FILEWARDEN_URL;
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(baseURL).hostname, '127.0.0.1');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({baseURL});
        const client = page.request;
        await client.get('/wp-login.php');
        await client.post('/wp-login.php', {form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'}});
        await page.goto('/wp-admin/admin.php?page=filewarden-settings#fw-settings-backup');
        const {endpoint,nonce} = await page.evaluate(() => window.filewardenBackup);
        assert.equal(new URL(endpoint).origin,baseURL);
        const request = async (operation, fields, status=200) => {
            const response = await client.post(endpoint, {multipart:{
                action:'filewarden_backup', _ajax_nonce:nonce, operation, ...fields
            }});
            assert.equal(response.status(),status,operation+' HTTP '+response.status());
            const json = await response.json();
            assert.equal(json.success,status===200);
            return json.data;
        };
        const finish = async (job, status) => {
            for (let i=0; job.status === 'working' && i<15; ++i) {
                job = await request('tick',{id:job.id});
            }
            assert.equal(job.status,status);
            return job;
        };
        const phrase = randomBytes(24).toString('hex');
        const save = {phrase,confirmation:phrase,acknowledge:'1'};
        for (const components of ['null','{','{"settings":[]}', ' '.repeat(4097)+'{}']) {
            await request('backup',{...save,components},400);
        }
        const components = JSON.stringify({documents:false,folders:false,trash:false,permissions:false,
            creators:false,settings:true,appearance:false,audit:false});
        const ready = await finish(await request('backup',{...save,components}),'ready');
        assert.equal(new URL(ready.download).origin,baseURL);
        const encrypted = await (await client.get(ready.download)).body();
        assert.equal(encrypted.subarray(0,8).toString(),'FWBACK01');
        await request('cancel',{id:ready.id});
        const file = {name:'configuration.fwb',mimeType:'application/octet-stream',buffer:encrypted};
        const review = await finish(await request('restore',{file,phrase}),'review');
        assert.ok(review.configuration_only);
        const choices = JSON.stringify({creators:'current',settings:true,appearance:false,audit:false,permissions:false});
        const apply = {id:review.id,acknowledge:'1',roles:'{}',users:'{}',choices};
        for (const invalid of [{roles:'{"editor":[]}'},{roles:'{"author":"invalid-role"}'},
            {users:'{"1":false}'},{users:'{"invalid":1}'},{choices:'{"settings":{}}'},{acknowledge:'0'}]) {
            await request('apply',{...apply,...invalid},400);
        }
        const restored = await request('apply',apply);
        assert.equal(restored.status,'restored');
        console.log('PASS invalid backup forms refused, encrypted settings backup, review, mappings and restore.');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error.message.slice(0,180));process.exitCode=1;});
