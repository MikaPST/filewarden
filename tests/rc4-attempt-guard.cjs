// Acceptance check with synthetic addresses and a disposable loopback WordPress only.
const assert = require('node:assert/strict');
const {chromium} = require('playwright');

(async () => {
    const base = process.env.FILEWARDEN_URL;
    assert.equal(process.env.FILEWARDEN_TESTING, '1');
    assert.equal(new URL(base).hostname, '127.0.0.1');
    const browser = await chromium.launch();
    const admin = await browser.newContext({baseURL:base});
    const visitor = await browser.newContext({baseURL:base});
    const page = await admin.newPage();
    const endpoint = '/wp-admin/admin-post.php';
    const settings = '/wp-admin/admin.php?page=filewarden-settings#fw-settings-storage';
    const resource = endpoint+'?action=filewarden_content';
    const testLink = endpoint+'?action=filewarden_receive&box=1ee99dc5-cf43-49a1-b735-8009ff729b1e&k=sample';
    let originalRule;
    async function configure(fields) {
        const nonce = await page.locator('#fw-attempt-rule [name=_wpnonce]').inputValue();
        const response = await admin.request.post(endpoint,{form:{action:'filewarden_attempt_settings',operation:'rule',_wpnonce:nonce,...fields}});
        assert.ok(response.ok());
        await page.goto(settings);
    }
    try {
        await admin.request.get('/wp-login.php');
        await admin.request.post('/wp-login.php',{form:{log:'fw_admin',pwd:'disposable-test-password',testcookie:'1'}});
        await page.goto(settings);
        await page.setViewportSize({width:1600,height:960});
        const positions=await page.locator('.fw-attempt-fields input').evaluateAll(items=>items.map(el=>el.getBoundingClientRect().y));
        assert.equal(positions.length,3);
        assert.ok(Math.max(...positions)-Math.min(...positions)<=1,'The three security inputs must align');
        const offsets=await page.locator('.fw-attempt-fields input').evaluateAll(items=>items.map(el=>el.getBoundingClientRect().x));
        assert.ok(offsets[1]-offsets[0] <= 180);
        assert.ok(Math.abs((offsets[2]-offsets[1])-(offsets[1]-offsets[0]))<=1);
        const separators = await page.locator('.fw-attempt-fields .fw-interval').evaluateAll(intervals =>
            intervals.map((interval, index) => {
                const style = getComputedStyle(interval, '::after');
                const end = interval.lastElementChild.getBoundingClientRect().right;
                const next = intervals[index + 1]?.firstElementChild.getBoundingClientRect().left;
                return { content: style.content, width: parseFloat(style.width), distance: next - end };
            }));
        for (const separator of separators.slice(0, 2)) {
            assert.equal(separator.content, '""');
            assert.ok(Math.abs(separator.width - separator.distance) <= 1, 'Separator must be centered after the input or its unit');
        }
        assert.equal(separators[2].content, 'none');
        await page.setViewportSize({width:390,height:844});
        const mobile = await page.locator('.fw-attempt-fields .fw-interval').evaluateAll(intervals =>
            intervals.map(interval => ({ top: interval.getBoundingClientRect().top, separator: getComputedStyle(interval, '::after').content })));
        assert.ok(mobile.every((item, index) => item.separator === 'none' && (index === 0 || item.top > mobile[index - 1].top)), 'Mobile fields must stack without separators');
        await page.setViewportSize({width:1600,height:960});
        async function gap(note, button) {
            const info = await page.locator(note).boundingBox();
            const action = await page.locator(button).boundingBox();
            return action.y - info.y - info.height;
        }
        const fileGap = await gap('.fw-size-notice','[name=save_storage]');
        const ruleGap = await gap('[data-attempt-summary]','button[form=fw-attempt-rule]');
        assert.ok(fileGap>0 && Math.abs(fileGap-ruleGap)<=1, 'Notice gaps: '+fileGap+' / '+ruleGap);
        const maxSize=page.locator('#fw-setting-upload_mb');
        await maxSize.fill('64');
        assert.equal(await page.locator('.fw-size-notice output').textContent(),'64');
        const field = name=>page.locator('[form=fw-attempt-rule][name='+name+']');
        originalRule = {limit:await field('limit').inputValue(),window:await field('window').inputValue(),duration:await field('duration').inputValue()};
        if (await field('enabled').isChecked()) originalRule.enabled='on';
        await configure({enabled:'on',limit:'2',window:'10',duration:'1'});
        const before = await visitor.request.get(resource);
        assert.notEqual(before.status(),429);
        const first = await visitor.request.get(testLink);
        assert.notEqual(first.status(),429);
        const second = await visitor.request.get(endpoint+'?action=filewarden_send&s=1ee99dc5-cf43-49a1-b735-8009ff729b1e&k=sample');
        assert.equal(second.status(),429);
        const suspended = await second.text();
        assert.match(suspended, /fw-mark-send/);
        assert.match(suspended, /\/assets\/recipient\.js\?ver=/);
        assert.doesNotMatch(suspended, /\/assets\/(?:send(?:-text)?|receive)\.js/);
        assert.ok(Number(second.headers()['retry-after'])>0);
        const blocked = await visitor.request.get(resource);
        assert.equal(blocked.status(),429);
        assert.ok(Number(blocked.headers()['retry-after'])<=Number(second.headers()['retry-after']));
        assert.match(blocked.headers()['cache-control'],/no-store/);
        assert.match(await blocked.text(),/Access temporarily suspended|Accès temporairement suspendu/);
        const rest = await visitor.request.get('/?rest_route=/filewarden/v1/documents');
        assert.equal(rest.status(),429);
        const denied = await visitor.request.post(endpoint,{form:{action:'filewarden_attempt_settings',operation:'release'}});
        assert.ok(denied.status()>=400);
        const member = await browser.newContext({baseURL:base});
        try {
            await member.request.get('/wp-login.php');
            await member.request.post('/wp-login.php',{form:{log:'rc3_portal_member',pwd:'disposable-rc3-local',testcookie:'1'}});
            const forbidden = await member.request.post(endpoint,{form:{action:'filewarden_attempt_settings',operation:'rule',limit:'5',window:'10',duration:'15'}});
            assert.equal(forbidden.status(),403);
        } finally {await member.close();}
        await page.reload();
        const release = page.locator('button[form=fw-attempt-release]').first();
        assert.ok(await release.isVisible());
        await Promise.all([page.waitForNavigation(),release.click()]);
        assert.notEqual((await visitor.request.get(resource)).status(),429);
        await visitor.request.get(testLink);
        const again = await visitor.request.get(testLink);
        assert.equal(again.status(),429);
        // Wait for the real one-minute deadline, independent of WP-Cron.
        await new Promise(resolve=>setTimeout(resolve,(Number(again.headers()['retry-after'])+1)*1000));
        assert.notEqual((await visitor.request.get(resource)).status(),429);
        console.log('PASS threshold, scoped 429 and cooldown, REST, admin-only release, real automatic expiry.');
    } finally {
        try { if (originalRule) await configure(originalRule); } finally { await browser.close(); }
    }
})().catch(error=>{console.error(error);process.exitCode=1;});
