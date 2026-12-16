<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../config/swift_wallet.php';
require_role('client');

$client_id  = current_user_id();
$request_id = (int) ($_GET['id'] ?? 0);

$message = '';
if (isset($_GET['success']) && $_GET['success'] === 'manual_payment_submitted') {
    $message = '<div class="alert alert-success">Manual payment submitted. Admin will confirm your payment shortly.</div>';
} elseif (isset($_GET['error'])) {
    if ($_GET['error'] === 'invalid_request') {
        $message = '<div class="alert alert-error">Invalid request.</div>';
    } elseif ($_GET['error'] === 'request_not_found') {
        $message = '<div class="alert alert-error">Request not found.</div>';
    } elseif ($_GET['error'] === 'invalid_status') {
        $message = '<div class="alert alert-error">This request is not ready for payment.</div>';
    }
}

$stmt = $conn->prepare("
    SELECT dr.id, dr.status, s.name AS service_name, s.price
    FROM design_requests dr
    JOIN services s ON s.id = dr.service_id
    WHERE dr.id = ? AND dr.client_id = ?
");
$stmt->bind_param('ii', $request_id, $client_id);
$stmt->execute();
$request = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$request) {
    die('Request not found.');
}

if (!in_array($request['status'], ['approved', 'payment_pending'])) {
    die('This request is not ready for payment (status: ' . htmlspecialchars(status_label($request['status'])) . ').');
}

// Check if Swift Wallet is configured
// The callback URL is optional (left out on localhost): status polling confirms payments.
$swift_configured = !empty($swift_api_key);

$page_title = 'Payment';
require __DIR__ . '/../includes/header.php';
?>

<p><a href="dashboard.php">&laquo; Back to Dashboard</a></p>

<div class="card" style="max-width:480px;">
    <h2>Payment - Request #<?= $request['id'] ?></h2>
    <p><strong>Service:</strong> <?= htmlspecialchars($request['service_name']) ?></p>
    <p><strong>Amount Due:</strong> KSh <?= number_format($request['price'], 2) ?></p>
    <?= $message ?>

    <?php if ($swift_configured): ?>
    <div id="pay-status" style="margin:14px 0;"></div>

    <form id="pay-form">
        <div class="form-row">
            <label>M-Pesa Phone Number</label>
            <input type="text" name="phone_number" id="phone_number" placeholder="07XXXXXXXX" required>
        </div>
        <button type="submit" class="btn" id="pay-btn">Pay with M-Pesa (Swift Wallet)</button>
    </form>
    <?php else: ?>
    <div class="alert alert-warning">
        <strong>Swift Wallet Integration Not Configured</strong><br>
        Automatic M-Pesa payments are not currently available. Please use manual payment.
    </div>

    <div class="alert alert-info">
        <strong>Manual Payment Instructions:</strong><br>
        1. Send KSh <?= number_format($request['price'], 2) ?> via M-Pesa to: <strong>07XXXXXXXX</strong><br>
        2. Use Account Number: <strong><?= 'FWD-' . str_pad((string) $request_id, 8, '0', STR_PAD_LEFT) ?></strong><br>
        3. After payment, contact admin to confirm your payment
    </div>

    <form method="POST" action="../auth/payments/manual_payment.php">
        <input type="hidden" name="request_id" value="<?= $request_id ?>">
        <button type="submit" class="btn">I Have Made Manual Payment</button>
    </form>
    <?php endif; ?>
</div>

<?php if ($swift_configured): ?>
<script>
const requestId = <?= (int) $request['id'] ?>;
const form = document.getElementById('pay-form');
const statusBox = document.getElementById('pay-status');
const payBtn = document.getElementById('pay-btn');
let pollTimer = null;

function showStatus(message, type) {
    statusBox.innerHTML = '<div class="alert alert-' + type + '">' + message + '</div>';
}

function pollPaymentStatus(checkoutId) {
    let attempts = 0;
    pollTimer = setInterval(async () => {
        attempts++;
        try {
            const params = new URLSearchParams({ request_id: requestId, checkout_request_id: checkoutId || '' });
            const res = await fetch('../auth/payments/check_status.php?' + params.toString());
            const data = await res.json();

            if (data.status === 'completed') {
                clearInterval(pollTimer);
                showStatus('Payment confirmed! Redirecting to your dashboard&hellip;', 'success');
                setTimeout(() => { window.location.href = 'dashboard.php'; }, 1500);
            } else if (data.status === 'failed') {
                clearInterval(pollTimer);
                showStatus('Payment failed: ' + (data.error || 'please try again.'), 'error');
                payBtn.disabled = false;
            } else if (attempts > 80) { // ~4 minutes at 3s intervals
                clearInterval(pollTimer);
                showStatus('Still waiting on confirmation. If you completed the M-Pesa prompt, refresh this page in a moment.', 'warning');
                payBtn.disabled = false;
            }
        } catch (err) {
            // Network hiccup - keep polling silently, don't spam the user
        }
    }, 3000);
}

form.addEventListener('submit', async (e) => {
    e.preventDefault();
    payBtn.disabled = true;
    showStatus('Sending M-Pesa prompt to your phone&hellip;', 'warning');

    try {
        const res = await fetch('../auth/payments/initiate.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                request_id: requestId,
                phone_number: document.getElementById('phone_number').value.trim(),
            }),
        });
        const data = await res.json();

        if (!data.success) {
            showStatus(data.error || 'Could not start the payment. Please try again.', 'error');
            payBtn.disabled = false;
            return;
        }

        showStatus('Prompt sent! Enter your M-Pesa PIN on your phone to complete payment.', 'warning');
        pollPaymentStatus(data.checkout_request_id);
    } catch (err) {
        console.error('Payment error:', err);
        showStatus('Something went wrong contacting the payment service. Error: ' + err.message, 'error');
        payBtn.disabled = false;
    }
});
</script>
<?php endif; ?>

<?php require __DIR__ . '/../includes/footer.php'; ?>
