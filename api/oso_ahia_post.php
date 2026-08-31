<?php

require_once __DIR__ . '/../backend/Database.php';
require_once __DIR__ . '/../backend/Auth.php';
require_once __DIR__ . '/../backend/OsoAhia.php';

header('Content-Type: application/json');

$currentUser = auth_get_current_user();
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Not authenticated']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$data = json_decode(file_get_contents('php://input'), true);
if (!$data) {
    $data = $_POST;
}

$type = isset($data['type']) ? strtolower(trim($data['type'])) : '';
$title = isset($data['title']) ? trim($data['title']) : '';
$description = isset($data['description']) ? trim($data['description']) : '';
$price = isset($data['price']) ? trim($data['price']) : '';
$location = isset($data['location']) ? trim($data['location']) : '';
$contactPhone = isset($data['contact_phone']) ? trim($data['contact_phone']) : '';

$result = oso_ahia_create_post(
    $currentUser['id'],
    $type,
    $title,
    $description,
    $price,
    $location,
    $contactPhone
);

if (!$result['success']) {
    $status = ($result['code'] ?? '') === 'NO_TOKENS' ? 400 : 422;
    http_response_code($status);
    echo json_encode($result);
    exit;
}

echo json_encode($result);
