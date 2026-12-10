// Orders page: the user's order history, and the items in one order.

'use strict';

let products = new Map(); // catalog products by id, for their names

async function loadOrders() {
  const result = await callApi('GET', '/api/orders');
  if (!result) return;
  if (result.status !== 200) {
    showMessage('Your orders could not be loaded.', true);
    return;
  }

  const orders = result.data.data;
  byId('empty').hidden = orders.length > 0;
  byId('order-list').hidden = orders.length === 0;
  byId('order-rows').innerHTML = orders.map((order) => `
    <tr>
      <td>#${order.id}</td>
      <td>${escapeHtml(formatDate(order.created_at))}</td>
      <td class="number">${formatMoney(order.total)}</td>
      <td class="actions">
        <button class="plain small" type="button" data-id="${order.id}"
          aria-label="View order ${order.id}">View</button>
      </td>
    </tr>`).join('');
}

async function showOrder(id) {
  hideMessage();
  const result = await callApi('GET', '/api/orders/' + id);
  if (!result) return;
  if (result.status !== 200) {
    showMessage('That order could not be loaded.', true);
    return;
  }

  const order = result.data;
  byId('details-title').textContent = 'Order #' + order.id;
  byId('details-rows').innerHTML = order.items.map((item) => `
    <tr>
      <td>${escapeHtml(productName(products, item.product_id))}</td>
      <td class="number">${formatMoney(item.unit_price)}</td>
      <td class="number">${item.qty}</td>
      <td class="number">${formatMoney(item.unit_price * item.qty)}</td>
    </tr>`).join('');
  byId('details-total').textContent = formatMoney(order.total);
  byId('order-details').hidden = false;
  byId('details-title').focus(); // moves the page to the details
}

byId('order-rows').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (button) showOrder(button.dataset.id);
});

async function startOrdersPage() {
  const user = await loadUser();
  if (!user) return;

  products = await loadProductMap();
  await loadOrders();
  byId('content').hidden = false;
}

startOrdersPage();
