/** Real resource requests, isolated WordPress pages, fresh browser cache per scenario. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');
const baseURL = process.env.FILEWARDEN_URL;
const baseline = process.argv[2] === 'before';
assert.equal(process.env.FILEWARDEN_TESTING, '1');
assert.equal(new URL(baseURL).hostname, '127.0.0.1');
const ids = JSON.parse(fs.readFileSync(process.env.FILEWARDEN_FIXTURES, 'utf8'));
const endpoint = '/wp-admin/admin-post.php';
const doc = kind => endpoint+'?action=filewarden_content&document='+ids[kind];
const prefix = '/wp-content/plugins/filewarden/assets/';
const stats = {};
const names = url => new URL(url).pathname.slice(prefix.length);
const errors = [];

(async () => {
    const browser = await chromium.launch();
    try {
        const admin = await browser.newContext({baseURL});
        await admin.request.get('/wp-login.php');
        await admin.request.post('/wp-login.php',{form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'},maxRedirects:0});
        const created = new Set();
        async function create(channel, form) {
            const url = '/wp-admin/admin.php?page=filewarden-'+channel;
            const action = 'filewarden_'+channel+'_manage';
            const html = await (await admin.request.get(url)).text();
            const nonce = html.slice(html.indexOf('value="'+action+'"')).match(/name="_wpnonce" value="([^"]+)"/);
            assert.ok(nonce);
            const fields = channel==='send' ? {share:'',limit:'5'} : {box:'',op:'save',cap:'5',batch:'3'};
            const response = await admin.request.post(endpoint,{form:{action,title:'Asset test '+created.size,
                hours:'24',_wpnonce:nonce[1],...fields,...form},maxRedirects:0});
            assert.ok([302,303].includes(response.status()),'Creation '+channel+' HTTP '+response.status());
            const list = await (await admin.request.get(url)).text();
            const link = [...list.matchAll(/value="([^"]*action=filewarden_(?:send|receive)(?:&amp;|&#038;)[^"]+)"/g)]
                .map(m => m[1].replace(/&amp;|&#038;/g,'&')).find(x=>!created.has(x));
            assert.ok(link && new URL(link).origin === baseURL);
            created.add(link);
            return link;
        }
        const text = await create('send',{kind:'text',text:'FileWarden Demo'});
        const file = await create('send',{kind:'file',document:ids.pdf});
        const gated = await create('send',{kind:'text',protect:'1',password:'Example-only-2026',text:'Protected'});
        const receive = await create('receive',{});
        const invalid = new URL(receive);
        invalid.searchParams.set('k','0'.repeat(64));
        console.log('PASS real links created on loopback');
        const visit = async (label, url, expected, check, status=200) => {
            const context = await browser.newContext({baseURL, permissions:['clipboard-read','clipboard-write']});
            const page = await context.newPage();
            const cdp = await context.newCDPSession(page);
            await cdp.send('Network.enable');
            await cdp.send('Network.setCacheDisabled',{cacheDisabled:true});
            const assets=[], responses=[];
            page.on('pageerror',e=>errors.push(e.name+' on '+label));
            page.on('response', r=>{
                const path = new URL(r.url()).pathname;
                if (r.request().resourceType()==='document') responses.push(r);
                if (!['stylesheet','script'].includes(r.request().resourceType())) return;
                if (!path.startsWith(prefix)) { errors.push('Unrelated script/style on '+label); return; }
                if (names(r.url()).startsWith('pdfjs/')) return;
                if (!baseline && !new URL(r.url()).searchParams.get('ver')) errors.push('Unversioned '+path);
                // A form submission can replace the document before CDP can read its prior response body.
                const size = Number(r.headers()['content-length']);
                if (r.status()!==200 || !Number.isSafeInteger(size) || size<=0 || r.headers()['content-encoding']) {
                    errors.push('Expected an uncompressed resource with a known size on '+label);
                }
                assets.push({name:names(r.url()),bytes:size});
            });
            await page.addInitScript(()=>{
                window.policyFailures=[];
                document.addEventListener('securitypolicyviolation',e=>window.policyFailures.push(e.violatedDirective));
            });
            console.log('Opening '+label);
            await page.goto(url,{waitUntil:'domcontentloaded'});
            await check(page);
            await page.waitForLoadState('load');
            const final = responses.at(-1);
            assert.equal(final.status(),status,label);
            assert.match(final.headers()['cache-control'],/no-store/);
            const csp=final.headers()['content-security-policy'];
            assert.doesNotMatch(csp,/'unsafe-inline'/);
            const state = await page.evaluate(()=>({
                nonce:document.querySelector('style#fw-public-appearance')?.nonce,
                accent:getComputedStyle(document.body).getPropertyValue('--fw-public-accent').trim(),
                failures:window.policyFailures,
                type:document.querySelector('script[src*="viewer.mjs"]')?.type,
                scripts:[...document.scripts].map(s=>s.type==='module'||s.defer),
                preloads:document.querySelectorAll('link[rel=modulepreload]').length
            }));
            assert.ok(state.nonce && csp.includes("'nonce-"+state.nonce+"'"),label+' CSS nonce');
            assert.equal(state.accent,'#5fc2ba',label);
            assert.deepEqual(state.failures,[],label+' CSP');
            if (label==='pdf'||label==='image') assert.equal(state.type,'module');
            assert.equal(state.preloads,Number(label==='pdf'));
            const sorted=assets.map(a=>a.name).sort();
            if (!baseline) {
                assert.ok(state.scripts.every(Boolean));
                assert.deepEqual(sorted,expected.sort(),label);
            }
            stats[label]={requests:assets.length,bytes:assets.reduce((n,a)=>n+a.bytes,0),resources:sorted};
            console.log(label,stats[label].requests,stats[label].bytes,sorted.join(','));
            await context.close();
        };
        const css='publication.css';
        await visit('file',file,[css],page=>page.locator('.fw-shared-document').waitFor());
        await visit('protected',gated,[css,'recipient.js'],async page=>{
            await page.locator('.fw-pass-eye').click();
            assert.equal(await page.locator('#fw-recipient-pass').getAttribute('type'),'text');
        });
        await visit('receive',receive,[css,'receive.js'],async page=>{
            await page.locator('input[type=file]').setInputFiles({name:'demo.pdf',mimeType:'application/pdf',buffer:Buffer.from('%PDF-1.4\n%%EOF')});
            await page.locator('.fw-selection').getByText('demo.pdf',{exact:false}).first().waitFor();
        });
        await visit('invalid',invalid.href,[css],page=>page.locator('h1').waitFor(),404);
        await visit('text',text,[css,css,'send-text.js','send-text.js'],async page=>{
            await page.locator('#fw-copy-text').click();
            assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),'FileWarden Demo');
        });
        await visit('publication',endpoint+'?action=filewarden_folder&folder_id='+ids.folder,[css],p=>p.getByText('browser-guide.pdf',{exact:false}).first().waitFor());
        await visit('denied',endpoint+'?action=filewarden_folder&folder_id='+ids.private,[css],p=>p.locator('.fw-denied').waitFor(),404);
        for (const [label,kind] of [['pdf','pdf'],['image','png']]) {
            await visit(label,doc(kind),['viewer.css','viewer.mjs'],p=>p.locator(kind==='pdf' ? '#fw-status.fw-status-complete' : '#fw-image:not([hidden])').waitFor());
        }
        const site = await browser.newPage({baseURL});
        await site.goto('/');
        assert.equal(await site.locator('script[src*="/plugins/filewarden/"],link[rel=stylesheet][href*="/plugins/filewarden/"]').count(),0);
        await site.goto('/?page_id='+ids.page);
        await site.waitForFunction(()=>document.querySelectorAll('iframe.filewarden-publication-frame[data-fw-resize="1"]').length===2);
        assert.equal(await site.locator('script[src*="publication-frame.js"]').count(),1);
        const consolePage = await admin.newPage();
        await consolePage.goto('/wp-admin/admin.php?page=filewarden-send');
        const frames = await consolePage.locator('.fw-send-private-preview').evaluateAll(nodes=>nodes.map(el=>{
            const frame = new DOMParser().parseFromString(el.srcdoc,'text/html');
            return {css:frame.querySelectorAll('link[rel=stylesheet]').length,style:frame.querySelectorAll('#fw-public-appearance').length,js:frame.scripts.length};
        }));
        assert.ok(frames.length>=3);
        for(const f of frames) {
            assert.equal(f.css,1);
            assert.equal(f.style,1);
            if(!baseline) assert.equal(f.js,0);
        }
        assert.equal(await consolePage.locator('link[href*="publication.css"]').count(),0);
        assert.equal(await consolePage.locator('script[src*="/assets/send.js"]').count(),1);
        assert.deepEqual(errors,[]);
        fs.writeFileSync(process.env.FILEWARDEN_RESULTS,JSON.stringify(stats,null,2)+'\n');
        console.log('PASS public assets, isolated queues, CSP, previews, shortcode deduplication and clipboard');
    } finally { await browser.close(); }
})().catch(error=>{console.error(error.message.slice(0,420).replace(/([a-f0-9]{32,}|k=[^& ]+)/g,'[hidden]'));process.exitCode=1;});
