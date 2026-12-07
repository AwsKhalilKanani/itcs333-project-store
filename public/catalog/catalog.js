async function loadCatalogProducts() {  //function can wait Server response.


    const response = await apiFetch('/api/catalog/products'); //storage Server response.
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
            <p>Stock: ${product.stock}</p>  </div>`).join('');
}//                                               Merge all cards without spaces   .
   

document.addEventListener('DOMContentLoaded', loadCatalogProducts);
// Run the function after the HTML is loaded