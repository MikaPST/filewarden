/** Offline browser regression tests. An optional Git ref measures the previous implementation. */
const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readFileSync } = require('node:fs');
const { chromium, firefox } = require('playwright');

const ref = process.argv[2];
const source = path => ref
    ? execFileSync('git', ['show', ref + ':' + path], {encoding: 'utf8'})
    : readFileSync(path, 'utf8');

async function publication(page) {
    await page.setContent('<aside></aside><iframe class="filewarden-publication-frame" srcdoc="<main>Documents</main>"></iframe>');
    await page.evaluate(() => {
        const query = document.querySelectorAll.bind(document);
        window.fullScans = 0;
        document.querySelectorAll = selector => {
            if (selector === 'iframe.filewarden-publication-frame') window.fullScans++;
            return query(selector);
        };
    });
    await page.addScriptTag({content: source('assets/publication-frame.js')});
    const scans = await page.evaluate(async () => {
        const initial = window.fullScans;
        const unrelated = document.querySelector('aside');
        for (let i = 0; i < 100; i++) {
            const node = document.createElement('span');
            node.textContent = String(i);
            unrelated.replaceChildren(node);
            await new Promise(resolve => setTimeout(resolve, 0));
        }
        return window.fullScans - initial;
    });
    if (!ref) assert.equal(scans, 0);

    await page.evaluate(() => {
        const wrapper = document.createElement('section');
        const frame = document.createElement('iframe');
        frame.className = 'filewarden-publication-frame';
        frame.title = 'Late publication';
        frame.srcdoc = '<main>Late content</main>';
        wrapper.append(frame);
        document.body.append(wrapper);
    });
    const selector = 'iframe[title="Late publication"]';
    await page.waitForFunction(selector => Number(document.querySelector(selector)?.height) > 0, selector);
    const frame = page.locator(selector);
    const height = Number(await frame.getAttribute('height'));
    await page.frameLocator(selector).locator('main').evaluate(main => { main.style.minHeight = '350px'; });
    await page.waitForFunction(({selector, height}) => Number(document.querySelector(selector)?.height) > height, {selector, height});
    if (!ref) {
        await frame.evaluate(frame => {
            window.detached = frame.parentElement;
            window.detached.remove();
        });
        await page.waitForFunction(() => !window.detached.firstElementChild.dataset.fwResize);
        await page.evaluate(() => document.body.append(window.detached));
        await frame.and(page.locator('[data-fw-resize]')).waitFor({state:'attached'});
    }
    return scans;
}

async function picker(page) {
    await page.setContent(`
      <form class="fw-send-console"><section id="fw-send-create">
        <select name="kind"><option value="file">Library</option></select>
        <p><input name="personal_file" type="file"><span role="alert"></span></p>
        <p><textarea name="text"></textarea></p>
        <div class="fw-send-picker" data-root="Library" data-files="Files" data-folders="Folders"
             data-empty="No results" data-error="Operation unavailable" data-nonce="fixture">
          <input name="document" type="hidden"><strong data-picked></strong>
          <button type="button" data-choose>Choose</button>
          <div data-picker-panel hidden><input type="search"><div data-path></div><div data-results></div>
            <button type="button" data-more hidden>More</button>
            <button type="button" data-confirm-file disabled>Confirm</button>
          </div>
        </div>
      </section></form>`);
    await page.evaluate(() => {
        window.requests = [];
        window.replies = {};
        window.ajaxurl = '/fixture';
        window.fetch = (_url, { body, signal }) => new Promise((resolve, reject) => {
            const query = body.get('query');
            const cursor = body.get('cursor');
            const folder = body.get('folder');
            const entry = {query, cursor, folder, aborted: false};
            window.requests.push(entry);
            signal?.addEventListener('abort', () => {
                entry.aborted = true;
                reject(signal.reason);
            });
            const name = query ? query + '.pdf' : folder === '1' ? 'Budget <Q4> & FR.pdf' : null;
            const documents = name ? [{uuid: cursor === '42' ? 'doc-2' : 'doc-1', name: cursor === '42' ? 'Second.pdf' : name, path:'Demo', size:'1 KB'}] : [];
            const data = {folders: !query && folder === '0' ? [{id:1, name:'Demo'}] : [], documents, next: folder === '1' && cursor === '0' && !query ? 42 : 0};
            const reply = () => resolve({ok:query !== 'Denied', json:async () => ({success:true, data})});
            if (['Notes', 'Agenda'].includes(query)) window.replies[query] = reply;
            else reply();
        });
    });
    await page.addScriptTag({content: source('assets/send.js')});
    const choose = page.getByRole('button', {name:'Choose'});
    const search = page.locator('input[type=search]');
    const confirm = page.locator('[data-confirm-file]');
    await choose.click();
    await page.getByRole('button', {name:'Demo'}).click();
    await page.getByText('Budget <Q4> & FR.pdf', {exact:false}).waitFor();
    await page.getByRole('button', {name:'More'}).click();
    await page.getByText('Second.pdf', {exact:false}).waitFor();
    await page.locator('[data-path]').getByRole('button', {name:'Library'}).click();
    await page.locator('[data-path] [aria-current=location]').filter({hasText:'Library'}).waitFor();
    await search.fill('Notes');
    await page.waitForFunction(() => !!window.replies.Notes);
    await search.fill('Guide');
    await search.press('Enter');
    await page.getByText('Guide.pdf', {exact:false}).waitFor();
    await page.evaluate(() => window.replies.Notes());
    await page.waitForFunction(() => window.requests.filter(r => r.query === 'Guide').length === 1);
    assert.equal(await page.getByText('Notes.pdf', {exact:false}).count(), 0);
    await search.fill('Denied');
    await page.getByText('Operation unavailable').waitFor();
    assert.ok(await confirm.isDisabled());
    await search.fill('Agenda');
    await page.waitForFunction(() => !!window.replies.Agenda);
    await choose.click();
    assert.ok(await search.isHidden());
    await page.evaluate(() => window.replies.Agenda());
    await choose.click();
    await search.fill('Budget');
    await page.getByText('Budget.pdf', {exact:false}).click();
    await confirm.click();
    assert.equal(await page.locator('[name=document]').inputValue(), 'doc-1');
    assert.equal(await choose.evaluate(el => el === document.activeElement), true);
    const aborted = await page.evaluate(() => Object.keys(window.replies).map(query => window.requests.find(r => r.query === query).aborted));
    if (!ref) assert.deepEqual(aborted, [true, true]);
    return aborted.filter(Boolean).length;
}

(async () => {
    const engines = process.env.FILEWARDEN_JS_FIREFOX ? [chromium, firefox] : [chromium];
    for (const engine of engines) {
        const browser = await engine.launch();
        try {
            const first = await browser.newPage({offline:true});
            const second = await browser.newPage({offline:true});
            const errors = [];
            for (const page of [first, second]) {
                page.setDefaultTimeout(8000);
                page.on('pageerror', error => errors.push(error.message));
            }
            const scans = await publication(first);
            const aborted = await picker(second);
            assert.deepEqual(errors, []);
            console.log(`${engine.name()} ${browser.version()} | ${ref || 'candidate'} | document scans for 100 unrelated updates: ${scans} | obsolete reads aborted: ${aborted}/2`);
        } finally {
            await browser.close();
        }
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
