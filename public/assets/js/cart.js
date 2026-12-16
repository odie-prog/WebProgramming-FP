// Cart page: quantity change and Remove buttons
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const errorBox = document.getElementById('cart-error');

async function cartAction(data) {
    errorBox.classList.add('hidden');
    try {
        const response = await fetch('api/cart_action.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            body: JSON.stringify(data),
        });
        const result = await response.json();
        if (!result.ok) {
            throw new Error(result.error);
        }
        location.reload(); // show the new totals from the server
    } catch (error) {
        // textContent keeps the message as plain text (XSS safety)
        errorBox.textContent = error.message || 'Something went wrong. Please try again.';
        errorBox.classList.remove('hidden');
    }
}

document.querySelectorAll('.cart-row').forEach((row) => {
    const key = row.dataset.key;
    const qtyInput = row.querySelector('.cart-qty');

    qtyInput.addEventListener('change', () => {
        cartAction({ action: 'update', key: key, qty: qtyInput.value });
    });

    row.querySelector('.cart-remove').addEventListener('click', () => {
        cartAction({ action: 'remove', key: key });
    });
});
// Show the total in another currency, using live exchange rates
async function showConvertedTotal() {
    const box = document.getElementById('converted');
    if (!box) {
        return; // cart is empty
    }
    const response = await fetch('api/exchange_rates.php');
    const result = await response.json();
    if (!result.ok) {
        return; // no rates right now, so only Rupiah is shown
    }
    const select = document.getElementById('currency');
    const price = document.getElementById('converted-price');

    Object.keys(result.rates).forEach((code) => select.add(new Option(code, code)));

    const update = () => {
        const amount = Number(box.dataset.total) * result.rates[select.value];
        price.textContent = new Intl.NumberFormat('en', { style: 'currency', currency: select.value }).format(amount);
    };
    select.addEventListener('change', update);
    update();
    box.classList.remove('hidden');
}

showConvertedTotal().catch(() => {});