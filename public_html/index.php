<?php

declare(strict_types=1);

require_once __DIR__ . '/../app.php';

header("Content-Security-Policy: default-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Filter Page</title>
    <link rel="stylesheet" href="/assets/css/style.css" type="text/css" media="all">
</head>
<body>
<h1>Filter Page</h1>
<form id="form-filter">
    <label for="customer-filter">Customer:</label>
    <input type="text" id="customer-filter" name="customer" maxlength="255">
    <label for="product-filter">Product:</label>
    <input type="text" id="product-filter" name="product" maxlength="255">
    <label for="price-filter-min">Price Min:</label>
    <input type="number" id="price-filter-min" name="price_min" min="0" step="0.01">
    <label for="price-filter-max">Price Max:</label>
    <input type="number" id="price-filter-max" name="price_max" min="0" step="0.01">
    <button type="submit">Apply Filters</button>
</form>
<p id="filter-status" role="status" aria-live="polite"></p>
<!-- Table to display filtered results -->
<div class="table-scroll">
    <table id="result-table">
    </table>
</div>

<script src="/assets/js/filter.js"></script>
</body>
</html>
