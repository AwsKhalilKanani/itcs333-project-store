<?php
declare(strict_types=1);

/**
 * ITCS333 Project starter — m2_catalog handler (module under construction).
 * Implement the endpoints in contracts/ for your module.
 * The routing context is in $GLOBALS['__route'] ('area', 'rest', 'uri').
 * Use db() from src/db.php and the helpers in src/http.php.
 */

$rest = $GLOBALS['__route']['rest'] ?? '';  //to know path 

$method = http_method();                    //to know is GET or POST ?
$pdo = db();                                //to connect whit databas


// GET: All products
if ($method === 'GET' && $rest === '/products') {  // if is GET , and user need know all item 

    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products ORDER BY id');
    // تجهيز SQL requset  // columns we whant sow from databas   // data in table products  //order
    $stmt->execute();               //do SQL requset
    $products = $stmt->fetchAll();  //giv all output and save in products

    send_json(200, ['data' => $products]);      // send all item in "JOSN" foramt whit code 200 

    }

send_error(404, 'NOT_FOUND'); // return 404 if the requested route is not found


