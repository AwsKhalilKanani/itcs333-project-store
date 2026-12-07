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


function format_product(array $product): array //function for (تنسيق) data
{                       //giv array have ($product) data of item
    return ['id' => (int) $product['id'],'category_id' => (int) $product['category_id'],
        'name' => (string) $product['name'],'price' => (float) $product['price'],
        'stock' => (int) $product['stock']  ];
        //conver data to int str ....
}




// GET: All products
if ($method === 'GET' && $rest === '/products') {  // if is GET , and user need know all item 


    
    $sql = 'SELECT id, category_id, name, price, stock FROM products WHERE 1=1';
    //storage SQL requset in sql                                          //true
    $args = [];     //Create the empty array 

    if (isset($_GET['category_id'])&& is_string($_GET['category_id'])&& ctype_digit($_GET['category_id'])&& (int) $_GET['category_id'] > 0) {
    //cheeck if have category_id(رثم التصنيف) in the link   //cheeck is string not array    //cheeck the category_id is number only  //number >0

    $sql .= ' AND category_id = ?'; // add ner rule for SQL requset and select itme for this category
    $args[] = (int) $_GET['category_id'];   //conver to integer  // add number of category to old arry
}


        //if Search word in link        //and is string    //and not empty
    if (isset($_GET['q']) && is_string($_GET['q']) && $_GET['q'] !== '') {

        $sql .= ' AND name LIKE ?';         //add new text to the SQL    // Search the word have this word
        $args[] = '%' . $_GET['q'] . '%';   //add word find to array    
    }               //bofer          //after

    $sql .= ' ORDER BY id'; //order 

    $stmt = $pdo->prepare($sql); //reade(تجهيز) SQL requset 
    $stmt->execute($args);         //do sql by array in the array
    


    $products = $stmt->fetchAll();  //giv all output and save in products

    $products = array_map('format_product', $products); //call funcion for change to int str .....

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

send_json(200, format_product($product));          //send one item data by "JOSN" format
                                                    //if have one item 

}



// GET: All categories
if ($method === 'GET' && $rest === '/categories') {     //if is GET //user need sow the categories (التصنيفات)

    $stmt = $pdo->prepare('SELECT id, name FROM categories ORDER BY id');
    //reade SQL requset    

    $stmt->execute();                        //do requset
    $categories = $stmt->fetchAll();         //giv all categories (التصنيفات)

    foreach ($categories as &$category) {   //go to (move) all category  //go to categories and edit
    $category['id'] = (int) $category['id'];$category['name'] = (string) $category['name'];
    //cange int str .....                                                 
        }

unset($category);   //romeve set mack (un-mark)

    send_json(200, ['data' => $categories]);    // send all categories (التصنيفات) by "JOSN" format
}


send_error(404, 'NOT_FOUND'); // return 404 if the requested route is not found


