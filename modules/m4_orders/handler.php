<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$method = http_method();
$pdo = db();

if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED');
}

$userId = (int) $_SESSION['user_id'];

$userStmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
$userStmt->execute([$userId]);
$currentUser = $userStmt->fetch();
if (!$currentUser) {
    send_error(401, 'AUTH_REQUIRED');
}
$isAdmin = !empty($currentUser['is_admin']);

function format_order(PDO $pdo, array $order): array
{
    $orderId = (int) $order['id'];

    $itemStmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price FROM order_items WHERE order_id = ? ORDER BY id'
    );
    $itemStmt->execute([$orderId]);
    $rawItems = $itemStmt->fetchAll();

    $items = [];
    foreach ($rawItems as $item) {
        $items[] = [
            'product_id' => (int) $item['product_id'],
            'qty' => (int) $item['qty'],
            'unit_price' => (float) $item['unit_price'],
        ];
    }

    return [
        'id' => $orderId,
        'user_id' => (int) $order['user_id'],
        'total' => (float) $order['total'],
        'created_at' => (string) $order['created_at'],
        'items' => $items,
    ];
}

// POST /api/orders -> checkout current user's cart
if ($method === 'POST' && ($rest === '' || $rest === '/orders')) {
    $cartStmt = $pdo->prepare(
        'SELECT ci.id, ci.product_id, ci.qty, p.price, p.stock
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = ?
         ORDER BY ci.id'
    );
    $cartStmt->execute([$userId]);
    $cartRows = $cartStmt->fetchAll();

    if (count($cartRows) === 0) {
        send_error(400, 'CART_EMPTY');
    }

    $totalCents = 0;
    foreach ($cartRows as $row) {
        $qty = (int) $row['qty'];
        $stock = (int) $row['stock'];
        $price = (float) $row['price'];

        if ($qty < 1) {
            send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
        }
        if ($stock < $qty) {
            send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => (int) $row['product_id']]);
        }

        $totalCents += (int) round($price * 100) * $qty;
    }

    $total = round($totalCents / 100, 2);

    $pdo->beginTransaction();
    try {
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');
        $orderId = (int) db_insert_and_get_id($pdo, 'orders', [
            'user_id' => $userId,
            'total' => $total,
            'created_at' => $createdAt,
        ]);

        $decStock = $pdo->prepare(
            'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
        );

        foreach ($cartRows as $row) {
            $productId = (int) $row['product_id'];
            $qty = (int) $row['qty'];
            $unitPrice = (float) $row['price'];

            $decStock->execute([$qty, $productId, $qty]);
            if ($decStock->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => $productId]);
            }

            db_insert_and_get_id($pdo, 'order_items', [
                'order_id' => $orderId,
                'product_id' => $productId,
                'qty' => $qty,
                'unit_price' => $unitPrice,
            ]);
        }

        $clearCart = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $clearCart->execute([$userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        send_error(500, 'SERVER_ERROR');
    }

    $orderStmt = $pdo->prepare('SELECT id, user_id, total, created_at FROM orders WHERE id = ?');
    $orderStmt->execute([$orderId]);
    $createdOrder = $orderStmt->fetch();

    send_json(201, format_order($pdo, $createdOrder));
}

// GET /api/orders -> current user's order history
if ($method === 'GET' && ($rest === '' || $rest === '/orders')) {
    $stmt = $pdo->prepare('SELECT id, user_id, total, created_at FROM orders WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([$userId]);
    $rows = $stmt->fetchAll();

    $orders = [];
    foreach ($rows as $row) {
        $orders[] = format_order($pdo, $row);
    }

    send_json(200, ['data' => $orders]);
}

// GET /api/orders/{id} -> single order with items (owner or admin only)
if ($method === 'GET' && preg_match('#^(?:/orders)?/(\d+)$#', $rest, $matches)) {
    $orderId = (int) $matches[1];

    $stmt = $pdo->prepare('SELECT id, user_id, total, created_at FROM orders WHERE id = ?');
    $stmt->execute([$orderId]);
    $order = $stmt->fetch();

    if ($order === false) {
        send_error(404, 'NOT_FOUND');
    }

    if ((int) $order['user_id'] !== $userId && !$isAdmin) {
        send_error(403, 'FORBIDDEN');
    }

    send_json(200, format_order($pdo, $order));
}

send_error(404, 'NOT_FOUND');
