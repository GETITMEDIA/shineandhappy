<?php
/**
 * FIRST-ORDER WELCOME OFFER — public state for the logged-in visitor (Part 2 §02).
 * GET → { eligible, showBadge, code, percent, mode, ... }
 * Eligibility is decided on the server from the verified account and its order history.
 * Anonymous visitors are never told they are eligible (a first visit is not proof of a first order).
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/first_order.php';
startSecureSession();
header('Cache-Control: no-store');
jsonResponse(['success' => true, 'loggedIn' => (bool)currentCustomer()] + firstOrderPublicState(currentCustomer()));
