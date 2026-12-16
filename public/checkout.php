<?php
// Checkout page: delivery form, and confirmation after the order is saved
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
// Only logged-in customers can order
if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
$_SESSION['cart'] ??= [];
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/midtrans.php';
require_once __DIR__ . '/../src/ui.php';

$e = fn($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$money = fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');

// After a successful order: checkout.php?order=5
$order = null;
if (isset($_GET['order'])) {
    // user_id check: customers can only see their own order
    $find = db()->prepare(
        'SELECT id, total, discount_amount, status, payment_method, payment_status, midtrans_order_id, midtrans_redirect_url
         FROM orders WHERE id = ? AND user_id = ?'
    );
    $find->execute([(int) $_GET['order'], $_SESSION['user']['id']]);
    $order = $find->fetch(PDO::FETCH_ASSOC);
    if ($order && ($order['payment_method'] ?? 'cod') === 'midtrans' && in_array($order['payment_status'] ?? '', ['unpaid', 'pending'], true)) {
        $order = midtrans_sync_order_status(db(), $order);
    }
}

if (!$order && !$_SESSION['cart']) {
    header('Location: cart.php');
    exit;
}

// Order summary, with prices from the database
$rows = [];
$total = 0;
if (!$order) {
    $find = db()->prepare(
        'SELECT p.name AS product, v.name AS variant, v.price
         FROM product_variants v
         JOIN products p ON p.id = v.product_id
         WHERE v.id = ? AND p.id = ?'
    );
    foreach ($_SESSION['cart'] as $item) {
        $find->execute([$item['variant_id'], $item['product_id']]);
        if ($info = $find->fetch(PDO::FETCH_ASSOC)) {
            $subtotal = (int) $info['price'] * $item['qty'];
            $total += $subtotal;
            $rows[] = $item + $info + ['subtotal' => $subtotal];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Checkout</title>
    <?php render_theme_head(); ?>
</head>
<body class="bg-cream text-espresso min-h-screen">
<main class="max-w-6xl mx-auto px-6 py-12">
<?php if ($order): ?>
    <?php
      $payMethod = (string) ($order['payment_method'] ?? 'cod');
      $payStatus = (string) ($order['payment_status'] ?? 'unpaid');
      $midUrl = (string) ($order['midtrans_redirect_url'] ?? '');
      $isMidtrans = $payMethod === 'midtrans';
      $isPaid = $payStatus === 'paid';
      $needsPayment = $isMidtrans && in_array($payStatus, ['unpaid', 'pending'], true);
    ?>
    <div class="bg-parchment rounded-2xl border-2 border-gold p-10 text-center shadow-md space-y-3">
        <h1 class="text-4xl font-bold text-espresso">
            <?= $isMidtrans ? ($isPaid ? 'Payment received!' : 'Order created — complete payment') : 'Thank you for your order!' ?>
        </h1>
        <p class="text-lg">Order #<?= $e($order['id']) ?> &middot; Total <?= $money((int) $order['total']) ?></p>
        <?php if ((int) ($order['discount_amount'] ?? 0) > 0): ?>
            <p class="text-sm text-burgundy font-medium">Coupon discount applied: -<?= $money((int) $order['discount_amount']) ?></p>
        <?php endif; ?>

        <p class="text-sm text-espresso/85">
            Payment Method:
            <strong><?= $isMidtrans ? 'Midtrans Online Payment (Sandbox)' : 'Cash on Delivery' ?></strong>
            &middot;
            Status:
            <span class="inline-block px-2.5 py-0.5 rounded-full text-xs font-semibold border border-gold bg-cream text-burgundy">
                <?= $e(ucfirst($payStatus)) ?>
            </span>
        </p>

        <?php if (!$isMidtrans): ?>
            <p class="text-copper">Please pay in cash when your order arrives.</p>
        <?php elseif ($isPaid): ?>
            <p class="text-copper">Your Midtrans sandbox payment has been confirmed.</p>
        <?php elseif ($needsPayment): ?>
            <p class="text-copper">Complete your payment on Midtrans, or refresh status if you already paid.</p>
        <?php else: ?>
            <p class="text-burgundy">This payment was <?= $e($payStatus) ?>.</p>
        <?php endif; ?>

        <div class="pt-4 flex flex-wrap items-center justify-center gap-3">
            <?php if ($needsPayment && $midUrl !== ''): ?>
                <a href="<?= $e($midUrl) ?>" class="bg-burgundy hover:bg-copper text-cream rounded-xl px-7 py-3.5 font-semibold transition">
                    Pay Now via Midtrans
                </a>
                <a href="checkout.php?order=<?= (int) $order['id'] ?>" class="border border-gold bg-cream hover:bg-gold/25 text-espresso rounded-xl px-6 py-3.5 font-medium transition">
                    Refresh Payment Status
                </a>
            <?php endif; ?>
            <a href="orders.php" class="bg-espresso hover:bg-copper text-cream rounded-xl px-7 py-3.5 font-semibold transition">View my orders</a>
        </div>
    </div>
<?php else: ?>
    <a href="cart.php" class="text-base text-burgundy hover:text-copper hover:underline">&larr; Back to cart</a>
    <h1 class="text-4xl font-bold mt-2 mb-7 text-espresso">Checkout</h1>
    <p id="checkout-error" class="hidden mb-4 rounded-lg bg-burgundy/10 border border-burgundy/40 text-burgundy px-4 py-3" role="alert"></p>

    <div class="grid md:grid-cols-2 gap-8 items-start">
        <form id="checkout-form" class="bg-parchment rounded-2xl border-2 border-gold p-7 space-y-5 shadow-md">
            <input type="hidden" name="csrf_token" value="<?= $e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="coupon_code" id="applied-coupon-code" value="">
            <label class="block text-sm font-medium">Full name
                <input name="customer_name" required maxlength="100" autocomplete="name"
                       value="<?= $e($_SESSION['user']['name'] ?? '') ?>" class="mt-1.5 w-full border border-gold rounded-lg px-4 py-2.5 text-base">
            </label>
            <label class="block text-sm font-medium">Phone number
                <input name="phone" type="tel" required maxlength="20" autocomplete="tel"
                       class="mt-1.5 w-full border border-gold rounded-lg px-4 py-2.5 text-base">
            </label>
            <label class="block text-sm font-medium">Delivery address
                <textarea name="address" required maxlength="500" rows="3" autocomplete="street-address"
                          class="mt-1.5 w-full border border-gold rounded-lg px-4 py-2.5 text-base"></textarea>
            </label>
            <div class="space-y-2.5">
                <span class="block text-sm font-medium text-espresso">Payment Method</span>
                <label class="flex items-start gap-3 p-3.5 rounded-xl border border-gold bg-[#fffdf5] cursor-pointer hover:border-copper transition">
                    <input type="radio" name="payment_method" value="cod" checked class="mt-1 accent-burgundy">
                    <span>
                        <strong class="block text-sm text-espresso">Cash on Delivery (COD)</strong>
                        <span class="block text-xs text-copper">Pay in cash when your order arrives.</span>
                    </span>
                </label>
                <label class="flex items-start gap-3 p-3.5 rounded-xl border border-gold bg-[#fffdf5] cursor-pointer hover:border-copper transition">
                    <input type="radio" name="payment_method" value="midtrans" class="mt-1 accent-burgundy">
                    <span>
                        <strong class="block text-sm text-espresso">Online Payment — Midtrans (Sandbox)</strong>
                        <span class="block text-xs text-copper">Pay securely via QRIS, GoPay, Bank Transfer / VA, or Card.</span>
                    </span>
                </label>
            </div>
            <button id="place-order" class="w-full bg-burgundy text-cream rounded-xl px-6 py-3.5 text-base font-semibold hover:bg-copper transition">Place order</button>
        </form>

        <section class="bg-parchment rounded-2xl border-2 border-gold p-7 shadow-md space-y-5">
            <div>
                <h2 class="text-xl font-semibold mb-4 text-espresso">Order summary</h2>
                <?php foreach ($rows as $row): ?>
                    <div class="flex justify-between gap-4 py-2.5 border-b border-gold/40 text-base">
                        <span><?= $e($row['product']) ?> (<?= $e($row['variant']) ?>) &times; <?= $e($row['qty']) ?></span>
                        <span class="whitespace-nowrap font-medium"><?= $money($row['subtotal']) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="pt-2 border-t border-gold/40 space-y-2.5">
                <label for="coupon-input" class="block text-sm font-medium text-espresso">Coupon Code</label>
                <div class="flex gap-2">
                    <input id="coupon-input" type="text" maxlength="32" placeholder="Enter coupon (e.g. WELCOME10)"
                           class="flex-1 border border-gold rounded-lg px-3.5 py-2 text-base uppercase">
                    <button type="button" id="apply-coupon-btn"
                            class="px-4 py-2 rounded-lg bg-espresso hover:bg-copper text-cream text-sm font-medium transition">
                        Apply
                    </button>
                    <button type="button" id="remove-coupon-btn"
                            class="hidden px-3.5 py-2 rounded-lg border border-gold text-burgundy hover:bg-burgundy/10 text-sm font-medium transition">
                        Remove
                    </button>
                </div>
                <p id="coupon-feedback" class="hidden text-sm rounded-lg px-3.5 py-2 border" role="status"></p>
            </div>

            <div class="pt-3 border-t border-gold/40 space-y-2">
                <p class="flex justify-between text-base text-espresso">
                    <span>Subtotal</span>
                    <span id="order-subtotal" data-subtotal="<?= (int) $total ?>"><?= $money($total) ?></span>
                </p>
                <p id="discount-row" class="hidden flex justify-between text-base text-burgundy font-medium">
                    <span>Discount (<span id="discount-code-label"></span>)</span>
                    <span id="discount-amount-label">-Rp 0</span>
                </p>
                <p class="flex justify-between font-bold text-2xl pt-2 border-t border-gold/40 text-burgundy">
                    <span>Total</span>
                    <span id="order-total"><?= $money($total) ?></span>
                </p>
            </div>
        </section>
    </div>
    <script>
        const form = document.getElementById('checkout-form');
        const button = document.getElementById('place-order');
        const errorBox = document.getElementById('checkout-error');

        const couponInput = document.getElementById('coupon-input');
        const applyCouponBtn = document.getElementById('apply-coupon-btn');
        const removeCouponBtn = document.getElementById('remove-coupon-btn');
        const couponFeedback = document.getElementById('coupon-feedback');
        const appliedCouponField = document.getElementById('applied-coupon-code');
        const subtotalEl = document.getElementById('order-subtotal');
        const discountRow = document.getElementById('discount-row');
        const discountCodeLabel = document.getElementById('discount-code-label');
        const discountAmountLabel = document.getElementById('discount-amount-label');
        const orderTotalEl = document.getElementById('order-total');

        const subtotalIdr = Number(subtotalEl.dataset.subtotal || 0);

        function formatIdr(amount) {
            return 'Rp ' + Math.round(Number(amount) || 0).toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        }

        function setCouponFeedback(message, isError) {
            if (!message) {
                couponFeedback.classList.add('hidden');
                couponFeedback.textContent = '';
                return;
            }
            couponFeedback.textContent = message;
            couponFeedback.className = 'text-sm rounded-lg px-3.5 py-2 border ' +
                (isError
                    ? 'bg-burgundy/10 border-burgundy/40 text-burgundy'
                    : 'bg-cream border-gold text-espresso');
        }

        function clearAppliedCoupon(clearMessage = false) {
            appliedCouponField.value = '';
            discountRow.classList.add('hidden');
            removeCouponBtn.classList.add('hidden');
            orderTotalEl.textContent = formatIdr(subtotalIdr);
            if (clearMessage) {
                setCouponFeedback('', false);
            }
        }

        async function applyCoupon() {
            const rawCode = couponInput.value.trim().toUpperCase();
            if (!rawCode) {
                clearAppliedCoupon(false);
                setCouponFeedback('Please enter a coupon code.', true);
                return false;
            }

            couponInput.value = rawCode;
            applyCouponBtn.disabled = true;

            try {
                const url = 'api/coupons.php?code=' + encodeURIComponent(rawCode) + '&subtotal=' + encodeURIComponent(subtotalIdr);
                const res = await fetch(url);
                const data = await res.json();
                if (!res.ok || !data.ok) {
                    throw new Error(data.error || 'Coupon requirements are not met.');
                }

                appliedCouponField.value = data.coupon.code;
                discountCodeLabel.textContent = data.coupon.code;
                discountAmountLabel.textContent = '-' + formatIdr(data.discount_idr);
                discountRow.classList.remove('hidden');
                removeCouponBtn.classList.remove('hidden');
                orderTotalEl.textContent = formatIdr(data.final_total_idr);

                const desc = data.coupon.description ? ' (' + data.coupon.description + ')' : '';
                setCouponFeedback('Coupon "' + data.coupon.code + '" applied' + desc + '.', false);
                return true;
            } catch (err) {
                clearAppliedCoupon(false);
                setCouponFeedback(err.message || 'Coupon could not be applied.', true);
                return false;
            } finally {
                applyCouponBtn.disabled = false;
            }
        }

        applyCouponBtn.addEventListener('click', applyCoupon);

        couponInput.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                applyCoupon();
            }
        });

        couponInput.addEventListener('input', () => {
            const typed = couponInput.value.trim().toUpperCase();
            if (appliedCouponField.value && typed !== appliedCouponField.value) {
                clearAppliedCoupon(true);
            } else if (!typed) {
                clearAppliedCoupon(true);
            }
        });

        removeCouponBtn.addEventListener('click', () => {
            couponInput.value = '';
            clearAppliedCoupon(true);
        });

        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            button.disabled = true; // stops double orders
            errorBox.classList.add('hidden');

            const typedCode = couponInput.value.trim().toUpperCase();
            if (typedCode && appliedCouponField.value !== typedCode) {
                const valid = await applyCoupon();
                if (!valid) {
                    button.disabled = false;
                    return;
                }
            }

            try {
                const response = await fetch('api/save_order.php', { method: 'POST', body: new FormData(form) });
                const result = await response.json();
                if (!response.ok || !result.ok) {
                    throw new Error(result.error);
                }
                if (result.redirect_url) {
                    location.href = result.redirect_url;
                    return;
                }
                location.href = 'checkout.php?order=' + result.order_id;
            } catch (error) {
                errorBox.textContent = error.message || 'Something went wrong. Please try again.';
                errorBox.classList.remove('hidden');
                button.disabled = false;
            }
        });
    </script>
<?php endif; ?>
</main>
</body>
</html>