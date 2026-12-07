<?php
/**
 * ORDER INVOICE (/api/invoice.php?order=ID) — printable, for the customer's own PAID orders (or main admin).
 * Not labelled as a GST tax invoice: no GSTIN is configured for the store.
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/shipment.php';
startSecureSession();
$admin = currentMainAdmin();
$customer = currentCustomer();
if (!$admin && !$customer) { http_response_code(401); exit('Please log in to view your invoice.'); }

$oid = (string)($_GET['order'] ?? '');
$order = null;
foreach (getStorage('orders', []) as $o) if (($o['orderId'] ?? '') === $oid) $order = $o;
if (!$order || (!$admin && !shipCustomerOwnsOrder($order, $customer))) { http_response_code(404); exit('Invoice not found.'); }
if (!in_array($order['paymentStatus'] ?? '', ['Paid', 'Refunded', 'Partially Refunded'], true)) { http_response_code(404); exit('An invoice is available after payment is confirmed.'); }

$site = getStorage('settings', [])['website'] ?? [];
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$m = function ($v) { return '₹' . number_format((float)$v, 2); };
$a = $order['shippingAddress'] ?? [];
$pb = $order['priceBreakdown'] ?? [];
$disc = (float)($pb['totalDiscount'] ?? $order['totalSavings'] ?? 0);
$rw = (float)($order['rewards']['redeemValue'] ?? 0);
$invNo = 'INV-' . preg_replace('/[^A-Z0-9-]/', '', strtoupper($order['orderId']));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Invoice <?php echo $h($order['orderId']); ?> — Shine &amp; Happy</title>
<style>
body{font-family:Lato,Segoe UI,system-ui,sans-serif;color:#1d2b25;background:#FAF7EF;margin:0;padding:24px}
.inv{max-width:820px;margin:0 auto;background:#fff;border:1px solid #e6dfcc;border-radius:16px;padding:32px}
.top{display:flex;justify-content:space-between;gap:16px;flex-wrap:wrap;border-bottom:3px solid #103D30;padding-bottom:16px}
.brand{display:flex;gap:12px;align-items:center}.brand img{width:64px;height:64px;border-radius:50%;object-fit:cover}
h1{font-family:'Playfair Display',Georgia,serif;color:#103D30;margin:0;font-size:26px}
small,.mut{color:#5d6b64}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px;margin:18px 0}
h3{margin:0 0 6px;font-size:13px;letter-spacing:.08em;text-transform:uppercase;color:#C5A059}
table{width:100%;border-collapse:collapse;margin-top:8px;font-size:14px}th{background:#103D30;color:#fff;text-align:left;padding:8px}td{padding:8px;border-bottom:1px solid #eee}
.r{text-align:right}.tot td{border:0;padding:4px 8px}.grand td{font-weight:800;font-size:16px;border-top:2px solid #103D30}
.btn{display:inline-block;margin:16px auto 0;padding:10px 20px;background:#103D30;color:#fff;border-radius:999px;border:0;font-weight:700;cursor:pointer}
@media print{body{background:#fff;padding:0}.inv{border:0}.noprint{display:none}}
@media(max-width:600px){.grid{grid-template-columns:1fr}.inv{padding:18px}}
</style><link rel="stylesheet" href="../css/brand-font.css?v=1"></head><body>
<div class="inv">
  <div class="top">
    <div class="brand"><img src="../image/logo/logo.jpeg" alt="Shine &amp; Happy logo"><div><h1>Shine &amp; Happy</h1><small>Beauty, cosmetics &amp; personal care retailer</small></div></div>
    <div><b>Order Invoice</b><br><small>Invoice no: <?php echo $h($invNo); ?><br>Order ID: <?php echo $h($order['orderId']); ?><br>Order date: <?php echo $h(date('d M Y', strtotime($order['createdAt']))); ?><?php if (!empty($order['paidAt'])): ?><br>Paid on: <?php echo $h(date('d M Y, h:i A', strtotime($order['paidAt']))); ?><?php endif; ?></small></div>
  </div>
  <div class="grid">
    <div><h3>Sold by</h3>Shine &amp; Happy<br><span class="mut">No.54, First floor, 6th cross, First main road, Datchinamoorthy Nagar, Sokkananthanpet, Puducherry, India – 605009<br><?php echo $h($site['supportPhone'] ?? ''); ?> · <?php echo $h($site['supportEmail'] ?? ''); ?></span></div>
    <div><h3>Delivered to</h3><?php echo $h($order['customer']['name'] ?? ''); ?><br><span class="mut"><?php echo $h(implode(', ', array_filter([$a['house'] ?? '', $a['street'] ?? '', $a['city'] ?? '', $a['district'] ?? '', ($a['state'] ?? '') . ' - ' . ($a['pincode'] ?? ''), $a['country'] ?? 'India']))); ?></span></div>
  </div>
  <table><thead><tr><th>Product</th><th class="r">Qty</th><th class="r">Unit price</th><th class="r">Amount</th></tr></thead><tbody>
  <?php foreach (($order['items'] ?? []) as $it): ?>
    <tr><td><?php echo $h($it['name'] ?? ''); ?></td><td class="r"><?php echo (int)($it['qty'] ?? 1); ?></td><td class="r"><?php echo $m($it['price'] ?? 0); ?></td><td class="r"><?php echo $m($it['lineTotal'] ?? (($it['price'] ?? 0) * ($it['qty'] ?? 1))); ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <table class="tot" style="max-width:360px;margin-left:auto">
    <?php if ($disc > 0): ?><tr><td>Offers &amp; discounts</td><td class="r">−<?php echo $m($disc); ?></td></tr><?php endif; ?>
    <tr><td>Product subtotal</td><td class="r"><?php echo $m($order['productSubtotal'] ?? 0); ?></td></tr>
    <?php if ($rw > 0): ?><tr><td>Shine Points used (<?php echo (int)$order['rewards']['redeemPoints']; ?> pts)</td><td class="r">−<?php echo $m($rw); ?></td></tr><?php endif; ?>
    <tr><td>Shipping (<?php echo $h($order['actualCourierName'] ?? ($order['selectedCourierName'] ?? 'Courier')); ?>)</td><td class="r"><?php echo $m($order['courierCharge'] ?? 0); ?></td></tr>
    <tr class="grand"><td>Total paid</td><td class="r"><?php echo $m($order['finalAmount'] ?? 0); ?></td></tr>
  </table>
  <p class="mut" style="font-size:13px;margin-top:18px">Payment: Razorpay<?php echo !empty($order['razorpayPaymentId']) ? ' · Transaction ID ' . $h($order['razorpayPaymentId']) : ''; ?> · Status: <?php echo $h($order['paymentStatus']); ?><?php echo !empty($order['refundReference']) ? ' · Refund ref ' . $h($order['refundReference']) : ''; ?><br>This is a computer-generated invoice and does not need a signature.</p>
  <div class="noprint" style="text-align:center"><button class="btn" onclick="window.print()">Print / Save as PDF</button></div>
</div>
</body></html>
