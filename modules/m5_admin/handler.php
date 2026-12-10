<?php
declare(strict_types=1);

/**
 * Module: m5_admin (Admin product management and sales report)
 * Author: Alhasan Ali Abdulla (202403582)
 *
 * Endpoints (contracts/admin.md), admin users only:
 *   POST /api/admin/products, PUT /api/admin/products/{id},
 *   DELETE /api/admin/products/{id}, GET /api/admin/reports/sales
 *
 * Tables written: products (through these endpoints) and admin_log.
 * Tables only read: users (is_admin), categories (validation), v_sales (report).
 */

// Never let PHP warnings/notices leak into the JSON body.
ini_set('display_errors', '0');

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/**
 * Return the logged-in admin's id.
 * Not logged in -> 401 AUTH_REQUIRED. Logged in but not admin -> 403 FORBIDDEN.
 */
function m5_require_admin(PDO $pdo): int
{
    if (empty($_SESSION['user_id'])) {
        send_error(401, 'AUTH_REQUIRED');
    }
    $userId = (int) $_SESSION['user_id'];

    $stmt = $pdo->prepare('SELECT is_admin FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    $user = $stmt->fetch();
    if (!$user || (int) $user['is_admin'] !== 1) {
        send_error(403, 'FORBIDDEN');
    }
    return $userId;
}

/**
 * Turn a JSON value into a non-negative integer, or null if it is not one.
 * Accepts ints (5) and digit-only strings ("5"); rejects 1.5, true, -1, "abc".
 */
function m5_non_negative_int($value): ?int
{
    if (is_int($value)) {
        return $value >= 0 ? $value : null;
    }
    if (is_string($value) && ctype_digit($value)) {
        return (int) $value;
    }
    return null;
}

/** Product row in the contract shape: { id, category_id, name, price, stock }. */
function m5_format_product(array $row): array
{
    return [
        'id'          => (int) $row['id'],
        'category_id' => (int) $row['category_id'],
        'name'        => (string) $row['name'],
        'price'       => round((float) $row['price'], 2),
        'stock'       => (int) $row['stock'],
    ];
}

/** Load one product by id, or null if it does not exist. */
function m5_find_product(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Validate product input. Returns [cleanData, fieldErrors].
 * If fieldErrors is not empty, the caller replies 422 VALIDATION.
 *
 * Rules: name non-empty string (max 100 chars, the column size);
 * price a number >= 0 (stored rounded to 2dp); stock an integer >= 0;
 * category_id a positive integer of a category that exists.
 */
function m5_validate_product(PDO $pdo, array $input): array
{
    $fields = [];
    $clean = [];

    // name
    $name = $input['name'] ?? null;
    if (!is_string($name) || trim($name) === '') {
        $fields['name'] = 'required';
    } elseif (strlen(trim($name)) > 100) {
        $fields['name'] = 'must be at most 100 characters';
    } else {
        $clean['name'] = trim($name);
    }

    // price (bools are rejected because is_numeric(true) is false)
    $price = $input['price'] ?? null;
    if ($price === null) {
        $fields['price'] = 'required';
    } elseif (!is_numeric($price) || !is_finite((float) $price) || (float) $price < 0) {
        $fields['price'] = 'must be a number >= 0';
    } else {
        $clean['price'] = round((float) $price, 2);
    }

    // stock
    $stock = m5_non_negative_int($input['stock'] ?? null);
    if ($stock === null) {
        $fields['stock'] = 'must be an integer >= 0';
    } else {
        $clean['stock'] = $stock;
    }

    // category_id: must be a positive integer AND an existing category
    $categoryId = m5_non_negative_int($input['category_id'] ?? null);
    if (!array_key_exists('category_id', $input) || $input['category_id'] === null) {
        $fields['category_id'] = 'required';
    } elseif ($categoryId === null || $categoryId === 0) {
        $fields['category_id'] = 'must be a positive integer';
    } else {
        $stmt = $pdo->prepare('SELECT id FROM categories WHERE id = ?');
        $stmt->execute([$categoryId]);
        if (!$stmt->fetch()) {
            $fields['category_id'] = 'category does not exist';
        } else {
            $clean['category_id'] = $categoryId;
        }
    }

    return [$clean, $fields];
}

/** Record an admin action in admin_log (admin_id, action, created_at in UTC ISO-8601). */
function m5_log_action(PDO $pdo, int $adminId, string $action): void
{
    db_insert_and_get_id($pdo, 'admin_log', [
        'admin_id'   => $adminId,
        'action'     => $action,
        'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
    ]);
}

/* ------------------------------------------------------------------ */
/* Endpoint handlers                                                   */
/* ------------------------------------------------------------------ */

/** POST /api/admin/products: create a product (stock defaults to 0 if omitted). */
function m5_create_product(PDO $pdo): void
{
    $adminId = m5_require_admin($pdo);

    $input = json_body();
    if (!array_key_exists('stock', $input)) {
        $input['stock'] = 0;
    }
    [$data, $fields] = m5_validate_product($pdo, $input);
    if ($fields) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    // Insert the product and its log row together: both succeed or neither does.
    $pdo->beginTransaction();
    $id = db_insert_and_get_id($pdo, 'products', [
        'category_id' => $data['category_id'],
        'name'        => $data['name'],
        'price'       => $data['price'],
        'stock'       => $data['stock'],
    ]);
    m5_log_action($pdo, $adminId, 'create product ' . $id);
    $pdo->commit();

    send_json(201, m5_format_product(['id' => $id] + $data));
}

/**
 * PUT /api/admin/products/{id}: update a product.
 * Fields left out of the body keep their current value, then the merged
 * product is validated with the same rules as create.
 */
function m5_update_product(PDO $pdo, int $id): void
{
    $adminId = m5_require_admin($pdo);

    $current = m5_find_product($pdo, $id);
    if ($current === null) {
        send_error(404, 'NOT_FOUND');
    }

    $input = array_merge($current, json_body());
    [$data, $fields] = m5_validate_product($pdo, $input);
    if ($fields) {
        send_error(422, 'VALIDATION', ['fields' => $fields]);
    }

    $pdo->beginTransaction();
    $stmt = $pdo->prepare('UPDATE products SET category_id = ?, name = ?, price = ?, stock = ? WHERE id = ?');
    $stmt->execute([$data['category_id'], $data['name'], $data['price'], $data['stock'], $id]);
    m5_log_action($pdo, $adminId, 'update product ' . $id);
    $pdo->commit();

    send_json(200, m5_format_product(m5_find_product($pdo, $id)));
}

/**
 * DELETE /api/admin/products/{id}: delete a product.
 * If the product is still referenced by cart_items or order_items, the
 * foreign key blocks the delete; we answer 409 PRODUCT_IN_USE instead of
 * crashing (this status is our own choice; the contract does not cover it).
 */
function m5_delete_product(PDO $pdo, int $id): void
{
    $adminId = m5_require_admin($pdo);

    if (m5_find_product($pdo, $id) === null) {
        send_error(404, 'NOT_FOUND');
    }

    try {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$id]);
        m5_log_action($pdo, $adminId, 'delete product ' . $id);
        $pdo->commit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // SQLSTATE class 23 = integrity constraint violation (FK in use):
        // 23000 on SQLite/MySQL, 23503 on PostgreSQL.
        if (strpos((string) $e->getCode(), '23') === 0) {
            send_error(409, 'PRODUCT_IN_USE');
        }
        throw $e; // anything else goes to the router's safety net
    }

    send_json(200, ['deleted' => true]);
}

/** GET /api/admin/reports/sales: all orders from the v_sales view plus total revenue. */
function m5_sales_report(PDO $pdo): void
{
    m5_require_admin($pdo);

    $stmt = $pdo->prepare('SELECT order_id, user_id, total, created_at FROM v_sales ORDER BY order_id');
    $stmt->execute();

    $data = [];
    $revenue = 0.0;
    foreach ($stmt->fetchAll() as $row) {
        $total = round((float) $row['total'], 2);
        $data[] = [
            'order_id'   => (int) $row['order_id'],
            'user_id'    => (int) $row['user_id'],
            'total'      => $total,
            'created_at' => (string) $row['created_at'],
        ];
        $revenue += $total;
    }

    send_json(200, ['data' => $data, 'revenue' => round($revenue, 2)]);
}

/* ------------------------------------------------------------------ */
/* Router                                                              */
/* ------------------------------------------------------------------ */

$m5Rest = $GLOBALS['__route']['rest'] ?? '';
$m5Method = http_method();
$m5Pdo = null;

try {
    $m5Pdo = db();

    if ($m5Rest === '/products' && $m5Method === 'POST') {
        m5_create_product($m5Pdo);
    }
    if (preg_match('#^/products/(\d+)$#', $m5Rest, $m5Match)) {
        $m5Id = param_id($m5Match[1]);
        if ($m5Id !== null && $m5Method === 'PUT') {
            m5_update_product($m5Pdo, $m5Id);
        }
        if ($m5Id !== null && $m5Method === 'DELETE') {
            m5_delete_product($m5Pdo, $m5Id);
        }
    }
    if ($m5Rest === '/reports/sales' && $m5Method === 'GET') {
        m5_sales_report($m5Pdo);
    }

    // Anything not matched above (unknown path or method).
    send_error(404, 'NOT_FOUND');
} catch (Throwable $e) {
    // Last-resort safety net: undo half-done writes and still answer in JSON.
    if ($m5Pdo instanceof PDO && $m5Pdo->inTransaction()) {
        $m5Pdo->rollBack();
    }
    error_log('m5_admin: ' . $e->getMessage());
    send_error(500, 'SERVER_ERROR');
}
