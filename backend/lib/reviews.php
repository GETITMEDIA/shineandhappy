<?php
/**
 * CUSTOMER REVIEWS — storage, verified-purchase check and seeding.
 * Status: pending | approved | hidden | rejected. Deleting is an explicit admin action.
 * Spam / abuse / privacy violations may be hidden; genuine negative feedback is never hidden for its rating.
 */
require_once __DIR__ . '/storage.php';

function reviewsLoad(): array {
    $list = getStorage('reviews', null);
    if (!is_array($list)) {
        $list = reviewsSeedFromHomepage();
        saveStorage('reviews', $list);
    }
    // One-time link of imported reviews to their product (exact product-name match only) so each
    // review appears on that product's page. Reviews that name no single product stay unlinked.
    $changed = false;
    $byName = null;
    foreach ($list as &$r) {
        if (($r['productId'] ?? '') !== '' || !empty($r['linkChecked'])) continue;
        if ($byName === null) {
            $byName = [];
            foreach ((array)getStorage('products', []) as $p) $byName[mb_strtolower(trim((string)($p['name'] ?? '')))][] = (string)$p['id'];
        }
        $k = mb_strtolower(trim((string)($r['product'] ?? '')));
        if (isset($byName[$k]) && count($byName[$k]) === 1) $r['productId'] = $byName[$k][0];
        $r['linkChecked'] = true;
        $changed = true;
    }
    unset($r);
    if ($changed) saveStorage('reviews', $list);
    return $list;
}

/** Photos of a review that the admin approved (each photo is moderated separately). */
function reviewsApprovedPhotos(array $r): array {
    $out = [];
    foreach ((array)($r['photos'] ?? []) as $i => $ph) {
        if (($ph['status'] ?? '') === 'approved') $out[] = $i;
    }
    // older single-photo reviews: the photo follows the review's own approval
    if (!$out && !empty($r['photo']) && empty($r['photos'])) $out[] = -1;
    return $out;
}

/**
 * Ratings (Part 2 review system): approved reviews only. Average = sum of individual approved stars ÷ number of
 * approved rated reviews (never an average of rounded product averages). Reviews without stars are counted as
 * reviews but not in the score. No reviews → no score (never a fake rating).
 */
function reviewsSummary(?array $list = null): array {
    $list = $list ?? reviewsLoad();
    $prod = [];
    $sum = 0; $rated = 0; $approved = 0;
    foreach ($list as $r) {
        if (($r['status'] ?? '') !== 'approved') continue;
        $approved++;
        $pid = (string)($r['productId'] ?? '');
        $stars = isset($r['rating']) && $r['rating'] !== null ? max(1, min(5, (int)$r['rating'])) : 0;
        if ($pid !== '') {
            $prod[$pid] = $prod[$pid] ?? ['count' => 0, 'rated' => 0, 'sum' => 0, 'hist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]];
            $prod[$pid]['count']++;
            if ($stars) { $prod[$pid]['rated']++; $prod[$pid]['sum'] += $stars; $prod[$pid]['hist'][$stars]++; }
        }
        if ($stars) { $sum += $stars; $rated++; }
    }
    foreach ($prod as &$p) { $p['avg'] = $p['rated'] ? round($p['sum'] / $p['rated'], 2) : null; unset($p['sum']); }
    unset($p);
    return ['overall' => ['avg' => $rated ? round($sum / $rated, 2) : null, 'rated' => $rated, 'approved' => $approved], 'products' => $prod];
}

function reviewsSave(array $list): void {
    saveStorage('reviews', array_values($list));
}

/** One-time import of the customer messages already shown on the homepage (no star ratings were given, so none are shown). */
function reviewsSeedFromHomepage(): array {
    $html = @file_get_contents(APP_ROOT . '/index.html');
    $out = [];
    if ($html && preg_match('/window\.SH_REVIEWS\s*=\s*(\[.*?\]);\s*<\/script>/s', $html, $m)) {
        $arr = json_decode($m[1], true);
        if (is_array($arr)) {
            foreach ($arr as $i => $r) {
                $out[] = [
                    'id' => 'RV-SEED-' . str_pad((string)($i + 1), 3, '0', STR_PAD_LEFT),
                    'customerId' => '',
                    'name' => (strcasecmp(trim((string)($r['name'] ?? '')), 'Verified Customer') === 0 || trim((string)($r['name'] ?? '')) === '') ? 'Happy Customer' : (string)$r['name'],
                    'rating' => null,
                    'text' => (string)($r['quote'] ?? ''),
                    'productId' => '',
                    'product' => (string)($r['product'] ?? ''),
                    'productImage' => (string)($r['img'] ?? ''),
                    'photo' => '',
                    'verified' => false,
                    'source' => 'Customer message (imported)',
                    'status' => 'approved',
                    'moderationReason' => '',
                    'createdAt' => '2026-12-01T10:00:00+05:30',
                    'history' => [],
                ];
            }
        }
    }
    return $out;
}

/** Verified Purchase only when the product is in one of this customer's Delivered orders. */
function reviewsIsVerifiedPurchase(string $customerId, string $productId): array {
    if ($customerId === '' || $productId === '') return [false, ''];
    foreach (getStorage('orders', []) as $o) {
        if (($o['customerId'] ?? '') !== $customerId) continue;
        if (($o['orderStatus'] ?? '') !== 'Delivered') continue;
        foreach ((array)($o['items'] ?? []) as $it) {
            if (($it['id'] ?? '') === $productId) return [true, (string)($o['orderId'] ?? '')];
        }
        if (in_array($productId, (array)($o['productIds'] ?? []), true)) return [true, (string)($o['orderId'] ?? '')];
    }
    return [false, ''];
}

function reviewsPublicShape(array $r): array {
    return [
        'id' => $r['id'],
        'name' => $r['name'],
        'rating' => $r['rating'] === null ? null : intval($r['rating']),
        'text' => $r['text'],
        'product' => $r['product'],
        'productId' => $r['productId'] ?? '',
        'productImage' => $r['productImage'] ?? '',
        // only admin-approved photos, served through api/review-photo.php
        'photos' => array_map(fn($i) => 'api/review-photo.php?id=' . rawurlencode((string)$r['id']) . '&n=' . $i, reviewsApprovedPhotos($r)),
        'photo' => '',
        'title' => (string)($r['title'] ?? ''),
        'verified' => !empty($r['verified']),
        'featured' => !empty($r['featured']),
        'reply' => (string)($r['reply'] ?? ''),
        'date' => substr((string)($r['createdAt'] ?? ''), 0, 10),
    ];
}

/**
 * Remove EXIF / GPS location / XMP / text metadata from an uploaded photo without re-encoding it
 * (works without the GD extension). JPEG: APP1/APP13/COM segments; PNG: eXIf/tEXt/zTXt/iTXt/tIME chunks;
 * WebP: EXIF/XMP chunks. Returns false when the file is not a well-formed image of that type.
 */
function reviewsStripImageMeta(string $file, string $mime): bool {
    $d = @file_get_contents($file);
    if ($d === false || $d === '') return false;
    $out = null;
    if ($mime === 'image/jpeg') {
        if (substr($d, 0, 2) !== "\xFF\xD8") return false;
        $out = "\xFF\xD8"; $i = 2; $n = strlen($d);
        while ($i + 4 <= $n) {
            if ($d[$i] !== "\xFF") return false;
            $m = ord($d[$i + 1]);
            if ($m === 0xD9) { $out .= "\xFF\xD9"; break; }
            if ($m === 0xDA) { $out .= substr($d, $i); break; }          // start of scan: copy the image data
            if ($m >= 0xD0 && $m <= 0xD7 || $m === 0x01) { $out .= substr($d, $i, 2); $i += 2; continue; }
            $len = (ord($d[$i + 2]) << 8) | ord($d[$i + 3]);
            if ($len < 2 || $i + 2 + $len > $n) return false;
            if (!in_array($m, [0xE1, 0xED, 0xFE], true)) $out .= substr($d, $i, 2 + $len); // drop EXIF/XMP, IPTC, comments
            $i += 2 + $len;
        }
    } elseif ($mime === 'image/png') {
        if (substr($d, 0, 8) !== "\x89PNG\r\n\x1a\n") return false;
        $out = substr($d, 0, 8); $i = 8; $n = strlen($d);
        while ($i + 12 <= $n) {
            $len = unpack('N', substr($d, $i, 4))[1];
            $type = substr($d, $i + 4, 4);
            if ($i + 12 + $len > $n) return false;
            if (!in_array($type, ['eXIf', 'tEXt', 'zTXt', 'iTXt', 'tIME'], true)) $out .= substr($d, $i, 12 + $len);
            $i += 12 + $len;
            if ($type === 'IEND') break;
        }
    } elseif ($mime === 'image/webp') {
        if (substr($d, 0, 4) !== 'RIFF' || substr($d, 8, 4) !== 'WEBP') return false;
        $body = ''; $i = 12; $n = strlen($d);
        while ($i + 8 <= $n) {
            $type = substr($d, $i, 4);
            $len = unpack('V', substr($d, $i + 4, 4))[1];
            $size = 8 + $len + ($len & 1);
            if ($i + 8 + $len > $n) return false;
            $chunk = substr($d, $i, min($size, $n - $i));
            if ($type === 'VP8X' && strlen($chunk) > 8) $chunk[8] = chr(ord($chunk[8]) & ~0x0C); // clear EXIF + XMP flags
            if (!in_array($type, ['EXIF', 'XMP '], true)) $body .= $chunk;
            $i += $size;
        }
        $out = 'RIFF' . pack('V', 4 + strlen($body)) . 'WEBP' . $body;
    } else {
        return false;
    }
    return $out !== null && file_put_contents($file, $out) !== false;
}

/** Save one review photo privately (backend/storage/private/reviews), metadata removed. */
function reviewsSavePhoto(array $file): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) return ['ok' => false, 'error' => 'A photo could not be uploaded. Please try again.'];
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) return ['ok' => false, 'error' => 'Each photo must be 5 MB or smaller.'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$ext) return ['ok' => false, 'error' => 'Photos must be JPG, PNG or WebP.'];
    $info = @getimagesize($file['tmp_name']);
    if (!$info || $info[0] < 1 || $info[1] < 1) return ['ok' => false, 'error' => 'One of the files is not a valid image.'];
    $dir = STORAGE_DIR . '/private/reviews';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    $name = 'rv_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    $dest = $dir . '/' . $name;
    if (!move_uploaded_file($file['tmp_name'], $dest)) return ['ok' => false, 'error' => 'Failed to save the photo.'];
    if (!reviewsStripImageMeta($dest, $mime)) { @unlink($dest); return ['ok' => false, 'error' => 'One of the files is not a valid image.']; }
    return ['ok' => true, 'path' => 'backend/storage/private/reviews/' . $name];
}
