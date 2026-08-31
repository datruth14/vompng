<?php

require_once __DIR__ . '/../backend/Database.php';
require_once __DIR__ . '/../backend/Auth.php';
require_once __DIR__ . '/../backend/OsoAhia.php';

header('Content-Type: application/json');

// Public feed endpoint used by the frontend live polling loop.
// Returns any posts created after the `since` timestamp.

$since = isset($_GET['since']) ? trim($_GET['since']) : '';
$since = $since === '' ? date('Y-m-d H:i:s', strtotime('-1 hour')) : $since;

// Validate the since format loosely to avoid malformed SQL.
if (!preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}/', $since)) {
    $since = date('Y-m-d H:i:s', strtotime('-1 hour'));
}

$user = auth_get_current_user();
$excludeUserId = $user ? $user['id'] : null;

$posts = oso_ahia_get_posts_since($since, $excludeUserId);
$posts = oso_ahia_with_authors($posts);

echo json_encode([
    'success' => true,
    'since' => date('Y-m-d H:i:s'),
    'posts' => $posts,
]);
