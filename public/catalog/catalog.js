async function loadCatalogProducts() {  //function can wait Server response.

    hideBanner();// Hide the old error message

    const search = document.getElementById('search').value;     //giv world search by 
    const category = document.getElementById('category').value; //giv category_NO search by 

    const params = new URLSearchParams();       //Create a متغير to hby reday link connect

    if (search !== '') {           //cheeck not empty
        params.set('q', search);    //add world search to link
    }

    if (category !== '') {      //must seelect category
        params.set('category_id', category);    // add number of category to link
    }

    const response = await apiFetch('/api/catalog/products?' + params.toString());   //storage Server response.

                    //send reqest by dr. function

                    


    if (!response) {        //if not have response -->stop
        return;
    }

    if (!response.ok) {         //if response not == ok checck why
        showBanner('Unable to load products.'); //show why fail
        return;
    }

    const body = await response.json();   //Converting JSON to JS data.
    const products = body.data;             //git data (items)
    const list = document.getElementById('product-list');       //go to item by id

 
    //  `    السماح بكتابة نص HTML على عدة أسطر واستخدام المتغيرات داخله.
    //go for each item and mack card  2//escapeHtml show item name by safe way   // product.name --> item name ,price ,....
    //innerHTML--> for chang item in html 
    list.innerHTML = products.map(product => `<div class="card">
            <h3>${escapeHtml(product.name)}</h3>    
            <p>Price: $${product.price}</p>
            <p>Stock: ${product.stock}</p> 
            <button type="button" onclick="loadProductDetails(${product.id})">
            View Details</button>
            </div>`).join('');
}//                                               Merge all cards without spaces   .
   


async function loadProductDetails(id) {         //A function  receives the item number.

    hideBanner();// Hide the old error message


    const response = await apiFetch('/api/catalog/products/' + id); //Create a link for the item .

    if (!response) {  //if not have response -->stop
        return;
    }

    if (!response.ok) {              //if response not == ok checck why
        showBanner('Unable to load product details.');      //show why fail
        return;
    }

    const product = await response.json();      //git data for item

    const details = document.getElementById('product-details'); //git to details for items
        //innerHTML--> for chang item in html 
    details.innerHTML = `<h2>Product Details</h2>
        <p>ID: ${product.id}</p>
        <p>Name: ${escapeHtml(product.name)}</p>
        <p>Category ID: ${product.category_id}</p>
        <p>Price: $${product.price}</p>
        <p>Stock: ${product.stock}</p>`;
}




async function loadCatalogCategories() {        //function to retrieve(giv) all categories.
    hideBanner();// Hide the old error message


    const response = await apiFetch('/api/catalog/categories'); //The API link for the categories.


    if (!response) {    //if not have response -->stop
        return;
    }

    if (!response.ok) {         //if response not == ok checck why
        showBanner('Unable to load categories.');   //show why fail
        return;
    }

    const body = await response.json();  //git data for item
    const categories = body.data;   //git the categories for matrix (array)

    const select = document.getElementById('category');// go to Accessing the drop-down menu.
    select.innerHTML = '<option value="">All categories</option>';
    // mode main option in the menu.


    //Adding new content without deleting previous content in html.
    //categories.map --> Go through each(all) category.
    select.innerHTML += categories.map(category => `<option value="${category.id}">
            ${escapeHtml(category.name)}            // id for category and name 
        </option>`).join('');
}




document.addEventListener('DOMContentLoaded', loadCatalogProducts);
// Run the function after the HTML is loaded

    

document.addEventListener('DOMContentLoaded', function () {
            //stop auto show , to no repeate
    document.removeEventListener('DOMContentLoaded', loadProducts);

    //show items if open page 
    loadCatalogProducts();

    //show Categories if open page 
    loadCatalogCategories();

    //arrive to search button                                   //if click call -->
    document.getElementById('search-button').addEventListener('click', loadCatalogProducts);
});