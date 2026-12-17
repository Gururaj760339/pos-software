const form = document.querySelector('[data-transfer-form]');

if (form) {
    const keyField = form.querySelector('[data-idempotency-key]');

    // Generated once when the form is first shown, not on every submit, so
    // a double-click or a retried network request resubmits the SAME key —
    // that is what lets the server treat it as a safe replay instead of a
    // second transfer (POS_DEVELOPMENT_PLAN.md §0.1, §6.3).
    if (keyField && !keyField.value) {
        keyField.value = crypto.randomUUID();
    }

    form.addEventListener('submit', () => {
        const submitButton = form.querySelector('[type="submit"]');

        if (submitButton) {
            submitButton.disabled = true;
        }
    });
}
