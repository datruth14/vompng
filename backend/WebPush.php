<?php
/*
 * Web Push (VAPID + RFC 8291 aes128gcm) helper functions.
 *
 * Sends push notifications to browser PushService endpoints (FCM, etc.)
 * using only the openssl extension (ECDH P-256 + AES-128-GCM + ES256 JWT).
 *
 * If VAPID keys are not configured, this module degrades gracefully and
 * returns success=false, allowing the in-app poll mechanism to still work.
 */

require_once __DIR__ . '/Database.php';

/* The application server's VAPID public/private key pair (URL-safe base64). */
function webpush_vapid_keys()
{
    $publicKey  = getenv('VAPID_PUBLIC_KEY')  ?: ($_ENV['VAPID_PUBLIC_KEY'] ?? '');
    $privateKey = getenv('VAPID_PRIVATE_KEY') ?: ($_ENV['VAPID_PRIVATE_KEY'] ?? '');
    return ['public' => $publicKey, 'private' => $privateKey];
}

function webpush_configured()
{
    $keys = webpush_vapid_keys();
    return $keys['public'] !== '' && $keys['private'] !== '';
}

/* save a subscription for a given user (UPSERT on endpoint). */
function webpush_save_subscription($userId, $endpoint, $p256dh, $auth, $userAgent = '')
{
    $db = db_get_connection();
    $existing = $db->prepare('SELECT id FROM push_subscriptions WHERE endpoint = ?');
    $existing->execute([$endpoint]);
    $row = $existing->fetch(PDO::FETCH_ASSOC);

    if ($row) {
        $upd = $db->prepare('UPDATE push_subscriptions SET user_id = ?, p256dh = ?, auth = ?, user_agent = ?, updated_at = NOW() WHERE id = ?');
        return $upd->execute([$userId, $p256dh, $auth, $userAgent, $row['id']]);
    }

    $ins = $db->prepare('INSERT INTO push_subscriptions (id, user_id, endpoint, p256dh, auth, user_agent, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())');
    return $ins->execute([bin2hex(random_bytes(12)), $userId, $endpoint, $p256dh, $auth, $userAgent]);
}

/* Remove a subscription (e.g. when the browser reports it as gone). */
function webpush_delete_subscription($endpoint)
{
    $db = db_get_connection();
    $stmt = $db->prepare('DELETE FROM push_subscriptions WHERE endpoint = ?');
    return $stmt->execute([$endpoint]);
}

/* Get all subscriptions. */
function webpush_get_subscriptions()
{
    $db = db_get_connection();
    return $db->query('SELECT * FROM push_subscriptions')->fetchAll(PDO::FETCH_ASSOC);
}

/* Get all subscriptions for other users (excluding a given user id). */
function webpush_get_subscriptions_except($userId)
{
    $db = db_get_connection();
    $stmt = $db->prepare('SELECT * FROM push_subscriptions WHERE user_id IS NULL OR user_id != ?');
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* Return the 65-byte uncompressed P-256 point from openssl_pkey_get_details(). */
function webpush_ec_raw_point($detail)
{
    $x = $detail['ec']['x'] ?? null;
    $y = $detail['ec']['y'] ?? null;
    if ($x === null || $y === null) {
        return null;
    }
    // In PHP 8.3 openssl_pkey_get_details()['ec']['x'] and ['y'] are raw 32-byte
    // values; pad to full 32 bytes in case of leading zeros.
    $x = str_pad((string) $x, 32, "\0", STR_PAD_LEFT);
    $y = str_pad((string) $y, 32, "\0", STR_PAD_LEFT);
    return "\x04" . $x . $y;
}

/* URL-safe base64 encode. */
function webpush_b64url($data)
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

/* URL-safe base64 decode. */
function webpush_b64url_decode($data)
{
    return base64_decode(strtr($data, '-_', '+/'));
}

/* Create an ES256 JWT for the VAPID Authorization header. */
function webpush_create_vapid_token($privateKeyPem, $audience, $subject)
{
    $header = webpush_b64url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $now = time();
    $payload = webpush_b64url(json_encode([
        'aud' => $audience,
        'exp' => $now + 12 * 3600,
        'sub' => $subject,
    ]));

    $signingInput = $header . '.' . $payload;

    $priv = openssl_pkey_get_private($privateKeyPem);
    if (!$priv) {
        return null;
    }
    $signature = '';
    if (!openssl_sign($signingInput, $signature, $priv, 'sha256')) {
        return null;
    }

    // openssl_sign on an EC key returns a DER-encoded ECDSA (ES256) signature.
    return $signingInput . '.' . webpush_b64url($signature);
}

/* Minimal ASN.1 DER integer/sequence/length helpers for PEM assembly. */
function webpush_trim_int($bin)
{
    $bin = ltrim((string) $bin, "\0");
    if ($bin === '') {
        $bin = "\0";
    }
    if ((ord($bin[0]) & 0x80) !== 0) {
        $bin = "\0" . $bin;
    }
    return $bin;
}

function webpush_int($bin)
{
    return "\x02" . webpush_len($bin) . $bin;
}

function webpush_seq($bin)
{
    return "\x30" . webpush_len($bin) . $bin;
}

function webpush_len($bin)
{
    $len = strlen($bin);
    if ($len < 128) {
        return chr($len);
    }
    $lenBytes = '';
    while ($len > 0) {
        $lenBytes = chr($len & 0xFF) . $lenBytes;
        $len >>= 8;
    }
    return chr(0x80 | strlen($lenBytes)) . $lenBytes;
}

/* Convert a URL-safe base64 private key into an OpenSSL PEM named curve key. */
function webpush_privkey_to_pem($b64urlPrivate)
{
    $raw = webpush_b64url_decode($b64urlPrivate);
    // SEC1 ECPrivateKey (RFC 5915):
    //   SEQUENCE { INTEGER 1, OCTETSTRING privkey, [0] { OID prime256v1 } }
    $oid = "\x2a\x86\x48\xce\x3d\x03\x01\x07"; // prime256v1
    $param = "\xa0" . webpush_len("\x06\x08$oid") . "\x06\x08$oid";
    $body = webpush_int("\x01")
        . "\x04" . webpush_len($raw) . $raw
        . $param;
    $der = "\x30" . webpush_len($body) . $body;
    $pem = "-----BEGIN EC PRIVATE KEY-----\n"
        . chunk_split(base64_encode($der), 64, "\n")
        . "-----END EC PRIVATE KEY-----\n";
    return $pem;
}

/* Convert a raw P-256 public point to an OpenSSL public key PEM. */
function webpush_pubkey_to_pem($rawPublic /* 65 bytes, uncompressed 0x04 || X || Y */)
{
    if (strlen($rawPublic) !== 65 || $rawPublic[0] !== "\x04") {
        return null;
    }
    // SubjectPublicKeyInfo (RFC 5480) with ecPublicKey + prime256v1 params.
    $ecOid = "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01"; // ecPublicKey
    $paramOid = "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07"; // prime256v1
    $algId = webpush_seq($ecOid . $paramOid);
    $bitStr = "\x03" . webpush_len("\x00" . $rawPublic) . "\x00" . $rawPublic;
    $spki = webpush_seq($algId . $bitStr);

    $pem = "-----BEGIN PUBLIC KEY-----\n"
        . chunk_split(base64_encode($spki), 64, "\n")
        . "-----END PUBLIC KEY-----\n";
    return $pem;
}

/*
 * Send a single push message to one subscription (RFC 8291 aes128gcm).
 * Returns ['success' => bool, 'status' => int].
 */
function webpush_send_to_subscription($sub, $title, $body, $clickUrl)
{
    if (!webpush_configured()) {
        return ['success' => false, 'http_status' => 0];
    }

    $keys = webpush_vapid_keys();
    $privPem = webpush_privkey_to_pem($keys['private']);
    $appPub = webpush_b64url_decode($keys['public']); // 65-byte uncompressed point

    $endpoint = (string) $sub['endpoint'];
    if ($endpoint === '') {
        return ['success' => false, 'http_status' => 0];
    }

    $p256dh = webpush_b64url_decode((string) $sub['p256dh']);
    $auth = webpush_b64url_decode((string) $sub['auth']);

    $audience = parse_url($endpoint, PHP_URL_SCHEME) . '://' . parse_url($endpoint, PHP_URL_HOST);

    // VAPID Authorization header.
    $token = webpush_create_vapid_token($privPem, $audience, 'mailto:support@vomp.ng');
    if ($token === null) {
        return ['success' => false, 'http_status' => 0];
    }
    $cryptoKey = webpush_b64url($appPub);

    // Generate the local ephemeral ECDH keypair (P-256).
    $localCurve = openssl_pkey_new([
        'curve_name' => 'prime256v1',
        'private_key_type' => OPENSSL_KEYTYPE_EC,
    ]);
    if (!$localCurve) {
        return ['success' => false, 'http_status' => 0];
    }
    $detail = openssl_pkey_get_details($localCurve);
    // For EC keys, get_details()['ec']['x'] and ['ec']['y'] hold hex coords.
    $localRawPoint = webpush_ec_raw_point($detail);
    if ($localRawPoint === null) {
        return ['success' => false, 'http_status' => 0];
    }
    $localPubB64 = webpush_b64url($localRawPoint); // 65-byte uncompressed point
    $localPrivPem = openssl_pkey_export_to_pem_internal($localCurve);

    // Build subscriber public key PEM + derive shared secrets.
    $subPubPem = webpush_pubkey_to_pem($p256dh);
    if ($subPubPem === null) {
        return ['success' => false, 'http_status' => 0];
    }
    $subPub = openssl_pkey_get_public($subPubPem);
    if (!$subPub) {
        return ['success' => false, 'http_status' => 0];
    }
    $localPriv = openssl_pkey_get_private($localPrivPem);
    if (!$localPriv) {
        return ['success' => false, 'http_status' => 0];
    }

    $ecdhSecret = openssl_pkey_derive($subPub, $localPriv);
    if ($ecdhSecret === false) {
        return ['success' => false, 'http_status' => 0];
    }

    // Key derivation (RFC 8291 + RFC 8188):
    //   ikm_info  = "WebPush: info\0" || ua_public (65) || as_public (65)
    //   nonce_info= "Content-Encoding: nonce\0" || P-256\0 || ua_public || as_public
    //   PRK       = HKDF-Extract(salt = auth_secret, IKM = ecdh_secret)
    //   IKM       = HKDF-Expand(PRK, ikm_info, 32)
    //   NONCE     = HKDF-Expand(PRK, nonce_info, 12)
    // as_public is the sender's EPHEMERAL key (per RFC 8188/8291), not the VAPID key.
    $ikmInfo = 'WebPush: info' . "\0" . $p256dh . $localRawPoint;
    $nonceInfo = 'Content-Encoding: nonce' . "\0P-256\0" . $p256dh . $localRawPoint;

    $prk = webpush_hkdf_extract($auth, $ecdhSecret);
    $ikm = webpush_hkdf_expand($prk, $ikmInfo, 32);
    $nonce = webpush_hkdf_expand($prk, $nonceInfo, 12);

    if ($ikm === false || $nonce === false) {
        return ['success' => false, 'http_status' => 0];
    }

    // Build the plaintext payload (plain JSON — the service worker parses it).
    $json = json_encode([
        'title' => $title,
        'body' => $body,
        'clickUrl' => $clickUrl,
        'type' => 'oso_ahia',
    ]);
    $plaintext = $json;

    // aes128gcm (RFC 8188) header: salt(16) || rs(4 big-endian) || idlen(1) || id
    $salt = random_bytes(16);
    $rs = 4096;
    $id = $localPubB64; // base64url sender ephemeral public key
    $header = $salt . pack('N', $rs) . chr(strlen($id)) . $id;

    // The AES-GCM nonce is the 12-byte derived value; AAD is the full header.
    $iv = $nonce;
    $ciphertext = '';
    $tag = '';
    if (!openssl_encrypt($plaintext, 'aes-128-gcm', $ikm, OPENSSL_RAW_DATA, $iv, $tag, $header, 16)) {
        return ['success' => false, 'http_status' => 0];
    }

    $ciphertext .= $tag; // GCM tag appended per RFC 8188

    $body = $header . $ciphertext;

    $headers = [
        'TTL: 86400',
        'Urgency: high',
        'Content-Type: application/octet-stream',
        'Content-Encoding: aes128gcm',
        'Encryption: salt=' . webpush_b64url($salt),
        'Crypto-Key: dh=' . $localPubB64 . ';p256ecdsa=' . $cryptoKey,
        'Authorization: vapid t=' . $token . ', k=' . $cryptoKey,
    ];

    $options = [
        'http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $headers) . "\r\n",
            'content' => $body,
            'timeout' => 15,
            'ignore_errors' => true,
        ],
    ];

    $context = stream_context_create($options);
    // file_get_contents returns false on hard failure; we need the status code.
    $result = @file_get_contents($endpoint, false, $context);
    $status = 0;
    if (isset($http_response_header[0]) && preg_match('#HTTP/\S+\s+(\d+)#', $http_response_header[0], $m)) {
        $status = (int) $m[1];
    }

    if ($status >= 200 && $status < 300) {
        return ['success' => true, 'http_status' => $status];
    }

    if ($status === 404 || $status === 410 || $status === 403) {
        webpush_delete_subscription($endpoint);
    }

    return ['success' => false, 'http_status' => $status];
}

/* HKDF-Extract: PRK = HMAC-SHA256(salt, IKM). */
function webpush_hkdf_extract($salt, $ikm)
{
    return hash_hmac('sha256', $ikm, $salt, true);
}

/* HKDF-Expand (RFC 5869): T(n) = HMAC-SHA256(PRK, T(n-1) || info || n). */
function webpush_hkdf_expand($prk, $info, $length)
{
    if ($length > 255 * 32) {
        return false;
    }
    $t = '';
    $block = '';
    $n = 1;
    while (strlen($t) < $length) {
        $block = hash_hmac('sha256', $block . $info . chr($n), $prk, true);
        $t .= $block;
        $n++;
    }
    return substr($t, 0, $length);
}

/* Export an openssl_pkey EC handle to a PEM string. */
function openssl_pkey_export_to_pem_internal($pkey)
{
    $out = '';
    openssl_pkey_export($pkey, $out);
    return $out;
}

/*
 * Send a notification to all subscribed users except one (the poster).
 * Returns count of successfully delivered messages.
 */
function webpush_notify_all_except($exceptUserId, $title, $body, $clickUrl)
{
    $subs = webpush_get_subscriptions_except($exceptUserId);
    $sent = 0;
    foreach ($subs as $sub) {
        $res = webpush_send_to_subscription($sub, $title, $body, $clickUrl);
        if ($res['success']) {
            $sent++;
        }
    }
    return $sent;
}
