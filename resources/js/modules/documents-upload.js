// Documents step: fast uploads with a clear progress bar.
//  1. Photos of documents are resized in the browser (long side 2200 px, JPEG 85%): still sharp
//     enough to read, but a 6 MB phone photo becomes well under 1 MB.
//  2. Files go up three at a time, each in its own request, with one combined progress bar.
//  3. When everything is in, "Uploaded successfully" and on to the next step.
// Without JavaScript (or with nothing picked) the form posts normally.

const MAX_SIDE = 2200;
const QUALITY = 0.85;
const COMPRESS_FROM = 600 * 1024; // smaller images are sent as they are
const PARALLEL = 3;

async function loadImage(file) {
    if ('createImageBitmap' in window) {
        try { return await createImageBitmap(file, { imageOrientation: 'from-image' }); } catch { /* fall back */ }
    }
    return new Promise((resolve, reject) => {
        const img = new Image();
        img.onload = () => resolve(img);
        img.onerror = reject;
        img.src = URL.createObjectURL(file);
    });
}

export async function compressImage(file) {
    if (!/^image\/(jpeg|png)$/.test(file.type) || file.size < COMPRESS_FROM) return file;
    try {
        const img = await loadImage(file);
        const w = img.width || img.naturalWidth;
        const h = img.height || img.naturalHeight;
        const scale = Math.min(1, MAX_SIDE / Math.max(w, h));
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(w * scale);
        canvas.height = Math.round(h * scale);
        const ctx = canvas.getContext('2d');
        ctx.fillStyle = '#fff'; // PNG transparency → white, like paper
        ctx.fillRect(0, 0, canvas.width, canvas.height);
        ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        const blob = await new Promise((r) => canvas.toBlob(r, 'image/jpeg', QUALITY));
        if (!blob || blob.size >= file.size) return file;
        return new File([blob], file.name.replace(/\.(png|jpe?g)$/i, '') + '.jpg', { type: 'image/jpeg', lastModified: file.lastModified });
    } catch {
        return file; // the server still checks the size
    }
}

function sendOne(form, field, file, onProgress) {
    return new Promise((resolve) => {
        const data = new FormData();
        data.append('_token', form.querySelector('input[name="_token"]').value);
        data.append(field, file, file.name);
        const xhr = new XMLHttpRequest();
        xhr.open('POST', form.action);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
        xhr.upload.onprogress = (e) => { if (e.lengthComputable) onProgress(e.loaded); };
        xhr.onload = () => {
            let body = {};
            try { body = JSON.parse(xhr.responseText); } catch { /* HTML error page */ }
            if (xhr.status >= 200 && xhr.status < 300) {
                onProgress(file.size);
                resolve({ ok: true, body });
                return;
            }
            const first = body.errors ? Object.values(body.errors)[0]?.[0] : null;
            resolve({ ok: false, error: first || (xhr.status === 413 ? 'This file is too large for the server.' : xhr.status === 419 ? 'Your session expired. Please refresh the page and try again.' : 'The upload failed. Please check your connection and try again.') });
        };
        xhr.onerror = () => resolve({ ok: false, error: 'The upload failed. Please check your connection and try again.' });
        xhr.send(data);
    });
}

document.querySelectorAll('form[data-upload-form]').forEach((form) => {
    const panel = form.querySelector('[data-upload-progress]');
    const bar = panel?.querySelector('.progress-bar');
    const label = panel?.querySelector('[data-upload-label]');
    const percent = panel?.querySelector('[data-upload-percent]');
    const problems = form.querySelector('[data-upload-errors]');
    const button = form.querySelector('[data-upload-button]');
    let busy = false;

    const show = (text, pct) => {
        if (!panel) return;
        panel.hidden = false;
        if (label) label.textContent = text;
        if (pct !== undefined) {
            if (bar) { bar.style.width = `${pct}%`; bar.parentElement.setAttribute('aria-valuenow', pct); }
            if (percent) percent.textContent = `${pct}%`;
        }
    };

    form.addEventListener('submit', async (event) => {
        const jobs = [];
        form.querySelectorAll('input[type="file"]').forEach((input) => {
            Array.from(input.files).forEach((file) => jobs.push({ field: input.name, file, label: file.name }));
        });
        if (!jobs.length || !window.FormData || !window.XMLHttpRequest) return; // normal post (server explains what's missing)
        event.preventDefault();
        if (busy) return;
        busy = true;

        button.disabled = true;
        const original = button.innerHTML;
        button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Uploading…';
        form.querySelectorAll('input[type="file"]').forEach((i) => { i.disabled = true; });
        if (problems) { problems.hidden = true; problems.innerHTML = ''; }

        // 1. Shrink photos.
        show('Preparing your files…', 0);
        for (const job of jobs) job.file = await compressImage(job.file);

        // 2. Upload, a few at a time.
        const total = jobs.reduce((s, j) => s + j.file.size, 0) || 1;
        const loaded = new Array(jobs.length).fill(0);
        const tick = () => {
            const pct = Math.min(99, Math.round((loaded.reduce((a, b) => a + b, 0) / total) * 100));
            show('Uploading documents, please wait…', pct);
            if (percent) percent.textContent = `${pct}% · ${jobs.filter((j) => j.done).length} of ${jobs.length}`;
        };
        tick();
        let next = 0;
        let redirect = null;
        const failed = [];
        const worker = async () => {
            while (next < jobs.length) {
                const i = next++;
                const job = jobs[i];
                const res = await sendOne(form, job.field, job.file, (bytes) => { loaded[i] = bytes; tick(); });
                job.done = true;
                if (res.ok) redirect = res.body.redirect || redirect;
                else failed.push(`${job.label}: ${res.error}`);
                tick();
            }
        };
        await Promise.all(Array.from({ length: Math.min(PARALLEL, jobs.length) }, worker));

        // 3. Done.
        if (!failed.length) {
            show('Uploaded successfully ✓', 100);
            panel?.classList.add('is-done');
            setTimeout(() => window.location.assign(redirect || window.location.href), 700);
            return;
        }

        const okCount = jobs.length - failed.length;
        show(okCount ? `${okCount} of ${jobs.length} files uploaded.` : 'Nothing was uploaded.', Math.round((okCount / jobs.length) * 100));
        if (problems) {
            problems.hidden = false;
            problems.innerHTML = '<strong>These files need attention:</strong><ul class="mb-2"></ul>';
            const ul = problems.querySelector('ul');
            failed.forEach((msg) => { const li = document.createElement('li'); li.textContent = msg; ul.append(li); });
            const again = document.createElement('a');
            again.href = window.location.href.split('#')[0];
            again.className = 'btn btn-sm btn-paper';
            again.textContent = okCount ? 'Show my uploaded files' : 'Try again';
            problems.append(again);
            problems.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        button.innerHTML = original;
        busy = false;
    });
});
