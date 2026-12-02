/** Run against a disposable loopback installation with the RC3 candidate active. */
const assert = require('node:assert/strict');
const {request, chromium} = require('playwright');

(async () => {
    const base = process.env.FILEWARDEN_URL;
    assert.equal(new URL(base).hostname, '127.0.0.1');
    assert.equal(process.env.FILEWARDEN_TESTING, '1');
    const admin = await request.newContext({baseURL: base});
    const guest = await request.newContext({baseURL: base});
    const endpoint = '/wp-admin/admin-post.php';
    const consolePath = '/wp-admin/admin.php?page=filewarden-receive';
    const nonce = html => {
        const match = html.match(/name="_wpnonce" value="([^"]+)"/);
        assert.ok(match, 'Missing form nonce: '+(html.match(/<title>(.*?)<\/title>/s)?.[1] || html.slice(0,320)));
        return match[1];
    };
    try {
        await admin.get('/wp-login.php');
        await admin.post('/wp-login.php', {form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'}});
        const create = {action:'filewarden_receive_manage',box:'',op:'save',title:'Receive acceptance',cap:'1',batch:'3',hours:'1',protected:'on',password:'Example-receive-pass'};
        create._wpnonce = nonce(await (await admin.get(consolePath)).text());
        assert.equal((await admin.post(endpoint,{form:create})).status(),200);
        let html = await (await admin.get(consolePath)).text();
        const link = html.match(/value="([^"]*action=filewarden_receive(?:&amp;|&#038;)[^"]+)"/)[1].replace(/&amp;|&#038;/g,'&');
        const id = new URL(link).searchParams.get('box');
        const boxNonce = nonce(html.slice(html.indexOf('name="box" value="'+id+'"')));
        const action = (op,others={}) => admin.post(endpoint,{form:{...create,box:id,_wpnonce:boxNonce,op,...others}});
        const tampered = new URL(link);
        tampered.searchParams.set('k','invalid');
        assert.equal((await guest.get(tampered.href)).status(),404);
        const formNonce = nonce(await (await guest.get(link)).text());
        const file = {name:'Estimate.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n1 0 obj\n<<>>\nendobj\n%%EOF')};
        const upload = (password,fileValue=file) => guest.post(link,{multipart:{_wpnonce:formNonce,password,'documents[]':fileValue}});
        assert.equal((await upload('wrong')).status(),400);
        assert.equal((await upload(create.password,{...file,name:'unknown.xyz'})).status(),400);
        assert.equal((await upload(create.password,{...file,buffer:Buffer.alloc(1048577)})).status(),400);
        const excess = new FormData();
        excess.append('_wpnonce',formNonce);
        excess.append('password',create.password);
        for (let i=0;i<4;i++) excess.append('documents[]',new Blob([file.buffer]),file.name);
        assert.equal((await guest.post(link,{multipart:excess})).status(),400);
        assert.equal((await upload(create.password)).status(),200);
        assert.ok(!(await (await guest.get(link)).text()).includes('Estimate.pdf'));
        html = await (await admin.get(consolePath)).text();
        assert.ok(html.includes('Estimate.pdf'));
        const fileId = html.match(/name="file" value="([^"]+)"/)[1];
        const received = await action('download',{file:fileId});
        assert.deepEqual(await received.body(),file.buffer);
        assert.equal((await guest.post(endpoint,{form:{...create,box:id,op:'download',file:fileId}})).headers()['content-type']?.includes('octet-stream') || false,false);
        await action('close');
        assert.equal((await guest.get(link)).status(),404);
        await action('reopen',{hours:'24',cap:'2'});
        assert.equal((await guest.get(link)).status(),200);
        assert.deepEqual(await (await action('download',{file:fileId})).body(),file.buffer);
        const browser = await chromium.launch();
        try {
            const manager = await browser.newContext({storageState:await admin.storageState()});
            const page = await manager.newPage();
            await page.goto(base+consolePath);
            await page.locator('[data-fw-dialog="fw-edit-save"]').click();
            const dialog = page.locator('dialog[open]');
            assert.equal(await dialog.locator('[name=cap]').inputValue(),'50');
            assert.equal(await dialog.locator('[name=batch]').inputValue(),'3');
            assert.ok(await dialog.locator('[name=password]').isHidden());
            await dialog.locator('[name=protected]').check();
            assert.ok(await dialog.locator('[name=password]').isVisible());
            await dialog.locator('[data-fw-close]').click();
            await page.locator('[data-fw-dialog="files-'+id+'"]').click();
            assert.ok(await page.locator('dialog[open]').getByText('Estimate.pdf',{exact:false}).isVisible());
            await page.setViewportSize({width:375,height:720});
            await page.goto(link);
            const picker = page.locator('input[type=file]');
            assert.ok(await picker.isVisible());
            await picker.setInputFiles(file);
            await picker.setInputFiles({...file,name:'Archive.zip'});
            const selection = page.locator('.fw-selection');
            assert.equal(await selection.locator('li').count(),2);
            assert.ok(await selection.locator('img[src$="/zip.svg"]').isVisible());
            await selection.locator('button').last().click();
            assert.equal(await picker.evaluate(el=>el.files.length),1);
            assert.ok(await page.getByText('Your files. Your control.',{exact:true}).isVisible());
            assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth));
        } finally {
            await browser.close();
        }
        console.log('PASS Receive: private download, password, formats, quota, closure and reopening.');
    } finally {
        await admin.dispose();
        await guest.dispose();
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
