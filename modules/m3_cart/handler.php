<?php
declare(strict_types=1);

/**
 * Module: m3_cart (Shopping cart)
 * Author: Alhasan Ali Abdulla (202403582)
 *
 * Endpoints (contracts/cart.md), all for the logged-in user's own cart:
 *   GET /api/cart, POST /api/cart, PATCH /api/cart/{id}, DELETE /api/cart/{id}
 *
 * Tables written: cart_items only. products is only read (for the price).
 */

// Never let PHP warnings/notices leak into the JSON body.
ini_set('display_errors', '0');

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/**
 * Return the logged-in user's id, or stop with 401 if nobody is logged in.
 * The session is started by public/api.php and filled in by m1_auth.
 */
function m3_require_user(): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    return (int) $_SESSION['user_id'];
}

/**
 * Turn a JSON value into a positive integer, or null if it is not one.
 * Accepts real ints (2) and digit-only strings ("2"). Rejects 1.5, true,
 * "abc", 0 and negatives.
 */
function m3_positive_int($value): ?int
{
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_string($value) && ctype_digit($value)) {
        $n = (int) $value;
        return $n > 0 ? $n : null;
    }
    return null;
}

/**
 * Build one cart line in the contract shape:
 * { id:int, product_id:int, qty:int, unit_price:number, subtotal:number }
 * unit_price always comes from products.price in the database.
 */
function m3_format_line(int $id, int $productId, int $qty, $price): array
{
    $unit = round((float) $price, 2);
    return [
        'id'         => $id,
        'product_id' => $productId,
        'qty'        => $qty,
        'unit_price' => $unit,
        'subtotal'   => round($unit * $qty, 2),
    ];
}

/**
 * Fetch one cart line (joined with its product price) that belongs to the
 * given user. Returns null when the line does not exist OR belongs to
 * someone else, so other users' lines look exactly like missing ones.
 */
function m3_find_own_line(PDO $pdo, int $lineId, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.id = ? AND c.user_id = ?'
    );
    $stmt->execute([$lineId, $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* ------------------------------------------------------------------ */
/* Endpoint handlers                                                   */
/* ------------------------------------------------------------------ */

/** GET /api/cart: list my cart lines plus the cart total. */
function m3_list_cart(PDO $pdo): void
{
    $userId = m3_require_user();

    $stmt = $pdo->prepare(
        'SELECT c.id, c.product_id, c.qty, p.price
         FROM cart_items c
         JOIN products p ON p.id = c.product_id
         WHERE c.user_id = ?
         ORDER BY c.id'
    );
    $stmt->execute([$userId]);

    $lines = [];
    $total = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $line = m3_format_line((int) $row['id'], (int) $row['product_id'], (int) $row['qty'], $row['price']);
        $lines[] = $line;
        $total += $line['subtotal'];
    }

    send_json(200, ['data' => $lines, 'total' => round($total, 2)]);
}

/** POST /api/cart: add { product_id, qty } as a new line in my cart. */
function m3_add_line(PDO $pdo): void
{
    $userId = m3_require_user();
    $body = json_body();

    // Validate every field first so the client gets all errors at once.
    $productId = m3_positive_int($body['product_id'] ?? null);
    $qty = m3_positive_int($body['qty'] ?? null);
    $fields = [];
    if ($productId === null) {
        $fields['product_id'] = array_key_exists('product_id', $body) ? 'must be a positive integer' : 'required';
    }
    if ($qty === null) {
        $fields['qty'] = 'must be >= 1';
    }
    if ($fields) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    // The product must exist; its price is the unit price (never trust the client).
    $stmt = $pdo->prepare('SELECT id, price FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $product = $stmt->fetch();
    if (!$product) {
        send_error(404, 'PRODUCT_NOT_FOUND');
    }

    $lineId = db_insert_and_get_id($pdo, 'cart_items', [
        'user_id'    => $userId,
        'product_id' => $productId,
        'qty'        => $qty,
    ]);

    send_json(201, m3_format_line($lineId, $productId, $qty, $product['price']));
}

/** PATCH /api/cart/{id}: change the qty of one of my lines. */
function m3_update_line(PDO $pdo, int $lineId): void
{
    $userId = m3_require_user();

    $line = m3_find_own_line($pdo, $lineId, $userId);
    if ($line === null) {
        send_error(404, 'NOT_FOUND');
    }

    $qty = m3_positive_int(json_body()['qty'] ?? null);
    if ($qty === null) {
        send_error(422, 'VALIDATION', ['fields' => ['qty' => 'must be >= 1']]);
    }

    $stmt = $pdo->prepare('UPDATE cart_items SET qty = ? WHERE id = ? AND user_id = ?');
    $stmt->execute([$qty, $lineId, $userId]);

    send_json(200, m3_format_line($lineId, (int) $line['product_id'], $qty, $line['price']));
}

/** DELETE /api/cart/{id}: remove one of my lines. */
function m3_delete_line(PDO $pdo, int $lineId): void
{
    $userId = m3_require_user();

    // The user_id condition means another user's line is simply "not found".
    $stmt = $pdo->prepare('DELETE FROM cart_items WHERE id = ? AND user_id = ?');
    $stmt->execute([$lineId, $userId]);
    if ($stmt->rowCount() === 0) {
        send_error(404, 'NOT_FOUND');
    }

    send_json(200, ['deleted' => true]);
}

/* ------------------------------------------------------------------ */
/* Router                                                              */
/* ------------------------------------------------------------------ */

$m3Rest = $GLOBALS['__route']['rest'] ?? '';
$m3Method = http_method();

try {
    $m3Pdo = db();

    if ($m3Rest === '' || $m3Rest === '/') {
        // Collection: /api/cart
        if ($m3Method === 'GET') {
            m3_list_cart($m3Pdo);
        }
        if ($m3Method === 'POST') {
            m3_add_line($m3Pdo);
        }
    } elseif (preg_match('#^/(\d+)$#', $m3Rest, $m3Match)) {
        // Single line: /api/cart/{id}
        $m3LineId = param_id($m3Match[1]);
        if ($m3LineId !== null && $m3Method === 'PATCH') {
            m3_update_line($m3Pdo, $m3LineId);
        }
        if ($m3LineId !== null && $m3Method === 'DELETE') {
            m3_delete_line($m3Pdo, $m3LineId);
        }
    }

    // Anything not matched above (unknown path or method).
    send_error(404, 'NOT_FOUND');
} catch (Throwable $e) {
    // Last-resort safety net: always answer with JSON, never an HTML error page.
    error_log('m3_cart: ' . $e->getMessage());
    send_error(500, 'SERVER_ERROR');
}
