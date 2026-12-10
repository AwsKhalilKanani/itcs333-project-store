// Cart page: list, add, change quantity, remove, and place an order.

'use strict';

let products = new Map(); // catalog products by id, for names and stock
let cartLines = [];       // the lines currently shown

// ---------- Show the cart ----------

async function loadCart() {
  const result = await callApi('GET', '/api/cart');
  if (!result) return;
  if (result.status !== 200) {
    showMessage('Your cart could not be loaded.', true);
    return;
  }

  cartLines = result.data.data;
  byId('empty').hidden = cartLines.length > 0;
  byId('cart-filled').hidden = cartLines.length === 0;
  byId('cart-lines').innerHTML = cartLines.map(lineRow).join('');
  byId('cart-total').textContent = formatMoney(result.data.total);
}

// Build the table row for one cart line.
function lineRow(line) {
  const name = escapeHtml(productName(products, line.product_id));
  const product = products.get(line.product_id);
  const atStockLimit = product !== undefined && line.qty >= product.stock;

  return `
    <tr>
      <td>${name}</td>
      <td class="number">${formatMoney(line.unit_price)}</td>
      <td>
        <div class="quantity">
          <button class="plain small" type="button" data-action="decrease" data-id="${line.id}"
            aria-label="Decrease quantity of ${name}" ${line.qty <= 1 ? 'disabled' : ''}>-</button>
          <span>${line.qty}</span>
          <button class="plain small" type="button" data-action="increase" data-id="${line.id}"
            aria-label="Increase quantity of ${name}" ${atStockLimit ? 'disabled' : ''}>+</button>
        </div>
      </td>
      <td class="number">${formatMoney(line.subtotal)}</td>
      <td class="actions">
        <button class="danger small" type="button" data-action="remove" data-id="${line.id}"
          aria-label="Remove ${name}">Remove</button>
      </td>
    </tr>`;
}

// Fill the "Add a product" list with everything that is in stock.
function fillProductList() {
  const available = [...products.values()].filter((product) => product.stock > 0);
  byId('add-product').innerHTML = available.map((product) =>
    `<option value="${product.id}">${escapeHtml(product.name)} (${formatMoney(product.price)})</option>`
  ).join('');
}

// ---------- Change the cart ----------

// One listener handles every button in the table, including rows added later.
byId('cart-lines').addEventListener('click', async (event) => {
  const button = event.target.closest('button');
  if (!button) return;

  const line = cartLines.find((item) => item.id === Number(button.dataset.id));
  button.disabled = true; // ignore double clicks until the cart is reloaded
  hideMessage();

  let result;
  if (button.dataset.action === 'remove') {
    result = await callApi('DELETE', '/api/cart/' + line.id);
  } else {
    const change = button.dataset.action === 'increase' ? 1 : -1;
    result = await callApi('PATCH', '/api/cart/' + line.id, { qty: line.qty + change });
  }

  if (result && result.status !== 200) {
    showMessage('Your cart could not be updated.', true);
  }
  await loadCart();
});

byId('add-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  hideMessage();

  const productId = Number(byId('add-product').value);
  const qty = Number(byId('add-qty').value);

  // If the product is already in the cart, raise its quantity
  // instead of adding a second line for the same product.
  const existing = cartLines.find((line) => line.product_id === productId);
  const newQty = existing ? existing.qty + qty : qty;

  const product = products.get(productId);
  if (product && newQty > product.stock) {
    showMessage(`Only ${product.stock} of ${product.name} in stock.`, true);
    return;
  }

  const result = existing
    ? await callApi('PATCH', '/api/cart/' + existing.id, { qty: newQty })
    : await callApi('POST', '/api/cart', { product_id: productId, qty: qty });
  if (!result) return;

  if (result.status === 200 || result.status === 201) {
    showMessage(productName(products, productId) + ' added to your cart.');
    byId('add-qty').value = 1;
  } else {
    showMessage('That product could not be added.', true);
  }
  await loadCart();
});

// ---------- Place the order (handled by the orders module) ----------

byId('order-button').addEventListener('click', async () => {
  const button = byId('order-button');
  button.disabled = true; // never place the same order twice
  hideMessage();

  const result = await callApi('POST', '/api/orders');
  if (result && result.status === 201) {
    showMessage(`Order #${result.data.id} placed. Total: ${formatMoney(result.data.total)}.`);
  } else if (result && result.status === 409) {
    showMessage('Not enough stock of ' + productName(products, result.data.product_id) + '.', true);
  } else if (result) {
    showMessage('Your order could not be placed.', true);
  }

  products = await loadProductMap(); // stock has changed
  fillProductList();
  await loadCart();
  button.disabled = false;
});

// ---------- Start ----------

async function startCartPage() {
  const user = await loadUser();
  if (!user) return;

  products = await loadProductMap();
  fillProductList();
  await loadCart();
  byId('content').hidden = false;
}

startCartPage();
