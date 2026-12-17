document.querySelectorAll('[data-image-preview]').forEach((input) => {
    const preview = input.parentElement.querySelector('[data-image-preview-target]');

    if (! preview) {
        return;
    }

    input.addEventListener('change', () => {
        const file = input.files && input.files[0];

        if (! file) {
            preview.style.display = 'none';
            preview.src = '';
            return;
        }

        const reader = new FileReader();
        reader.onload = () => {
            preview.src = reader.result;
            preview.style.display = 'block';
        };
        reader.readAsDataURL(file);
    });
});
