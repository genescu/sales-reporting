<?php

declare(strict_types=1);

use genescu\components\factories\SalesTableFactory;
use genescu\components\http\SalesFilterRequest;

require_once __DIR__.'/../app.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Read-only endpoint: it changes no data, so it needs no CSRF token, but it accepts GET only.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed']);

    exit;
}

try {
    $salesTable = SalesTableFactory::getInstance()->getSalesTable();
    $filteredSales = $salesTable->filter(SalesFilterRequest::toCriteria($_GET));
    // JSON_HEX_TAG: no raw < or > in the body, even if a client ever treats it as HTML.
    echo json_encode($filteredSales, JSON_THROW_ON_ERROR | JSON_HEX_TAG);
} catch (Throwable $throwable) {
    // Details go to the server log only; the browser gets a generic message.
    error_log('handler.php: '.$throwable::class.': '.$throwable->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'The sales could not be loaded.']);
}
