<?php
/**
 * ============================================================================
 * COURIER SERVICES & TRACKING INTEGRATION MODULE
 * Supports:
 * 1. DTDC (dtdc)
 * 2. India Post (india_post)
 * 3. ST Courier (st_courier)
 * 4. The Professional Couriers (professional_courier)
 * 5. Franch Express (french_express)
 *
 * Uses official API credentials when configured in couriers.json; otherwise
 * falls back to the courier's official tracking website + actual saved
 * events in tracking.json. Never generates fake tracking statuses/locations.
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';

function validateTrackingId(string $trackingId): bool {
    $clean = trim($trackingId);
    return (bool)preg_match('/^[A-Za-z0-9\-_]{5,35}$/', $clean);
}

function extractTrackingOrOrderId(string $raw): string {
    $raw = trim($raw);
    if ($raw === '') return '';
    // If it is a full URL or contains query parameters
    if (preg_match('#^https?://#i', $raw) || strpos($raw, '?') !== false || strpos($raw, '/') !== false) {
        $parts = parse_url($raw);
        if (!empty($parts['query'])) {
            parse_str($parts['query'], $queryParams);
            $keys = ['orderId', 'order_id', 'order', 'trackingId', 'tracking_id', 'tracking', 'track', 'q', 'awb', 'consignmentNo', 'consignment', 'cno', 'id', 'ref', 'trk_id'];
            foreach ($keys as $k) {
                if (!empty($queryParams[$k]) && is_string($queryParams[$k])) {
                    return trim($queryParams[$k]);
                }
            }
        }
        // Match GLW- pattern in URL
        if (preg_match('/GLW-\d{8}-[A-Za-z0-9]+/i', $raw, $m)) {
            return strtoupper(trim($m[0]));
        }
        // Match trailing path segment (e.g. /track/DTDC123456 or /p/DELH99887766)
        if (!empty($parts['path'])) {
            $segments = array_filter(explode('/', trim($parts['path'], '/')));
            $last = end($segments);
            if ($last && !preg_match('/\.(html|php|asp|aspx|jsp)$/i', $last)) {
                return trim($last);
            }
        }
    }
    // Match GLW- pattern inside arbitrary text
    if (preg_match('/GLW-\d{8}-[A-Za-z0-9]+/i', $raw, $m)) {
        return strtoupper(trim($m[0]));
    }
    return $raw;
}

function getCourierById(string $courierId): ?array {
    $couriers = getStorage('couriers', []);
    foreach ($couriers as $c) {
        if (($c['id'] ?? '') === $courierId) {
            return $c;
        }
    }
    return null;
}

function getOfficialTrackingFallbackUrls(): array {
    return [
        'dtdc' => 'https://www.dtdc.in/tracking.asp?strCnno={TRACKING_ID}',
        'india_post' => 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx?consignment={TRACKING_ID}',
        'st_courier' => 'https://stcourier.com/track/shipment?awb={TRACKING_ID}',
        'professional_courier' => 'https://www.tpcindia.com/track?awb={TRACKING_ID}',
        'french_express' => 'https://www.franchexpress.com/track/{TRACKING_ID}',
    ];
}

function buildCourierTrackingUrl(string $courierId, string $trackingId): string {
    $cleanId = trim($trackingId);
    if ($cleanId === '') {
        return '';
    }
    $courier = getCourierById($courierId);
    $fallbacks = getOfficialTrackingFallbackUrls();
    $tpl = ($courier['trackingUrlTemplate'] ?? '') ?: ($fallbacks[$courierId] ?? '');
    if ($tpl === '') {
        return '';
    }
    return str_replace('{TRACKING_ID}', urlencode($cleanId), $tpl);
}

function callAuthorizedCourierApi(array $courier, string $trackingId, array $extraHeaders = []): array {
    if (empty($courier['apiEnabled']) || empty($courier['apiEndpoint']) || !validateTrackingId($trackingId)) {
        return ['liveApi' => false, 'mode' => 'official_portal_fallback', 'events' => []];
    }
    if (!function_exists('curl_init')) {
        return ['liveApi' => false, 'mode' => 'official_portal_fallback', 'events' => []];
    }

    $url = str_replace('{TRACKING_ID}', urlencode($trackingId), $courier['apiEndpoint']);
    $headers = array_merge(['Accept: application/json'], $extraHeaders);
    if (!empty($courier['apiKey'])) {
        $headers[] = 'Authorization: Bearer ' . $courier['apiKey'];
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 10,
    ]);
    $raw = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    curl_close($ch);

    if ($code >= 200 && $code < 300 && $raw) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return [
                'liveApi' => true,
                'mode' => 'live_api',
                'raw' => $decoded,
                'events' => $decoded['events'] ?? ($decoded['history'] ?? []),
            ];
        }
    }
    return ['liveApi' => false, 'mode' => 'official_portal_fallback', 'events' => []];
}

/* Dedicated Integration Adapters for Each Courier Service */
function trackDtdcCourier(string $trackingId, array $courier): array {
    $headers = !empty($courier['apiKey']) ? ['X-Access-Token: ' . $courier['apiKey']] : [];
    return callAuthorizedCourierApi($courier, $trackingId, $headers);
}

function trackIndiaPostCourier(string $trackingId, array $courier): array {
    return callAuthorizedCourierApi($courier, $trackingId);
}

function trackStCourier(string $trackingId, array $courier): array {
    return callAuthorizedCourierApi($courier, $trackingId);
}

function trackProfessionalCourier(string $trackingId, array $courier): array {
    return callAuthorizedCourierApi($courier, $trackingId);
}

function trackFranchExpressCourier(string $trackingId, array $courier): array {
    return callAuthorizedCourierApi($courier, $trackingId);
}

function trackShipmentByCourier(string $courierId, string $trackingId): array {
    $courier = getCourierById($courierId) ?: ['id' => $courierId, 'name' => $courierId, 'apiEnabled' => false];
    $officialUrl = buildCourierTrackingUrl($courierId, $trackingId);

    switch ($courierId) {
        case 'dtdc':
            $res = trackDtdcCourier($trackingId, $courier);
            break;
        case 'india_post':
            $res = trackIndiaPostCourier($trackingId, $courier);
            break;
        case 'st_courier':
            $res = trackStCourier($trackingId, $courier);
            break;
        case 'professional_courier':
            $res = trackProfessionalCourier($trackingId, $courier);
            break;
        case 'french_express':
            $res = trackFranchExpressCourier($trackingId, $courier);
            break;
        default:
            $res = ['liveApi' => false, 'mode' => 'official_portal_fallback', 'events' => []];
            break;
    }

    $res['courierId'] = $courierId;
    $res['courierName'] = $courier['name'] ?? $courierId;
    $res['trackingId'] = $trackingId;
    $res['officialTrackingUrl'] = $officialUrl;
    $res['requiresCredentials'] = empty($courier['apiEnabled']) || empty($courier['apiEndpoint']);
    return $res;
}

function fetchExternalCourierApiStatus(string $courierId, string $trackingId): array {
    $res = trackShipmentByCourier($courierId, $trackingId);
    return [
        'available' => !empty($res['liveApi']),
        'mode' => $res['mode'],
        'data' => $res['raw'] ?? null,
    ];
}

function appendOrderTrackingStep(string $orderId, string $status, string $location, string $description, string $proofImage = '', string $updatedBy = 'Courier Agent'): array {
    $trackingAll = getStorage('tracking', []);
    if (!isset($trackingAll[$orderId]) || !is_array($trackingAll[$orderId])) {
        $trackingAll[$orderId] = [];
    }
    $entry = [
        'id' => 'TRK-' . substr(bin2hex(random_bytes(4)), 0, 8),
        'status' => $status,
        'location' => $location,
        'date' => date('d-m-Y'),
        'time' => date('h:i A'),
        'timestamp' => date('c'),
        'description' => $description,
        'proofImage' => $proofImage,
        'updatedBy' => $updatedBy,
    ];
    $trackingAll[$orderId][] = $entry;
    saveStorage('tracking', $trackingAll);
    return $entry;
}
