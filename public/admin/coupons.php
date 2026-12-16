<?php
declare(strict_types=1);

require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/pricing.php';
require_once __DIR__ . '/../../src/ui.php';

send_security_headers();
$admin = require_admin(false, '../login.php');
$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title>Discount Coupons - Admin</title>
    <?php render_theme_head('../'); ?>
</head>
<body class="bg-cream text-espresso min-h-screen">
<main class="max-w-7xl mx-auto px-6 py-10">
    <div class="flex flex-wrap items-center justify-between gap-4 mb-7 bg-espresso text-cream px-6 py-4 rounded-2xl border-2 border-gold shadow-sm">
        <div class="flex flex-wrap items-center gap-6 text-base font-medium">
            <a href="index.php" class="text-cream/90 hover:text-gold transition">Orders</a>
            <a href="product.php" class="text-cream/90 hover:text-gold transition">Products</a>
            <a href="coupons.php" class="font-bold underline decoration-gold decoration-2 underline-offset-4">Coupons</a>
            <a href="../index.php" class="text-cream/90 hover:text-gold transition">View store</a>
        </div>
        <div class="flex items-center gap-4">
            <span class="text-sm text-cream/80"><?= e($admin['name']) ?></span>
            <form method="POST" action="../login.php">
                <input type="hidden" name="action" value="logout">
                <?= csrf_field() ?>
                <button type="submit" class="text-sm px-3.5 py-1.5 rounded-lg bg-copper hover:bg-burgundy text-cream transition">Log out</button>
            </form>
        </div>
    </div>

    <h1 class="text-4xl font-bold mb-7 text-espresso">Discount Coupons</h1>

    <p id="status-msg" class="hidden mb-4 rounded-lg px-4 py-3 text-sm" role="status"></p>

    <div class="grid lg:grid-cols-3 gap-7 items-start">
        <form id="coupon-form" class="bg-parchment rounded-2xl border-2 border-gold p-6 space-y-4 shadow-md">
            <h2 id="form-title" class="text-xl font-semibold text-espresso">Add coupon</h2>
            <input type="hidden" id="coupon-id" value="">

            <label class="block text-sm font-medium">
                Code
                <input id="code" required maxlength="32" placeholder="WELCOME10"
                       class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal uppercase">
            </label>

            <label class="block text-sm font-medium">
                Description
                <input id="description" maxlength="200" placeholder="10% off custom hoodies"
                       class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
            </label>

            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">
                    Type
                    <select id="discount_type" class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                        <option value="percent">Percent (%)</option>
                        <option value="fixed">Fixed (IDR)</option>
                    </select>
                </label>

                <label class="block text-sm font-medium">
                    Value
                    <input id="discount_value" type="number" min="1" required placeholder="10"
                           class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                </label>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <label class="block text-sm font-medium">
                    Min order (IDR)
                    <input id="min_order" type="number" min="0" value="0"
                           class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                </label>

                <label class="block text-sm font-medium">
                    Max uses
                    <input id="max_uses" type="number" min="1" placeholder="Unlimited"
                           class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
                </label>
            </div>

            <label class="block text-sm font-medium">
                Expires on (optional)
                <input id="expires_at" type="date" class="mt-1 w-full border border-gold rounded-lg px-3.5 py-2 font-normal">
            </label>

            <label class="flex items-center gap-2 text-sm">
                <input id="is_active" type="checkbox" checked class="rounded border-gold accent-burgundy">
                Active
            </label>

            <div class="flex gap-2">
                <button type="submit" id="save-btn"
                        class="flex-1 bg-burgundy text-cream rounded-xl px-4 py-2.5 text-base font-medium hover:bg-copper transition">
                    Save coupon
                </button>
                <button type="button" id="cancel-btn"
                        class="hidden border border-gold rounded-xl px-4 py-2.5 text-sm hover:bg-gold/20 transition">
                    Cancel
                </button>
            </div>
        </form>

        <section class="lg:col-span-2 bg-parchment rounded-2xl border-2 border-gold overflow-hidden shadow-md">
            <div class="p-5 border-b border-gold/50 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-espresso">All coupons</h2>
                <span id="coupon-count" class="text-xs text-copper"></span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-[#fdf0cc] border-b border-gold/60 text-xs uppercase text-espresso">
                        <tr>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Discount</th>
                            <th class="px-4 py-3">Used</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="coupons-body" class="divide-y divide-gold/30"></tbody>
                </table>
            </div>
        </section>
    </div>
</main>

<script>
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const form = document.getElementById('coupon-form');
const tbody = document.getElementById('coupons-body');
const statusMsg = document.getElementById('status-msg');
const cancelBtn = document.getElementById('cancel-btn');
const formTitle = document.getElementById('form-title');
const couponCount = document.getElementById('coupon-count');

let couponsCache = [];

function showMessage(text, isError = false) {
    statusMsg.textContent = text;
    statusMsg.className = 'mb-4 rounded-lg border px-4 py-3 text-sm ' +
        (isError ? 'bg-burgundy/10 border-burgundy/40 text-burgundy' : 'bg-parchment border-gold text-espresso');
}

function resetForm() {
    form.reset();
    document.getElementById('coupon-id').value = '';
    document.getElementById('is_active').checked = true;
    formTitle.textContent = 'Add coupon';
    cancelBtn.classList.add('hidden');
}

function formatDiscount(c) {
    if (c.discount_type === 'percent') return c.discount_value + '%';
    return 'Rp ' + Number(c.discount_value).toLocaleString('id-ID');
}

function renderCoupons(list) {
    couponsCache = list;
    couponCount.textContent = list.length + ' total';
    tbody.innerHTML = '';

    if (!list.length) {
        const tr = document.createElement('tr');
        const td = document.createElement('td');
        td.colSpan = 5;
        td.className = 'px-4 py-8 text-center text-gray-500';
        td.textContent = 'No coupons yet.';
        tr.appendChild(td);
        tbody.appendChild(tr);
        return;
    }

    for (const c of list) {
        const tr = document.createElement('tr');

        const tdCode = document.createElement('td');
        tdCode.className = 'px-4 py-3';
        const codeStrong = document.createElement('div');
        codeStrong.className = 'font-semibold';
        codeStrong.textContent = c.code;
        const desc = document.createElement('div');
        desc.className = 'text-xs text-copper';
        desc.textContent = c.description || '';
        tdCode.append(codeStrong, desc);

        const tdDisc = document.createElement('td');
        tdDisc.className = 'px-4 py-3 whitespace-nowrap';
        tdDisc.textContent = formatDiscount(c);

        const tdUsed = document.createElement('td');
        tdUsed.className = 'px-4 py-3 whitespace-nowrap';
        const limit = c.max_uses ? ' / ' + c.max_uses : '';
        tdUsed.textContent = `${c.used_count}${limit} used`;

        const tdStatus = document.createElement('td');
        tdStatus.className = 'px-4 py-3';
        const badge = document.createElement('span');
        const active = Number(c.is_active) === 1;
        badge.className = 'inline-block px-2.5 py-0.5 rounded-full text-xs font-medium border ' +
            (active ? 'bg-cream border-gold text-espresso' : 'bg-espresso/10 border-transparent text-espresso/70');
        badge.textContent = active ? 'Active' : 'Inactive';
        tdStatus.appendChild(badge);

        const tdActions = document.createElement('td');
        tdActions.className = 'px-4 py-3 text-right space-x-3 whitespace-nowrap';
        const editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'text-espresso hover:text-copper hover:underline font-medium';
        editBtn.textContent = 'Edit';
        editBtn.addEventListener('click', () => startEdit(c));

        const delBtn = document.createElement('button');
        delBtn.type = 'button';
        delBtn.className = 'text-burgundy hover:underline font-medium';
        delBtn.textContent = 'Delete';
        delBtn.addEventListener('click', () => deleteCoupon(c.id, c.code));

        tdActions.append(editBtn, delBtn);
        tr.append(tdCode, tdDisc, tdUsed, tdStatus, tdActions);
        tbody.appendChild(tr);
    }
}

function startEdit(c) {
    document.getElementById('coupon-id').value = c.id;
    document.getElementById('code').value = c.code;
    document.getElementById('description').value = c.description || '';
    document.getElementById('discount_type').value = c.discount_type;
    document.getElementById('discount_value').value = c.discount_value;
    document.getElementById('min_order').value = c.min_order;
    document.getElementById('max_uses').value = c.max_uses ?? '';
    document.getElementById('expires_at').value = c.expires_at ? c.expires_at.slice(0, 10) : '';
    document.getElementById('is_active').checked = Number(c.is_active) === 1;
    formTitle.textContent = 'Edit coupon #' + c.id;
    cancelBtn.classList.remove('hidden');
}

async function loadCoupons() {
    const res = await fetch('../api/coupons.php');
    const data = await res.json();
    if (!data.ok) throw new Error(data.error || 'Could not load coupons.');
    renderCoupons(data.coupons);
}

async function deleteCoupon(id, code) {
    if (!confirm(`Delete coupon "${code}"?`)) return;
    const res = await fetch('../api/coupons.php?id=' + encodeURIComponent(id), {
        method: 'DELETE',
        headers: { 'X-CSRF-Token': csrfToken }
    });
    if (res.status !== 204) {
        const data = await res.json().catch(() => ({}));
        showMessage(data.error || 'Could not delete coupon.', true);
        return;
    }
    showMessage(`Coupon "${code}" deleted.`);
    if (document.getElementById('coupon-id').value === String(id)) resetForm();
    await loadCoupons();
}

form.addEventListener('submit', async (event) => {
    event.preventDefault();
    const id = document.getElementById('coupon-id').value;
    const payload = {
        code: document.getElementById('code').value.trim(),
        description: document.getElementById('description').value.trim(),
        discount_type: document.getElementById('discount_type').value,
        discount_value: Number(document.getElementById('discount_value').value),
        min_order: Number(document.getElementById('min_order').value || 0),
        max_uses: document.getElementById('max_uses').value === '' ? null : Number(document.getElementById('max_uses').value),
        expires_at: document.getElementById('expires_at').value,
        is_active: document.getElementById('is_active').checked ? 1 : 0,
    };

    const url = id ? '../api/coupons.php?id=' + encodeURIComponent(id) : '../api/coupons.php';
    const method = id ? 'PUT' : 'POST';

    const res = await fetch(url, {
        method,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (!data.ok) {
        showMessage(data.error || 'Could not save coupon.', true);
        return;
    }
    showMessage(id ? `Updated coupon "${data.coupon.code}".` : `Created coupon "${data.coupon.code}".`);
    resetForm();
    await loadCoupons();
});

cancelBtn.addEventListener('click', resetForm);
loadCoupons().catch((err) => showMessage(err.message, true));
</script>
</body>
</html>
