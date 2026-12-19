// Run on a disposable loopback installation, before and after replacing the plugin directory.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {request} = require('playwright');
const baseURL = process.env.FILEWARDEN_URL;
const state = process.env.FW_TEST_LINK_STATE;
const before = process.argv[2] === 'before';
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(baseURL).hostname, '127.0.0.1');
assert.ok(state.endsWith('links.json') && state.includes('.tools'));
const nonce = html => {
    const field = html.match(/name="_wpnonce" value="([^"]+)"/);
    assert.ok(field, 'Missing nonce');
    return field[1];
};
const literal = '  Été <em>texte</em> %20 & "test"  ';
(async () => {
    const admin = await request.newContext({baseURL});
    const guest = await request.newContext({baseURL});
    try {
        await admin.get('/wp-login.php');
        await admin.post('/wp-login.php',{form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'},maxRedirects:0});
        const setup = async () => {
            const response = await admin.get('/wp-admin/admin.php?page=filewarden-setup');
            assert.equal(response.status(),200);
            const match = (await response.text()).match(/window\.fwSetup=(\{[^\n]*\});/);
            assert.ok(match,'Missing setup state');
            return JSON.parse(match[1]);
        };
        const {initial, draft, nonce:setupNonce} = await setup();
        if (!before) {
            assert.equal(draft.step,1);
            assert.ok(draft.mode);
            assert.equal(draft.path,initial.path);
            assert.ok(!Object.hasOwn(draft,'verified'));
            assert.ok(!Object.hasOwn(draft,'clearConfirmed'));
        }
        const choices = {...initial,step:before ? 1 : 2,mode:true,verified:true,clearConfirmed:true};
        const saved = await admin.post('/wp-admin/admin-ajax.php',{form:{action:'filewarden_setup',
            nonce:setupNonce,op:'draft',data:JSON.stringify(choices)}});
        assert.equal(saved.status(),200);
        assert.equal((await saved.json()).success,true);
        assert.equal((await setup()).draft.step,choices.step);
        console.log('PASS admin setup draft '+process.argv[2]);
        const data = before ? {} : JSON.parse(fs.readFileSync(state,'utf8'));
        for (const kind of ['send','receive']) {
            const send = kind === 'send';
            const url = '/wp-admin/admin.php?page=filewarden-'+kind;
            const html = await (await admin.get(url)).text();
            const action = 'filewarden_'+kind+'_manage';
            const create = {action,title:'Example '+kind,hours:'24',_wpnonce:nonce(html.slice(html.indexOf('value="'+action+'"'))),
                ...(send ? {share:'',kind:'text',limit:'5',text:literal} : {box:'',op:'save',cap:'5',batch:'3'})};
            const post = form => admin.post('/wp-admin/admin-post.php',{form,maxRedirects:0});
            if (!before) {
                assert.equal((await post({...create,_wpnonce:'wrong'})).status(),403);
                if (send) assert.equal((await post({...create,text:'bad\u0001control'})).status(),400);
            }
            const result = await post(create);
            assert.ok([302,303].includes(result.status()), 'Creation '+kind+' HTTP '+result.status());
            const listing = await (await admin.get(url)).text();
            const links = [...listing.matchAll(/value="([^"]*action=filewarden_(?:send|receive)(?:&amp;|&#038;)[^"]+)"/g)]
                .map(m => m[1].replace(/&amp;|&#038;/g,'&'));
            const link = links.find(x=>x!==data[kind]);
            assert.ok(link && new URL(link).origin === baseURL, 'Missing local '+kind+' link');
            if (before) data[kind] = link;
            else assert.ok(links.includes(data[kind]), 'Existing link has changed');
            for (const target of new Set([link, data[kind]])) {
                const shown = await guest.get(target);
                assert.equal(shown.status(),200);
                const body = await shown.text();
                assert.ok(!body.includes('link_seed'));
                if (send) {
                    const open = await guest.post(target,{form:{_wpnonce:nonce(body)}});
                    assert.equal(open.status(),200);
                    assert.match(await open.text(), /&lt;em&gt;texte&lt;\/em&gt; %20 &amp;/);
                } else assert.match(body,/type="file"/);
                if (!before) {
                    const padded = new URL(target);
                    padded.searchParams.set('k', padded.searchParams.get('k')+' ');
                    assert.equal((await guest.get(padded.href)).status(),404);
                }
                const bad = new URL(target);
                bad.searchParams.set('k','0'.repeat(64));
                const denied = await guest.get(bad.href);
                assert.equal(denied.status(),404);
                assert.ok(!(await denied.text()).includes('Example '+kind));
            }
        }
        if (before) fs.writeFileSync(state,JSON.stringify(data),{flag:'wx',mode:0o600});
        console.log('PASS recipient HTTP '+process.argv[2]+', Send text and Receive, invalid key refusal');
    } finally { await admin.dispose(); await guest.dispose(); }
})().catch(error=>{console.error(error.message.slice(0,160).replace(/[0-9a-f]{32,}/g,'[hidden]'));process.exitCode=1;});
