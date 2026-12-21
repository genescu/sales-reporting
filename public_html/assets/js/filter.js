'use strict';

/**
 * Loads the filtered sales from handler.php and shows them in #result-table.
 * Values from the database are written with textContent only (never innerHTML),
 * so data such as "<img onerror=...>" is shown as text and never runs.
 */
function applyFilters(event) {
    if (event) {
        event.preventDefault();
    }

    const params = new URLSearchParams({
        customer: document.getElementById('customer-filter').value,
        product: document.getElementById('product-filter').value,
        price_min: document.getElementById('price-filter-min').value,
        price_max: document.getElementById('price-filter-max').value,
    });

    setStatus('Loading…');
    fetch(`handler.php?${params.toString()}`, { headers: { Accept: 'application/json' } })
        .then((response) => {
            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }
            return response.json();
        })
        .then((data) => {
            updateTable(Array.isArray(data) ? data : []);
        })
        .catch((error) => {
            console.error('Error:', error);
            clearTable();
            setStatus('The sales could not be loaded.');
        });
}

function setStatus(text) {
    const status = document.getElementById('filter-status');
    if (status) {
        status.textContent = text;
    }
}

function clearTable() {
    const table = document.getElementById('result-table');
    if (table) {
        table.replaceChildren();
    }
    return table;
}

function cell(tagName, text) {
    const element = document.createElement(tagName);
    element.textContent = text === null || text === undefined ? '' : String(text);
    return element;
}

function updateTable(data) {
    const table = clearTable();
    if (!table) {
        console.error('Table element not found');
        return;
    }

    if (data.length === 0) {
        setStatus('No sales found.');
        return;
    }
    setStatus(`${data.length} sale(s) found.`);

    const columns = Object.keys(data[0]);

    const thead = document.createElement('thead');
    const headerRow = document.createElement('tr');
    columns.forEach((key) => headerRow.appendChild(cell('th', key)));
    thead.appendChild(headerRow);

    const tbody = document.createElement('tbody');
    data.forEach((item) => {
        const row = document.createElement('tr');
        columns.forEach((key) => row.appendChild(cell('td', item[key])));
        tbody.appendChild(row);
    });

    const totalPrice = data.reduce((sum, item) => sum + (parseFloat(item.product_price) || 0), 0);
    const tfoot = document.createElement('tfoot');
    const footerRow = document.createElement('tr');
    const totalCell = cell('td', `Total Price: ${totalPrice.toFixed(2)} EUR`);
    totalCell.colSpan = columns.length;
    footerRow.appendChild(totalCell);
    tfoot.appendChild(footerRow);

    table.append(thead, tbody, tfoot);
}

document.addEventListener('DOMContentLoaded', () => {
    document.getElementById('form-filter').addEventListener('submit', applyFilters);
});
