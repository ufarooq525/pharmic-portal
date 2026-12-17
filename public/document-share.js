// Require a fresh gesture after fetching. Some browsers expire share activation during PDF generation.
document.addEventListener('click', async event => {
    const trigger = event.target.closest('[data-share-pdf]');
    if (!trigger) return;
    const dialog = document.createElement('dialog');
    dialog.style.cssText = 'max-width:min(390px,90vw);padding:24px;border:1px solid #aac7c1;border-radius:16px;color:#163b3d;background:white;font:16px/1.5 system-ui;margin:auto';
    dialog.innerHTML = '<strong>Share PDF via WhatsApp or email</strong><p role="status">Preparing your document…</p><div style="display:flex;gap:10px;flex-wrap:wrap"></div>';
    const message = dialog.querySelector('p');
    const actions = dialog.querySelector('div');
    const button = (text, fn) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.style.cssText = 'cursor:pointer;border:1px solid #89b8b2;border-radius:9px;background:#ebf8f6;padding:10px;color:#004d47';
        b.textContent = text;
        b.onclick = fn;
        actions.append(b);
    };
    button('Close', () => dialog.close());
    document.body.append(dialog);
    let fileUrl;
    const controller = new AbortController();
    dialog.onclose = () => {
        controller.abort();
        if (fileUrl) URL.revokeObjectURL(fileUrl);
        dialog.remove();
    };
    dialog.showModal();
    try {
        const res = await fetch(trigger.dataset.sharePdf, {signal: controller.signal, cache:'no-store', mode:'same-origin'});
        if (!res.ok || !res.headers.get('Content-Type')?.startsWith('application/pdf')) throw Error();
        const name = res.headers.get('Content-Disposition')?.match(/filename="?([\w.-]+\.pdf)/i)?.[1] || 'document.pdf';
        const file = new File([await res.blob()], name, {type:'application/pdf'});
        if (!dialog.open) return;
        const fallback = () => {
            actions.replaceChildren();
            message.textContent = 'Save ' + name + ', then open WhatsApp or email, choose the recipient and attach the saved PDF as a document.';
            fileUrl = URL.createObjectURL(file);
            button('Save PDF', () => {
                const a = document.createElement('a');
                a.href = fileUrl;
                a.download = name;
                a.click();
            });
            button('Open email', () => { location.href = 'mailto:?subject=' + encodeURIComponent(name); });
            button('Open WhatsApp', () => window.open('https://web.whatsapp.com/', '_blank', 'noopener,noreferrer'));
            button('Close', () => dialog.close());
        };
        if (!navigator.share || !navigator.canShare?.({files:[file]})) return fallback();
        message.textContent = 'Choose WhatsApp or email in the share menu, then check the recipient before sending ' + name + '.';
        button('Choose app', async () => {
            try {
                await navigator.share({files:[file]});
                dialog.close();
            } catch (err) {
                if (err.name !== 'AbortError') fallback();
            }
        });
    } catch {
        message.textContent = 'The PDF could not be prepared. Check your connection and sign-in, then retry.';
    }
});
