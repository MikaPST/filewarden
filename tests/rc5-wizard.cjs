const assert = require('node:assert/strict');
const {chromium} = require('playwright');
(async () => {
    assert.equal(process.env.FILEWARDEN_TESTING, '1');
    const base=process.env.FILEWARDEN_URL;
    assert.equal(new URL(base).hostname,'127.0.0.1');
    const browser=await chromium.launch();
    try {
        const page=await browser.newPage({reducedMotion:process.env.FW_TEST_MOTION || 'no-preference'});
        const ready=require('./native-admin-ready.cjs')(page,base);
        const relaunch=async()=>{
            await page.waitForURL(/filewarden-settings/);
            await ready();
            const link=page.getByRole('link',{name:'Relancer l’assistant de configuration'});
            assert.ok(await link.evaluate(el=>el.classList.contains('fw-button-accent')));
            assert.equal(await link.locator('.fw-icon-rotate-ccw').count(),1);
            await link.click();
        };
        const errors=[];
        page.on('pageerror',err=>{
            // Chromium can abort its native cross-document transition during rapid navigation.
            // Report the browser event separately; any script error still fails the test.
            if(!err.stack && err.name==='InvalidStateError' && err.message==='Transition was aborted because of invalid state. Page already revealed'){
                console.info('Chromium cancelled a native page transition.');
            } else errors.push(err.name+': '+err.message+' '+String(err.stack));
        });
        await page.request.get(base+'/wp-login.php');
        await page.request.post(base+'/wp-login.php',{maxRedirects:0,form:{log:'fwadmin',pwd:'disposable-test-password',testcookie:'1'}});
        await page.goto(base+'/wp-admin/index.php');
        assert.equal(new URL(page.url()).pathname,'/wp-admin/index.php');
        assert.equal(await page.locator('#filewarden-setup-invitation').count(),0);
        await page.goto(base+'/wp-admin/plugins.php');
        await page.getByRole('button',{name:'Configurer FileWarden',exact:true}).click();
        await page.waitForURL(/page=filewarden-setup/);
        const cfg = await page.evaluate(() => window.fwSetup);
        const draft = (data, nonce = cfg.nonce) => page.request.post(base+'/wp-admin/admin-ajax.php', {
            form:{action:'filewarden_setup',nonce,op:'draft',data:JSON.stringify(data)}
        });
        assert.equal((await draft(cfg.initial, 'invalid')).status(), 403);
        for (const invalid of [[],{...cfg.initial,mode:'false'},{...cfg.initial,step:-1},
            {...cfg.initial,rights:{administrator:['unknown']}},{...cfg.initial,guard:{enabled:true,limit:[]}},
            {...cfg.initial,path:'a'.repeat(4097)},{...cfg.initial,extra:'a'.repeat(262145)}]) {
            assert.equal((await draft(invalid)).status(), 400);
        }
        const accepted = await draft({...cfg.initial, extra:'removed',verified:true,clearConfirmed:true,finalConfirmed:true});
        assert.equal(accepted.status(),200);
        assert.equal((await accepted.json()).success,true);
        await page.reload();
        const resumed = await page.evaluate(() => window.fwSetup.draft);
        assert.equal(resumed.step,0);
        for (const key of ['extra','verified','clearConfirmed','finalConfirmed']) assert.ok(!Object.hasOwn(resumed,key));
        console.log('PASS draft nonce, JSON size, field schema and discarded authorizations.');
        page.on('response',async r=>{if(r.status()>=400&&r.url().includes('admin-ajax'))console.error('AJAX',r.status(),await r.text());});
        const act = async key => {
            await page.locator('[data-act="'+key+'"]').click({timeout:10000});
            if (key==='pause' || key==='exit') return;
            await page.waitForFunction(action => {
                return !document.querySelector('#fwsetup')?.hasAttribute('aria-busy')
                    || (action==='next' && document.querySelector('dialog[open] [value=yes]'));
            },key);
        };
        await page.waitForSelector('#fwsetup');
        assert.equal(await page.locator('[data-act=next]').isEnabled(),false);
        assert.equal(await page.locator('[data-act=server]').isEnabled(),false);
        assert.ok(await page.locator('.brand img').evaluate(img=>img.complete && img.naturalWidth>0));
        const badgeColors = selector => page.locator(selector).evaluate(el => {
            const style = getComputedStyle(el);
            return [style.backgroundColor, style.color];
        });
        const selected = ['rgb(28, 41, 66)', 'rgb(255, 255, 255)'];
        const unselected = ['rgb(233, 239, 244)', 'rgb(59, 85, 109)'];
        await page.setViewportSize({width:1920,height:1000});
        const wizard = page.locator('#fwsetup');
        assert.equal(Math.round((await wizard.boundingBox()).width),1280);
        assert.equal(Math.round((await page.locator('aside', {has:page.locator('nav ol')}).boundingBox()).width),272);
        assert.equal(Math.round((await page.locator('[data-act=auto] .setup-icon').boundingBox()).width),60);
        assert.equal(await wizard.locator('nav li small').count(),8);
        const mode = page.locator('[data-act=auto]');
        assert.equal(await mode.locator('strong').innerText(),'FileWarden WordPress');
        assert.match(await mode.locator('small').innerText(),/autonome/);
        assert.deepEqual(await badgeColors('[data-act=auto] .pill'),unselected);
        await act('auto');
        assert.deepEqual(await badgeColors('[data-act=auto] .pill'),selected);
        await act('next');
        assert.deepEqual(await badgeColors('[data-act=managed] .pill'),selected);
        assert.equal(await wizard.locator('nav li.completed').count(),1);
        await act('custom');
        assert.deepEqual(await badgeColors('[data-act=managed] .pill'),unselected);
        await act('browse');
        for (const width of [390,1280]) {
            await page.setViewportSize({width,height:800});
            assert.ok(await page.locator('dialog').evaluate(el=>el.scrollWidth<=el.clientWidth+1));
            if(width===390) assert.ok((await page.locator('[data-act=choose]').boundingBox()).height>=44);
            else assert.equal(await page.locator('dialog').evaluate(el=>getComputedStyle(el).width),'468px');
            assert.equal(await page.locator('.crumbs [aria-current=location]').innerText(),'Mon hébergement');
            assert.ok(await page.locator('.folder-entry .setup-icon').count());
        }
        await act('newfolder');
        await page.locator('[data-key=foldername]').fill('PrivateStore');
        await act('mkdir'); await page.getByText('PrivateStore',{exact:true}).first().waitFor();
        await page.locator('dialog').getByRole('button',{name:'Mon hébergement'}).click();
        await page.waitForFunction(()=>!document.querySelector('#fwsetup').hasAttribute('aria-busy'));
        await act('newfolder');await page.locator('[data-key=foldername]').fill('PrivateStore');
        await act('mkdir');await page.waitForFunction(()=>document.querySelector('dialog [role=alert]')?.textContent.includes('Le dossier existe déjà'));
        await page.locator('.folders').getByRole('button',{name:'PrivateStore'}).click();
        await page.waitForFunction(()=>!document.querySelector('#fwsetup').hasAttribute('aria-busy'));
        await act('choose'); await act('pause');
        await relaunch();
        await page.getByLabel('Chemin du dossier').waitFor();
        assert.match(await page.getByLabel('Chemin du dossier').inputValue(),/PrivateStore$/);
        await act('verify');
        const pathField = page.getByLabel('Chemin du dossier');
        const originalPath = await pathField.inputValue();
        const pathStatus = page.locator('[data-path-status]');
        assert.match(await pathStatus.innerText(), /Dossier vérifié/);
        await pathField.fill(originalPath.replace(/PrivateStore$/, 'public'));
        assert.equal(await pathStatus.innerText(), '');
        await act('verify');
        assert.ok(await pathStatus.innerText());
        assert.equal(await page.locator('[data-act=next]').isEnabled(), false);
        await pathField.fill(originalPath);
        await act('verify'); await act('next');
        const publicationIcon = page.locator('.tile:has([data-key="use|publication"]) .setup-icon');
        assert.match(await publicationIcon.evaluate(el=>getComputedStyle(el).maskImage),/icons\/code\.svg/);
        await act('next'); await act('next');
        const formats=await page.locator('#fwsetup main .note').innerText();
        for(const extension of ['PDF','DOCX','CSV','ODP','ZIP'])assert.ok(formats.includes(extension));
        await act('next');
        const guard = page.locator('[data-key=guard]');
        const initial = await guard.isChecked();
        await guard.click();
        assert.deepEqual(await badgeColors('.recommended'),initial ? unselected : selected);
        await guard.click();
        assert.deepEqual(await badgeColors('.recommended'),initial ? selected : unselected);
        await act('next');
        assert.deepEqual(await wizard.locator('.channel h3').allTextContents(),['Notifications par e-mail','WebhookFacultatif']);
        const webhook = page.locator('[data-key=webhook]');
        const mail = page.locator('[data-key=email]');
        await mail.check();
        await webhook.uncheck();
        assert.ok(await page.locator('[data-key=url]').isDisabled());
        await webhook.check();
        const hookEvent = page.locator('[data-key^="webhook|"]').first();
        const mailEvent = page.locator('[data-key^="email|"]').first();
        const before = await mailEvent.isChecked();
        await hookEvent.click();
        assert.equal(await mailEvent.isChecked(),before);
        await webhook.uncheck();
        await act('next');
        await page.getByRole('heading',{name:'Vérifier la configuration'}).waitFor();
        assert.equal(await wizard.locator('.review > .setup-icon').count(),7);
        assert.match(await wizard.locator('.review:has([data-act=edit2]) > .setup-icon').evaluate(el=>getComputedStyle(el).maskImage),/layout-grid\.svg/);
        assert.equal(await wizard.locator('.review .route').count(),2);
        assert.equal(await page.locator('.review small').first().innerText(),'FileWarden WordPress');
        await act('next'); await page.getByRole('heading',{name:'Configuration appliquée'}).waitFor({timeout:10000});
        assert.equal(await wizard.locator('nav .completed').count(),8);
        assert.equal((await wizard.locator('.success-mark').boundingBox()).width,100);
        assert.equal(await wizard.locator('.success-mark').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(59, 85, 109)');
        await act('exit');await relaunch();
        await act('auto');await act('next');await page.getByText('Options avancées',{exact:true}).click();
        const checkConfirmation = async () => {
            const modal = page.locator('dialog[open]');
            const close = modal.getByRole('button',{name:'Fermer',exact:true});
            assert.equal(await modal.locator('.fw-modal-close').count(),1);
            assert.equal(await close.evaluate(el=>getComputedStyle(el).backgroundColor),'rgba(0, 0, 0, 0)');
            const rect = await close.boundingBox(), title = await modal.locator('h2').boundingBox();
            assert.ok(rect.x >= title.x+title.width-1);
            assert.ok(Math.abs(rect.y+rect.height/2-title.y-title.height/2)<2);
            assert.equal(await modal.locator('[value=yes]').evaluate(el=>getComputedStyle(el).backgroundColor),'rgb(180, 35, 24)');
            return close;
        };
        await page.locator('[data-key=clear]').click();
        await (await checkConfirmation()).click();
        await page.waitForFunction(()=>document.querySelector('[data-key=clear]')?.checked===false);
        await page.getByText('Options avancées',{exact:true}).click();
        await page.locator('[data-key=clear]').click();await page.getByRole('button',{name:'Confirmer le stockage en clair'}).click();
        await act('verify');
        for(let i=0;i<8 && !(await page.locator('.review').count());i++) await act('next');
        await page.getByRole('heading',{name:'Vérifier la configuration'}).waitFor();
        await page.setViewportSize({width:390,height:820});
        await act('next');
        await (await checkConfirmation()).click();
        await wizard.getByRole('heading',{name:'Vérifier la configuration'}).waitFor();
        await act('next');
        await page.keyboard.press('Escape');
        await wizard.getByRole('heading',{name:'Vérifier la configuration'}).waitFor();
        await act('next');await page.getByRole('button',{name:'Confirmer et appliquer'}).click();
        await page.getByRole('heading',{name:'Configuration appliquée'}).waitFor();
        await act('exit');await page.getByText(/Stockage en clair activé pour les nouveaux fichiers/).waitFor();
        assert.deepEqual(errors,[]);
        console.log('PASS first install, directory creation, draft, permissions and events, encrypted default, relaunch and double confirmation.');
    } finally {await browser.close();}
})().catch(err=>{console.error(err);process.exitCode=1;});
