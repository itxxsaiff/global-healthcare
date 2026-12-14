// File inputs with limits: <input type="file" data-max-kb="5120" data-max-message="..." [multiple data-max-files="5"] [data-preview="#img"]>
// The server enforces the same limits; this saves people a slow failed upload and lets them fix a wrong pick.
//
// Multiple inputs: every file picked is listed under the input (thumbnail or PDF icon, name, size)
// with a × to take it out. Picking again ADDS to the list (ID front, then back), up to data-max-files.
// Image preview inputs (profile picture): the preview gets a × that clears the new pick, or removes
// the saved picture (data-remove-form) when nothing new is picked.

const canEditFiles = (() => {
    try { return typeof DataTransfer !== 'undefined' && !!new DataTransfer().items; } catch { return false; }
})();

const sizeLabel = (bytes) => (bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`);
const sameFile = (a, b) => a.name === b.name && a.size === b.size && a.lastModified === b.lastModified;

function showError(input, message) {
    const feedback = input.parentElement.querySelector('.js-file-error');
    input.classList.toggle('is-invalid', !!message);
    if (feedback) {
        feedback.textContent = message || '';
        feedback.classList.toggle('d-block', !!message);
    }
}

function setFiles(input, files) {
    const dt = new DataTransfer();
    files.forEach((f) => dt.items.add(f));
    input.files = dt.files;
}

// ── Several files (documents) ──────────────────────────────────────────
function multiPicker(input) {
    const maxBytes = parseInt(input.dataset.maxKb, 10) * 1024;
    const maxFiles = parseInt(input.dataset.maxFiles || '0', 10);
    // On the documents form, photos are shrunk before upload (documents-upload.js), so a big phone photo is fine.
    const shrinks = !!input.closest('[data-upload-form]');
    const limitFor = (f) => (shrinks && /^image\/(jpeg|png)$/.test(f.type) ? 25 * 1024 * 1024 : maxBytes);
    let kept = [];
    let urls = [];

    const list = document.createElement('ul');
    list.className = 'picked-files list-unstyled';
    list.setAttribute('aria-live', 'polite');
    const anchor = input.parentElement.querySelector('.js-file-error') || input;
    anchor.after(list);

    const render = () => {
        urls.forEach((u) => URL.revokeObjectURL(u));
        urls = [];
        list.innerHTML = '';
        kept.forEach((file, i) => {
            const li = document.createElement('li');
            const thumb = document.createElement('span');
            thumb.className = 'thumb';
            if (file.type.startsWith('image/')) {
                const img = document.createElement('img');
                const url = URL.createObjectURL(file);
                urls.push(url);
                img.src = url;
                img.alt = '';
                thumb.append(img);
            } else {
                thumb.innerHTML = '<i class="ri-file-pdf-2-line" aria-hidden="true"></i>';
            }
            const name = document.createElement('span');
            name.className = 'name';
            name.textContent = file.name;
            const size = document.createElement('small');
            size.textContent = sizeLabel(file.size);
            name.append(size);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'remove';
            remove.setAttribute('aria-label', `Remove ${file.name}`);
            remove.title = 'Remove';
            remove.innerHTML = '<i class="ri-close-line" aria-hidden="true"></i>';
            remove.addEventListener('click', () => {
                kept.splice(i, 1);
                setFiles(input, kept);
                showError(input, '');
                render();
            });
            li.append(thumb, name, remove);
            list.append(li);
        });
        if (kept.length) {
            const note = document.createElement('li');
            note.className = 'note';
            note.textContent = `${kept.length} file${kept.length === 1 ? '' : 's'} ready. Press Upload to save${maxFiles ? `, or add up to ${maxFiles - kept.length} more` : ''}.`;
            if (maxFiles && kept.length >= maxFiles) note.textContent = `${kept.length} files ready (the most you can add here). Press Upload to save.`;
            list.append(note);
        }
    };

    input.addEventListener('change', () => {
        const picked = Array.from(input.files);
        const tooBig = picked.filter((f) => f.size > limitFor(f));
        let next = kept.slice();
        picked.filter((f) => f.size <= limitFor(f)).forEach((f) => {
            if (!next.some((k) => sameFile(k, f))) next.push(f);
        });
        let dropped = 0;
        if (maxFiles > 0 && next.length > maxFiles) {
            dropped = next.length - maxFiles;
            next = next.slice(0, maxFiles);
        }

        kept = next;
        setFiles(input, kept);
        render();

        const messages = [];
        if (tooBig.length) messages.push(`${tooBig.map((f) => f.name).join(', ')}: ${input.dataset.maxMessage}`);
        if (dropped) messages.push(`You can add ${maxFiles} file${maxFiles === 1 ? '' : 's'} here, so ${dropped} ${dropped === 1 ? 'was' : 'were'} left out.`);
        showError(input, messages.join(' '));
    });
}

// ── Old browsers without DataTransfer: check only (all or nothing) ──────
function simpleCheck(input) {
    input.addEventListener('change', () => {
        const maxBytes = parseInt(input.dataset.maxKb, 10) * 1024;
        const maxFiles = parseInt(input.dataset.maxFiles || '0', 10);
        const tooBig = Array.from(input.files).some((f) => f.size > maxBytes);
        const tooMany = maxFiles > 0 && input.files.length > maxFiles;
        showError(input, tooBig ? input.dataset.maxMessage : tooMany ? `You can add ${maxFiles} more file${maxFiles === 1 ? '' : 's'} here. Please choose fewer.` : '');
        if (tooBig || tooMany) input.value = '';
    });
}

// ── One image with a preview (profile picture) ──────────────────────────
function imagePicker(input) {
    const preview = document.querySelector(input.dataset.preview);
    if (!preview) return;
    const box = preview.closest('[data-photo-preview]');
    const fallback = box?.querySelector('[data-photo-fallback]');
    const clear = box?.querySelector('[data-photo-clear]');
    const savedSrc = preview.getAttribute('src') || '';
    const maxBytes = parseInt(input.dataset.maxKb, 10) * 1024;
    let url = null;

    const show = (src) => {
        if (src) {
            preview.src = src;
            preview.hidden = false;
            if (fallback) fallback.hidden = true;
        } else {
            preview.removeAttribute('src');
            preview.hidden = true;
            if (fallback) fallback.hidden = false;
        }
        if (clear) {
            clear.hidden = !src;
            clear.title = input.files.length ? 'Clear this picture' : 'Remove picture';
            clear.setAttribute('aria-label', clear.title);
        }
    };

    input.addEventListener('change', () => {
        const file = input.files[0];
        if (url) URL.revokeObjectURL(url);
        url = null;
        if (file && file.size > maxBytes) {
            showError(input, input.dataset.maxMessage);
            input.value = '';
            show(savedSrc);
            return;
        }
        showError(input, '');
        if (file) url = URL.createObjectURL(file);
        show(url || savedSrc);
    });

    clear?.addEventListener('click', () => {
        if (input.files.length) {
            // Undo the new pick: back to the saved picture (or the initials).
            input.value = '';
            if (url) URL.revokeObjectURL(url);
            url = null;
            showError(input, '');
            show(savedSrc);
            return;
        }
        const form = input.dataset.removeForm && document.getElementById(input.dataset.removeForm);
        if (form && window.confirm('Remove your profile picture?')) form.submit();
    });

    show(savedSrc);
}

document.querySelectorAll('input[type="file"][data-max-kb]').forEach((input) => {
    if (input.dataset.preview) imagePicker(input);
    else if (input.multiple && canEditFiles) multiPicker(input);
    else simpleCheck(input);
});
