// Admin page: add, edit and delete products, and read the sales report.
// Hiding this page from other users is only for convenience. The real check
// is in the m5_admin handler, which answers 403 to anyone who is not an admin.

'use strict';

const formFields = ['name', 'category_id', 'price', 'stock'];

let products = new Map();   // products by id
let categories = new Map(); // category names by id
let editingId = null;       // id of the product being edited, or null when adding

// ---------- Products ----------

async function loadCategories() {
  const result = await callApi('GET', '/api/catalog/categories');
  if (!result || result.status !== 200) return;

  result.data.data.forEach((category) => categories.set(category.id, category.name));
  byId('category_id').innerHTML = result.data.data.map((category) =>
    `<option value="${category.id}">${escapeHtml(category.name)}</option>`
  ).join('');
}

async function loadProductTable() {
  products = await loadProductMap();
  byId('product-rows').innerHTML = [...products.values()].map((product) => {
    const name = escapeHtml(product.name);
    return `
      <tr>
        <td>${name}</td>
        <td>${escapeHtml(categories.get(product.category_id) || '#' + product.category_id)}</td>
        <td class="number">${formatMoney(product.price)}</td>
        <td class="number">${product.stock}</td>
        <td class="actions">
          <button class="plain small" type="button" data-action="edit" data-id="${product.id}"
            aria-label="Edit ${name}">Edit</button>
          <button class="danger small" type="button" data-action="delete" data-id="${product.id}"
            aria-label="Delete ${name}">Delete</button>
        </td>
      </tr>`;
  }).join('');
}

byId('product-rows').addEventListener('click', (event) => {
  const button = event.target.closest('button');
  if (!button) return;

  const product = products.get(Number(button.dataset.id));
  if (button.dataset.action === 'edit') {
    startEditing(product);
  } else {
    deleteProduct(product);
  }
});

async function deleteProduct(product) {
  if (!window.confirm(`Delete ${product.name}?`)) return;
  hideMessage();

  const result = await callApi('DELETE', '/api/admin/products/' + product.id);
  if (!result) return;

  if (result.status === 200) {
    showMessage(product.name + ' deleted.');
    if (editingId === product.id) resetForm();
  } else if (result.status === 409) {
    showMessage(`${product.name} is in a cart or an order, so it can't be deleted.`, true);
  } else {
    showMessage(product.name + ' could not be deleted.', true);
  }
  await loadProductTable();
}

// ---------- Add and edit form ----------

function startEditing(product) {
  resetForm();
  hideMessage();
  editingId = product.id;
  formFields.forEach((field) => { byId(field).value = product[field]; });
  byId('form-title').textContent = 'Edit ' + product.name;
  byId('save-button').textContent = 'Save changes';
  byId('cancel-button').hidden = false;
  byId('name').focus();
}

function resetForm() {
  editingId = null;
  byId('product-form').reset();
  showFieldErrors({});
  byId('form-title').textContent = 'Add a product';
  byId('save-button').textContent = 'Add product';
  byId('cancel-button').hidden = true;
}

// Put each message from a 422 reply under its own input.
function showFieldErrors(errors) {
  formFields.forEach((field) => { byId(field + '-error').textContent = errors[field] || ''; });
}

// An empty number box is sent as null so the server reports it as missing.
function numberOrNull(id) {
  const value = byId(id).value;
  return value === '' ? null : Number(value);
}

byId('cancel-button').addEventListener('click', resetForm);

byId('product-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  hideMessage();
  showFieldErrors({});

  const input = {
    name: byId('name').value,
    category_id: numberOrNull('category_id'),
    price: numberOrNull('price'),
    stock: numberOrNull('stock')
  };

  byId('save-button').disabled = true;
  const result = editingId === null
    ? await callApi('POST', '/api/admin/products', input)
    : await callApi('PUT', '/api/admin/products/' + editingId, input);
  byId('save-button').disabled = false;
  if (!result) return;

  if (result.status === 422) {
    showFieldErrors(result.data.fields);
  } else if (result.status === 200 || result.status === 201) {
    showMessage(result.data.name + ' saved.');
    resetForm();
    await loadProductTable();
  } else {
    showMessage('The product could not be saved.', true);
  }
});

// ---------- Sales report ----------

async function loadSales() {
  const result = await callApi('GET', '/api/admin/reports/sales');
  if (!result) return;
  if (result.status !== 200) {
    showMessage('The sales report could not be loaded.', true);
    return;
  }

  const sales = result.data.data;
  byId('no-sales').hidden = sales.length > 0;
  byId('sales').hidden = sales.length === 0;
  byId('sales-rows').innerHTML = sales.map((sale) => `
    <tr>
      <td>#${sale.order_id}</td>
      <td>${sale.user_id}</td>
      <td>${escapeHtml(formatDate(sale.created_at))}</td>
      <td class="number">${formatMoney(sale.total)}</td>
    </tr>`).join('');
  byId('revenue').textContent = formatMoney(result.data.revenue);
}

// ---------- Start ----------

async function startAdminPage() {
  const user = await loadUser();
  if (!user) return;
  if (user.is_admin !== 1) {
    byId('not-admin').hidden = false;
    return;
  }

  await loadCategories();
  await loadProductTable();
  await loadSales();
  byId('content').hidden = false;
}

startAdminPage();
