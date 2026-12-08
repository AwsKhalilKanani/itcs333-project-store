<?php
declare(strict_types=1);

$rest = $GLOBALS['__route']['rest'] ?? '';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$pdo     = db();
$method  = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '';

$route = trim((string)$rest, '/');
if ($route === '' && preg_match('#/api/orders(?:/(.*))?$#', $uriPath, $m)) {
    $route = trim($m[1] ?? '', '/');
}

if (empty($_SESSION['user_id'])) {
    send_error(401, 'AUTH_REQUIRED', ['message' => 'Authentication required']);
}

$userId  = (int)$_SESSION['user_id'];
$isAdmin = !empty($_SESSION['is_admin']);

$insertAndGetId = static function (PDO $dbConn, string $sql, array $params): int {
    if (function_exists('db_insert_and_get_id')) {
        return (int)db_insert_and_get_id($dbConn, $sql, $params);
    }
    $stmt = $dbConn->prepare($sql);
    $stmt->execute($params);
    return (int)$dbConn->lastInsertId();
};

$loadOrder = static function (int $orderId) use ($pdo): ?array {
    $stmt = $pdo->prepare(
        'SELECT id, user_id, total, created_at FROM orders WHERE id = ?'
    );
    $stmt->execute([$orderId]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$order) {
        return null;
    }

    $itemStmt = $pdo->prepare(
        'SELECT product_id, qty, unit_price FROM order_items WHERE order_id = ? ORDER BY id ASC'
    );
    $itemStmt->execute([$orderId]);
    $rawItems = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

    $items = [];
    foreach ($rawItems as $item) {
        $items[] = [
            'product_id' => (int)$item['product_id'],
            'qty'        => (int)$item['qty'],
            'unit_price' => (float)$item['unit_price'],
        ];
    }

    return [
        'id'         => (int)$order['id'],
        'user_id'    => (int)$order['user_id'],
        'total'      => (float)$order['total'],
        'created_at' => (string)$order['created_at'],
        'items'      => $items,
    ];
};

// POST /api/orders -> checkout current user's cart
if ($route === '' && $method === 'POST') {
    $cartStmt = $pdo->prepare(
        'SELECT ci.id, ci.product_id, ci.qty, p.price, p.stock
         FROM cart_items ci
         JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = ?
         ORDER BY ci.id ASC'
    );
    $cartStmt->execute([$userId]);
    $cartRows = $cartStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($cartRows)) {
        send_error(400, 'CART_EMPTY', ['message' => 'Cart is empty']);
    }

    $total = 0.0;
    foreach ($cartRows as $row) {
        $qty   = (int)$row['qty'];
        $stock = (int)$row['stock'];
        $price = (float)$row['price'];

        if ($qty < 1) {
            send_error(422, 'VALIDATION', ['qty' => 'Quantity must be at least 1']);
        }
        if ($stock < $qty) {
            send_error(409, 'INSUFFICIENT_STOCK', [
                'product_id' => (int)$row['product_id'],
                'available'  => $stock,
                'requested'  => $qty,
            ]);
        }

        $total = round($total + ($qty * $price), 2);
    }

    $pdo->beginTransaction();
    try {
        $createdAt = gmdate('Y-m-d\TH:i:s\Z');
        $orderId   = $insertAndGetId(
            $pdo,
            'INSERT INTO orders (user_id, total, created_at) VALUES (?, ?, ?)',
            [$userId, $total, $createdAt]
        );

        $decStockStmt = $pdo->prepare(
            'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?'
        );
        $insItemStmt = $pdo->prepare(
            'INSERT INTO order_items (order_id, product_id, qty, unit_price) VALUES (?, ?, ?, ?)'
        );

        foreach ($cartRows as $row) {
            $productId = (int)$row['product_id'];
            $qty       = (int)$row['qty'];
            $unitPrice = (float)$row['price'];

            $decStockStmt->execute([$qty, $productId, $qty]);
            if ($decStockStmt->rowCount() === 0) {
                $pdo->rollBack();
                send_error(409, 'INSUFFICIENT_STOCK', ['product_id' => $productId]);
            }

            $insItemStmt->execute([$orderId, $productId, $qty, $unitPrice]);
        }

        $clearCartStmt = $pdo->prepare('DELETE FROM cart_items WHERE user_id = ?');
        $clearCartStmt->execute([$userId]);

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        send_error(500, 'SERVER_ERROR', ['message' => 'Failed to create order']);
    }

    $createdOrder = $loadOrder($orderId);
    send_json(201, $createdOrder);
}

// GET /api/orders -> list current user's orders
if ($route === '' && $method === 'GET') {
    $stmt = $pdo->prepare('SELECT id FROM orders WHERE user_id = ? ORDER BY id DESC');
    $stmt->execute([$userId]);
    $orderIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    $orders = [];
    foreach ($orderIds as $oid) {
        $order = $loadOrder((int)$oid);
        if ($order !== null) {
            $orders[] = $order;
        }
    }

    send_json(200, ['data' => $orders]);
}

// GET /api/orders/{id} -> get single order detail
if (preg_match('/^(\d+)$/', $route, $matches) && $method === 'GET') {
    $orderId = (int)$matches[1];
    $order   = $loadOrder($orderId);

    if ($order === null) {
        send_error(404, 'NOT_FOUND', ['message' => 'Order not found']);
    }

    if ($order['user_id'] !== $userId && !$isAdmin) {
        send_error(403, 'FORBIDDEN', ['message' => 'Access denied']);
    }

    send_json(200, ['data' => $order]);
}

send_error(404, 'NOT_FOUND', ['module' => 'm4_orders', 'rest' => $rest]);
