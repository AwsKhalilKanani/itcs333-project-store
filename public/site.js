// Shared helpers for the cart, orders and admin pages.
// Load this after app.js, which provides apiFetch, showBanner and escapeHtml.

'use strict';

// Short name for document.getElementById.
function byId(id) {
  return document.getElementById(id);
}

// Call the JSON API. Returns { status, data }, or null if the module is
// unavailable (apiFetch has already shown the error banner in that case).
async function callApi(method, path, body) {
  const options = { method: method };
  if (body !== undefined) {
    options.headers = { 'Content-Type': 'application/json' };
    options.body = JSON.stringify(body);
  }

  const response = await apiFetch(path, options);
  if (!response) return null;

  try {
    return { status: response.status, data: await response.json() };
  } catch (error) {
    showBanner('The server sent an unexpected reply. Please try again.');
    return null;
  }
}

// Format a number as a price: 7 becomes $7.00.
function formatMoney(amount) {
  return '$' + Number(amount).toFixed(2);
}

// Format an API timestamp in the visitor's own time zone.
function formatDate(timestamp) {
  return new Date(timestamp).toLocaleString([], { dateStyle: 'medium', timeStyle: 'short' });
}

// Show a success message, or an error message if isError is true.
function showMessage(text, isError) {
  const message = byId('message');
  message.textContent = text;
  message.classList.toggle('error', isError === true);
  message.hidden = false;
  message.scrollIntoView({ block: 'nearest' }); // in case the user has scrolled down
}

function hideMessage() {
  byId('message').hidden = true;
}

// Find out who is logged in and update the header to match.
// Returns the user, or null if nobody is logged in.
async function loadUser() {
  const result = await callApi('GET', '/api/auth/me');
  if (!result) return null;

  const user = result.status === 200 ? result.data : null;
  byId('login-link').hidden = user !== null;
  byId('logout-button').hidden = user === null;
  byId('login-needed').hidden = user !== null;
  if (user) {
    byId('username').textContent = user.username;
    byId('admin-link').hidden = user.is_admin !== 1;
  }
  return user;
}

// Load every product from the catalog, stored by id for quick lookup.
// If the catalog is down this is empty and pages fall back to "Product #id".
async function loadProductMap() {
  const products = new Map();
  const result = await callApi('GET', '/api/catalog/products');
  if (result && result.status === 200) {
    result.data.data.forEach((product) => products.set(product.id, product));
  }
  return products;
}

function productName(products, id) {
  const product = products.get(id);
  return product ? product.name : 'Product #' + id;
}

byId('logout-button').addEventListener('click', async () => {
  const result = await callApi('POST', '/api/auth/logout');
  if (result) window.location.href = '/auth/login.html';
});
