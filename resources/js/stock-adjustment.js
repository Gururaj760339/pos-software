// Live "before → after" preview, for display only: the server recomputes
// everything under a row lock, and the saved before/after values come from
// the stock_movements row it writes (POS_DEVELOPMENT_PLAN.md §2.7, §6.0).
// Quantities are handled as integer thousandths (BigInt) so the preview
// never shows binary floating-point noise such as 0.30000000000000004.

const form = document.querySelector('[data-adjustment-form]');

const STOCK_PATTERN = /^-?\d+(\.\d{1,3})?$/;
const QUANTITY_PATTERN = /^\d{1,9}(\.\d{1,3})?$/;

function toThousandths(value) {
    const negative = value.startsWith('-');
    const [whole, fraction = ''] = (negative ? value.slice(1) : value).split('.');
    const magnitude = BigInt(whole) * 1000n + BigInt(fraction.padEnd(3, '0'));

    return negative ? -magnitude : magnitude;
}

function formatThousandths(value) {
    const negative = value < 0n;
    const magnitude = negative ? -value : value;
    const whole = magnitude / 1000n;
    const fraction = (magnitude % 1000n).toString().padStart(3, '0');

    return `${negative ? '-' : ''}${whole}.${fraction}`;
}

if (form) {
    const productField = form.querySelector('[data-adjustment-product]');
    const typeField = form.querySelector('[data-adjustment-type]');
    const quantityField = form.querySelector('[data-adjustment-quantity]');
    const preview = form.querySelector('[data-adjustment-preview]');

    const render = () => {
        const option = productField.selectedOptions[0];
        const currentStock = option ? option.dataset.currentStock : undefined;
        const quantity = quantityField.value.trim();

        if (!currentStock || !STOCK_PATTERN.test(currentStock)) {
            preview.textContent = '';
            return;
        }

        const unit = option.dataset.unit || '';
        const before = toThousandths(currentStock);

        if (!QUANTITY_PATTERN.test(quantity) || toThousandths(quantity) === 0n) {
            preview.textContent = `Current stock: ${formatThousandths(before)} ${unit}`;
            return;
        }

        const change = toThousandths(quantity);
        const after = typeField.value === 'decrease' ? before - change : before + change;
        const warning = after < 0n ? ' — this would take stock below zero.' : '';

        preview.textContent = `Preview: ${formatThousandths(before)} → ${formatThousandths(after)} ${unit}${warning}`;
    };

    [productField, typeField, quantityField].forEach((field) => {
        field.addEventListener('input', render);
        field.addEventListener('change', render);
    });

    form.addEventListener('submit', () => {
        const submitButton = form.querySelector('[type="submit"]');

        if (submitButton) {
            submitButton.disabled = true;
        }
    });

    render();
}
