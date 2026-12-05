const assert = require('node:assert/strict');

module.exports = async function checkEditor(page, dialog) {
    await dialog.locator('.fw-editor-heading').waitFor();
    await page.evaluate(async () => {
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        await window.editorPageReady;
        await document.activeViewTransition?.finished;
    });
    const original = page.viewportSize();
    for (const width of [1440,390]) {
        await page.setViewportSize({width,height:800});
        const header = dialog.locator('.fw-editor-heading');
        const title = await header.locator('h2').boundingBox();
        const cross = await header.locator('[data-editor-close]').boundingBox();
        const bounds = await header.boundingBox();
        assert.ok(Math.abs(title.y+title.height/2-cross.y-cross.height/2)<=2,'Close aligned with title');
        assert.ok(cross.x>=title.x+title.width && Math.abs(bounds.x+bounds.width-cross.x-cross.width)<=2,'Close at right edge');
        assert.ok(cross.x+cross.width<=width,'Close within viewport');
        assert.equal(await dialog.locator('.fw-modal-close').count(),1);
    }
    await page.setViewportSize(original);
};
