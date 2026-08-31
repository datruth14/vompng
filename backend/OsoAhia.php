<?php
/*
 * Oso Ahia post helper functions.
 * Oso Ahia (Igbo for "market watch") is a real-time virtual open market place
 * where registered users post items they want to buy or sell, with the price
 * they are willing to pay / sell for. Posts drop straight into the live feed
 * and all registered users are pinged with a notification.
 */

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Auth.php';
require_once __DIR__ . '/Token.php';

/* Cost in Vomp Coins to publish a single Oso Ahia post. */
const OSO_AHIA_POST_COST = 10;

/* The maximum number of posts returned by a single feed poll. */
const OSO_AHIA_POLL_LIMIT = 50;

/* Create a new post. Deducts Vomp Coins from the poster. Returns post row. */
function oso_ahia_create_post($userId, $type, $title, $description, $price, $location, $contactPhone)
{
    $type = $type === 'sell' ? 'sell' : 'buy';

    if (empty($title)) {
        return ['success' => false, 'error' => 'Please provide a short title for your post.'];
    }
    if (mb_strlen($title) > 255) {
        return ['success' => false, 'error' => 'Title too long (max 255 characters).'];
    }

    $price = trim($price) === '' ? null : (float) $price;
    if ($price !== null && $price < 0) {
        return ['success' => false, 'error' => 'Price cannot be negative.'];
    }

    $db = db_get_connection();

    $userStmt = $db->prepare('SELECT name, token_balance FROM users WHERE id = ?');
    $userStmt->execute([$userId]);
    $user = $userStmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        return ['success' => false, 'error' => 'User not found'];
    }

    $balance = (int) $user['token_balance'];
    if ($balance < OSO_AHIA_POST_COST) {
        return [
            'success' => false,
            'error' => 'Insufficient Vomp Coins. You need at least ' . OSO_AHIA_POST_COST . ' Vomp Coins to post.',
            'code' => 'NO_TOKENS',
        ];
    }

    $postId = auth_generate_id();

    $db->beginTransaction();
    try {
        // Deduct the post cost atomically so concurrent posts can't overspend.
        $deduct = $db->prepare('UPDATE users SET token_balance = token_balance - ? WHERE id = ? AND token_balance >= ?');
        $deduct->execute([OSO_AHIA_POST_COST, $userId, OSO_AHIA_POST_COST]);
        if ($deduct->rowCount() === 0) {
            $db->rollBack();
            return ['success' => false, 'error' => 'Insufficient Vomp Coins to post.', 'code' => 'NO_TOKENS'];
        }

        $insert = $db->prepare('
            INSERT INTO oso_ahia_posts (id, user_id, type, title, description, price, location, contact_phone, status, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, \'active\', NOW())
        ');
        $insert->execute([
            $postId,
            $userId,
            $type,
            $title,
            $description,
            $price,
            $location,
            $contactPhone,
        ]);

        // Log the debit against the user's wallet history.
        $log = $db->prepare("INSERT INTO token_transactions (id, user_id, type, amount, description, created_at) VALUES (?, ?, 'debit', ?, ?, NOW())");
        $log->execute([
            auth_generate_id(),
            $userId,
            OSO_AHIA_POST_COST,
            'Oso Ahia post published (' . OSO_AHIA_POST_COST . ' Vomp Coins)',
        ]);

        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        return ['success' => false, 'error' => 'Failed to publish post. Please try again.'];
    }

    $newBalance = $balance - OSO_AHIA_POST_COST;

    // Trigger notifications (push + in-app) for all other users.
    oso_ahia_notify($postId, $userId, $type, $title);

    return [
        'success' => true,
        'post_id' => $postId,
        'token_balance' => $newBalance,
        'message' => 'Your Oso Ahia post is now live!',
    ];
}

/* Fetch the latest active posts (newest first). */
function oso_ahia_get_posts($limit = 100)
{
    $db = db_get_connection();
    $stmt = $db->prepare('SELECT * FROM oso_ahia_posts WHERE status = \'active\' ORDER BY created_at DESC LIMIT ?');
    $stmt->bindValue(1, (int) $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* Fetch posts created after a given timestamp (for the live polling feed). */
function oso_ahia_get_posts_since($since, $excludeUserId = null, $limit = OSO_AHIA_POLL_LIMIT)
{
    $db = db_get_connection();
    $sql = 'SELECT * FROM oso_ahia_posts WHERE status = \'active\' AND created_at > ?';
    $params = [$since];
    if ($excludeUserId !== null) {
        $sql .= ' AND user_id != ?';
        $params[] = $excludeUserId;
    }
    $sql .= ' ORDER BY created_at ASC LIMIT ?';
    $stmt = $db->prepare($sql);
    $stmt->bindValue(1, $params[0]);
    if ($excludeUserId !== null) {
        $stmt->bindValue(2, $params[1]);
        $stmt->bindValue(3, (int) $limit, PDO::PARAM_INT);
    } else {
        $stmt->bindValue(2, (int) $limit, PDO::PARAM_INT);
    }
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/* Get a single post by id. */
function oso_ahia_get_post($postId)
{
    $db = db_get_connection();
    $stmt = $db->prepare('SELECT * FROM oso_ahia_posts WHERE id = ? AND status = \'active\'');
    $stmt->execute([$postId]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

/* Join poster profile info onto post rows. */
function oso_ahia_with_authors($posts)
{
    if (empty($posts)) {
        return [];
    }
    $ids = array_unique(array_column($posts, 'user_id'));
    $db = db_get_connection();
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $db->prepare("SELECT id, name, phone FROM users WHERE id IN ($placeholders)");
    $stmt->execute(array_values($ids));
    $users = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $u) {
        $users[$u['id']] = $u;
    }
    foreach ($posts as &$post) {
        $post['author_name'] = $users[$post['user_id']]['name'] ?? 'Vomp User';
        $post['author_phone'] = $users[$post['user_id']]['phone'] ?? ($post['contact_phone'] ?? '');
    }
    unset($post);
    return $posts;
}

/* Count the total number of active posts. */
function oso_ahia_count()
{
    $db = db_get_connection();
    return (int) $db->query("SELECT COUNT(*) FROM oso_ahia_posts WHERE status = 'active'")->fetchColumn();
}

/* Server-side render a single post card (matches the JS renderPost()). */
function oso_ahia_post_card($p)
{
    $isSell = ($p['type'] ?? '') === 'sell';
    $price = !empty($p['price']) ? '₦' . number_format((float) $p['price']) : 'Offer';
    $author = $p['author_name'] ?? 'Vomp User';
    $badge = $isSell
        ? '<span class="px-2 py-0.5 rounded-lg bg-[#ff610a]/20 border border-[#ff610a]/40 text-[#ffb07a] text-[10px] font-black uppercase tracking-wider">Selling</span>'
        : '<span class="px-2 py-0.5 rounded-lg bg-emerald-500/20 border border-emerald-500/40 text-emerald-300 text-[10px] font-black uppercase tracking-wider">Buying</span>';

    $desc = !empty($p['description'])
        ? '<p class="text-sm text-gray-400 mb-2">' . htmlspecialchars($p['description']) . '</p>'
        : '';

    $meta = [];
    if (!empty($p['location'])) {
        $meta[] = htmlspecialchars($p['location']);
    }
    $meta[] = 'By ' . htmlspecialchars($author);
    $metaHtml = implode('<span class="text-gray-600">·</span>', $meta);

    $chat = '';
    if (!empty($p['contact_phone'])) {
        $digits = preg_replace('/\D+/', '', (string) $p['contact_phone']);
        $chat = '<a href="https://wa.me/' . $digits . '" target="_blank" class="inline-block mt-2 px-3 py-1.5 rounded-lg bg-[#25D366]/15 border border-[#25D366]/30 text-[#4ade80] text-xs font-black hover:bg-[#25D366]/25 transition-all">Chat</a>';
    }

    return
        '<div data-post-id="' . htmlspecialchars($p['id']) . '" class="glass-morphism rounded-2xl border border-white/10 p-4 md:p-5 animate__animated animate__fadeInUp flex items-start gap-3">'
        . '<div class="w-10 h-10 rounded-xl flex items-center justify-center font-black flex-shrink-0 ' . ($isSell ? 'oa-sell' : 'oa-buy') . '">'
        . strtoupper(mb_substr($author, 0, 1))
        . '</div>'
        . '<div class="flex-1 min-w-0">'
        . '<div class="flex items-center gap-2 mb-1 flex-wrap">' . $badge
        . '<span class="font-black text-white text-sm md:text-base">' . htmlspecialchars($p['title']) . '</span>'
        . '</div>'
        . $desc
        . '<div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 mt-1">' . $metaHtml . '</div>'
        . '</div>'
        . '<div class="text-right flex-shrink-0">'
        . '<p class="text-base md:text-lg font-black text-white">' . $price . '</p>'
        . $chat
        . '</div>'
        . '</div>';
}


/* Send push notifications + record that a post is live so in-app polls can pick it up. */
function oso_ahia_notify($postId, $posterUserId, $type, $title)
{
    require_once __DIR__ . '/WebPush.php';
    $verb = $type === 'sell' ? 'selling' : 'looking to buy';
    $title = mb_substr($title, 0, 90);
    webpush_notify_all_except(
        $posterUserId,
        'New Oso Ahia Post',
        "Someone is {$verb}: {$title}",
        '/?focus=oso-ahia'
    );
}
