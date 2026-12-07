<?php
/**
 * ============================================================================
 * OWNER ORDER FLOW (Main Admin)
 *
 *   1. Customer pays            → order appears in "Product Order List" (New)
 *                                  (the automatic "order received" WhatsApp is
 *                                  sent by the payment step, unchanged)
 *   2. Owner presses ACCEPT     → customer gets the "order accepted" WhatsApp
 *                                  → order moves to "Courier Sending Pending"
 *   3. Owner presses SEND       → only now the Courier Agent panel sees it
 *
 * The owner's acceptance is stored in its own fields (ownerStatus / ownerAcceptedAt /
 * ownerAcceptedBy) so it never mixes with the courier agent's own "Accept" step
 * (agentAcceptanceStatus), which the agent still does in the courier panel.
 * ============================================================================
 */
require_once __DIR__ . '/security.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/courier_api.php'; // appendOrderTrackingStep()

/** Order has been confirmed by the owner (older orders that already moved on count as confirmed). */
function orderOwnerAccepted(array $o): bool {
    if (!empty($o['ownerAcceptedAt']) || ($o['ownerStatus'] ?? '') === 'Accepted') return true;
    // Orders handled before this flow existed
    if (orderSentToCourier($o)) return true;
    if (($o['agentAcceptanceStatus'] ?? '') === 'Accepted') return true;
    return in_array((string)($o['orderStatus'] ?? ''), ['Packed', 'Shipped', 'Picked Up', 'In Transit', 'Reached Destination Hub', 'Out for Delivery', 'Delivered'], true);
}

function orderIsLiveForOwner(array $o): bool {
    return ($o['paymentStatus'] ?? '') === 'Paid'
        && ($o['orderStatus'] ?? '') !== 'Cancelled'
        && ($o['agentAcceptanceStatus'] ?? '') !== 'Rejected';
}

/** Step 1 → waiting for the owner to press Accept. */
function orderAwaitingOwnerAccept(array $o): bool {
    return orderIsLiveForOwner($o) && !orderOwnerAccepted($o);
}

/** Step 2 → accepted by the owner but NOT yet sent to the courier agent. */
function orderCourierPending(array $o): bool {
    return orderIsLiveForOwner($o) && orderOwnerAccepted($o) && !orderSentToCourier($o);
}

/** Which tab an order belongs to in the Product Order List. */
function orderOwnerStage(array $o): string {
    if (($o['paymentStatus'] ?? '') !== 'Paid') return 'unpaid';
    if (!orderIsLiveForOwner($o)) return 'cancelled';
    if (!orderOwnerAccepted($o)) return 'new';
    if (!orderSentToCourier($o)) return 'pending';
    return 'sent';
}

function orderFlowCounts(?array $orders = null): array {
    $c = ['new' => 0, 'pending' => 0, 'sent' => 0, 'unpaid' => 0, 'cancelled' => 0, 'all' => 0];
    foreach ($orders ?? getStorage('orders', []) as $o) {
        $c[orderOwnerStage($o)]++;
        $c['all']++;
    }
    return $c;
}

/** The text the customer receives when the owner accepts (also used for the manual WhatsApp link). */
function buildOwnerAcceptCustomerText(array $o): string {
    $items = implode(', ', array_map(fn($it) => ($it['name'] ?? 'Product') . ' x' . intval($it['qty'] ?? 1), $o['items'] ?? []));
    return 'Hello ' . ($o['customer']['name'] ?? 'Customer') . "!\n\n"
        . "Great news! Your order has been ACCEPTED and confirmed by Shine & Happy.\n\n"
        . 'Order ID: ' . ($o['orderId'] ?? '') . "\n"
        . 'Products: ' . $items . "\n"
        . 'Total Paid: ₹' . ($o['finalAmount'] ?? 0) . "\n\n"
        . "We will update you once your order is packed and shipped.\n"
        . 'Thank you for shopping with us!';
}

/**
 * Owner accepts an order: saves the acceptance, then sends the "order accepted" WhatsApp
 * to the customer automatically (WhatsApp Cloud API). The result of that message is saved
 * on the order so the owner can see it and resend / open WhatsApp manually if needed.
 */
function ownerAcceptOrder(string $orderId, string $actor): array {
    $orders = getStorage('orders', []);
    $idx = null;
    foreach ($orders as $i => $o) {
        if (($o['orderId'] ?? '') === $orderId) { $idx = $i; break; }
    }
    if ($idx === null) return ['ok' => false, 'error' => 'Order not found.'];
    $o = $orders[$idx];
    if (($o['paymentStatus'] ?? '') !== 'Paid') return ['ok' => false, 'error' => 'Only paid orders can be accepted.'];
    if (!orderIsLiveForOwner($o)) return ['ok' => false, 'error' => 'This order is cancelled.'];
    if (orderOwnerAccepted($o)) return ['ok' => false, 'error' => 'Order ' . $orderId . ' is already accepted.'];

    $now = date('c');
    $o['ownerStatus'] = 'Accepted';
    $o['ownerAcceptedAt'] = $now;
    $o['ownerAcceptedBy'] = $actor;
    if (in_array((string)($o['orderStatus'] ?? ''), ['', 'Order Placed', 'Payment Successful', 'Paid', 'Pending'], true)) {
        $o['orderStatus'] = 'Order Confirmed';
    }
    $o['updatedAt'] = $now;
    $orders[$idx] = $o;
    saveStorage('orders', $orders);

    try { appendOrderTrackingStep($orderId, 'Order Confirmed', 'Shine & Happy', 'Your order was accepted by Shine & Happy.', '', $actor); } catch (\Throwable $e) {}

    // WhatsApp to the customer (automatic, same sender the site already uses)
    $wa = ['status' => 'not_sent', 'error' => '', 'at' => date('c')];
    try {
        require_once __DIR__ . '/whatsapp.php';
        $r = dispatchWhatsAppOrderAccepted($o + ['acceptedAt' => $now], $actor);
        $cust = $r['customer'] ?? [];
        $wa['status'] = !empty($cust['sent']) ? 'sent' : (string)($cust['status'] ?? 'failed');
        $wa['error'] = (string)($cust['error'] ?? '');
    } catch (\Throwable $e) {
        $wa['status'] = 'failed';
        $wa['error'] = $e->getMessage();
    }
    try {
        require_once __DIR__ . '/mailer.php';
        if (!empty($o['customer']['email'])) {
            sendEmailViaPhpMailerOrSmtp(
                $o['customer']['email'],
                "Order Accepted & Confirmed — {$orderId} | Shine & Happy",
                '<p>Hello ' . e($o['customer']['name'] ?? 'Customer') . ",</p><p>Great news! Your order <strong>{$orderId}</strong> has been accepted and confirmed by Shine &amp; Happy.</p>",
                'customer', $orderId, 'order_accepted'
            );
        }
    } catch (\Throwable $e) {}

    // remember the WhatsApp result on the order
    $orders = getStorage('orders', []);
    foreach ($orders as &$x) {
        if (($x['orderId'] ?? '') === $orderId) { $x['ownerAcceptWhatsApp'] = $wa; $o = $x; break; }
    }
    unset($x);
    saveStorage('orders', $orders);

    return ['ok' => true, 'order' => $o, 'whatsapp' => $wa];
}

/** Resend the "order accepted" WhatsApp (owner pressed Resend). */
function ownerResendAcceptWhatsApp(string $orderId, string $actor): array {
    $orders = getStorage('orders', []);
    foreach ($orders as &$x) {
        if (($x['orderId'] ?? '') !== $orderId) continue;
        if (!orderOwnerAccepted($x)) return ['ok' => false, 'error' => 'Accept the order first.'];
        $wa = ['status' => 'failed', 'error' => '', 'at' => date('c')];
        try {
            require_once __DIR__ . '/whatsapp.php';
            $txt = buildOwnerAcceptCustomerText($x);
            $r = sendWhatsAppCloudMessage($x['customer']['mobile'] ?? '', $txt, 'customer', $orderId, 'order_accepted_resend');
            $wa['status'] = !empty($r['sent']) ? 'sent' : (string)($r['status'] ?? 'failed');
            $wa['error'] = (string)($r['error'] ?? '');
        } catch (\Throwable $e) { $wa['error'] = $e->getMessage(); }
        $x['ownerAcceptWhatsApp'] = $wa;
        saveStorage('orders', $orders);
        return ['ok' => true, 'whatsapp' => $wa];
    }
    return ['ok' => false, 'error' => 'Order not found.'];
}

/** Owner sends accepted orders to the Courier Agent panel. Orders not yet accepted are refused. */
function ownerSendToCourier(array $orderIds, string $actor): array {
    $orderIds = array_values(array_filter(array_map('strval', $orderIds)));
    if (!$orderIds) return ['ok' => false, 'error' => 'Please select at least one order.', 'sent' => [], 'skipped' => []];
    $orders = getStorage('orders', []);
    $sent = []; $skipped = [];
    foreach ($orders as &$o) {
        $id = $o['orderId'] ?? '';
        if (!in_array($id, $orderIds, true)) continue;
        if (!orderCourierPending($o)) { $skipped[] = $id; continue; }
        $o['sentToCourierAt'] = date('c');
        $o['sentToCourierBy'] = $actor;
        $o['courierHidden'] = false;
        $o['updatedAt'] = date('c');
        $sent[] = $id;
    }
    unset($o);
    if ($sent) {
        saveStorage('orders', $orders);
        foreach ($sent as $id) {
            try { appendOrderTrackingStep($id, 'Order Confirmed', 'Shine & Happy', 'Order handed to our courier team for packing & shipping.', '', $actor); } catch (\Throwable $e) {}
        }
    }
    foreach ($orderIds as $id) if (!in_array($id, $sent, true) && !in_array($id, $skipped, true)) $skipped[] = $id;
    return ['ok' => (bool)$sent, 'sent' => $sent, 'skipped' => $skipped, 'error' => $sent ? '' : 'No order was sent. Only orders you have accepted (and not sent yet) can be sent to the courier.'];
}
