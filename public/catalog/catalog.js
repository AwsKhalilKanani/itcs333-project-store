
'use strict';

async function loadCatalogProducts() {

    hideBanner();

    const response = await apiFetch('/api/catalog/products');

    if (!response) {
        return;
    }

    if (!response.ok) {
        showBanner('Unable to load products.');
        return;
    }

    const body = await response.json();

    const products = body.data;

    const list = document.getElementById('product-list');

    list.innerHTML = products.map((product) => `
        <div class="card">
            <h3>${escapeHtml(product.name)}</h3>
            <p>Price: $${Number(product.price).toFixed(2)}</p>
            <p>Stock: ${product.stock}</p>
        </div>
    `).join('');
}

document.addEventListener('DOMContentLoaded', loadCatalogProducts);
