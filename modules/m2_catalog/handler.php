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




// GET: Single product
if ($method === 'GET' && preg_match('#^/products/(\d+)$#', $rest, $matches)) {
    // if is GET      and Checking path shape and get number for item [ --- ]

    $id = (int) $matches[1];        // giv number and conver to integer
    $stmt = $pdo->prepare('SELECT id, category_id, name, price, stock FROM products WHERE id = ?');
           //reade SQL requset        
    $stmt->execute([$id]);  // do by id 

    $product = $stmt->fetch();      //giv one line from databes



    if ($product === false) {       //if not have the item
    send_error(404, 'NOT_FOUND');   //send not find 404
}

send_json(200, $product);           //send item data by "JOSN" format

}



// GET: All categories
if ($method === 'GET' && $rest === '/categories') {     //if is GET //user need sow the categories (التصنيفات)

    $stmt = $pdo->prepare('SELECT id, name FROM categories ORDER BY id');
    //reade SQL requset    

    $stmt->execute();                        //do requset
    $categories = $stmt->fetchAll();         //giv all categories (التصنيفات)
    send_json(200, ['data' => $categories]);    // send all categories (التصنيفات) by "JOSN" format
}


send_error(404, 'NOT_FOUND'); // return 404 if the requested route is not found


