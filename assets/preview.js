document.addEventListener('DOMContentLoaded', () => {
    if (typeof HTMLDialogElement === 'undefined') return;
    let active;

    document.addEventListener('click', event => {
        const link = event.target.closest('a[data-filewarden-preview]');
        if (!link || active || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        const url = new URL(link.href);
        if (url.origin !== location.origin || url.searchParams.get('action') !== 'filewarden_content') return;
        event.preventDefault();

        const dialog = document.createElement('dialog');
        dialog.className = 'filewarden-preview-dialog';
        dialog.setAttribute('aria-label', filewardenPreview.title);
        const close = document.createElement('button');
        close.type = 'button';
        close.className = 'fw-viewer-close';
        close.setAttribute('aria-label', filewardenPreview.close);
        if (event.pointerType) {
            // Moving focus into the iframe can show a focus ring even after a pointer click.
            const pointerEntry = 'fw-viewer-close-pointer-entry';
            const restoreRing = () => close.classList.remove(pointerEntry);
            close.classList.add(pointerEntry);
            close.addEventListener('keydown', restoreRing, { once: true });
            close.addEventListener('blur', () => {
                queueMicrotask(() => {
                    if (close.ownerDocument.activeElement !== close) restoreRing();
                });
            });
        }
        const mark = document.createElement('span');
        mark.setAttribute('aria-hidden', 'true');
        mark.textContent = '×';
        close.append(mark);
        const frame = document.createElement('iframe');
        frame.title = filewardenPreview.title;

        function dismiss() {
            if (active?.dialog !== dialog) return;
            active = null;
            dialog.close();
            dialog.remove();
            link.focus();
        }

        close.addEventListener('click', dismiss);
        dialog.addEventListener('close', dismiss);
        dialog.addEventListener('cancel', event => {
            event.preventDefault();
            dismiss();
        });
        frame.addEventListener('load', () => {
            if (active?.dialog !== dialog) return;
            const viewer = frame.contentDocument;
            // The same close control stays available if the viewer returns an error page.
            const header = viewer?.querySelector('#fw-viewer > header');
            if (!header) return;
            const restoreFocus = document.activeElement === close;
            header.classList.add('fw-modal-viewer-header');
            header.append(viewer.adoptNode(close));
            if (restoreFocus) close.focus();
        });

        active = { dialog, frame, dismiss };
        frame.src = url.href;
        dialog.append(close, frame);
        document.body.append(dialog);
        dialog.showModal();
        close.focus();
    });

    window.addEventListener('message', event => {
        if (active?.dialog.open && event.origin === location.origin && event.source === active.frame.contentWindow && event.data === 'filewarden:close-preview') {
            active.dismiss();
        }
    });
});
