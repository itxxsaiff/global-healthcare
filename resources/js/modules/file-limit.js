// Front-end half of the upload limits: <input type="file" data-max-kb="5120" data-max-message="...">
// The server enforces the same limits; this just saves people a slow failed upload.
document.querySelectorAll('input[type="file"][data-max-kb]').forEach((input) => {
    input.addEventListener('change', () => {
        const maxBytes = parseInt(input.dataset.maxKb, 10) * 1024;
        const feedback = input.parentElement.querySelector('.js-file-error');
        const tooBig = Array.from(input.files).some((f) => f.size > maxBytes);
        const maxFiles = parseInt(input.dataset.maxFiles || '0', 10);
        const tooMany = maxFiles > 0 && input.files.length > maxFiles;
        const problem = tooBig || tooMany;

        input.classList.toggle('is-invalid', problem);
        if (feedback) {
            feedback.textContent = tooBig
                ? input.dataset.maxMessage
                : tooMany ? `You can add ${maxFiles} more file${maxFiles === 1 ? '' : 's'} here. Please choose fewer.` : '';
            feedback.classList.toggle('d-block', problem);
        }
        if (problem) input.value = '';

        // Live preview for image inputs.
        const preview = input.dataset.preview && document.querySelector(input.dataset.preview);
        if (preview && !problem && input.files[0]) {
            preview.src = URL.createObjectURL(input.files[0]);
            preview.closest('[hidden]')?.removeAttribute('hidden');
        }
    });
});
