<?php

require_once __DIR__ . '/../backend/Database.php';
require_once __DIR__ . '/../backend/Auth.php';
require_once __DIR__ . '/../backend/WebPush.php';

header('Content-Type: application/json');

$method = $_SERVER['REQUEST_METHOD'];
$endpoint = $_GET['endpoint'] ?? '';

// Unsubscribe (deleting a subscription endpoint) is allowed without auth.
if ($method === 'DELETE' || ($method === 'POST' && ($_GET['action'] ?? '') === 'remove')) {
    webpush_delete_subscription($endpoint);
    echo json_encode(['success' => true]);
    exit;
}

$currentUser = auth_get_current_user();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid subscription payload']);
    exit;
}

if (empty($data['endpoint']) || empty($data['keys']['p256dh']) || empty($data['keys']['auth'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'endpoint, p256dh and auth are required']);
    exit;
}

$ok = webpush_save_subscription(
    $currentUser['id'],
    $data['endpoint'],
    $data['keys']['p256dh'],
    $data['keys']['auth'],
    $_SERVER['HTTP_USER_AGENT'] ?? ''
);

echo json_encode(['success' => $ok, 'configured' => webpush_configured()]);
