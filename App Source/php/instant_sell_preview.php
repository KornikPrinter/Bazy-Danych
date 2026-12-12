<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';

require_once __DIR__ . '/instant_sell.php';

$pdo = require __DIR__ . '/database.php';

$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);

if (!$itemId || !$quantity || $itemId <= 0 || $quantity <= 0) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid quantity or item ID.'
    ]);

    exit;
}

$playerId = (int)$_SESSION['player_id'];

try {
    $plan = prepareInstantSell($pdo, $playerId, $itemId, $quantity);

    if ($plan['total_quantity'] === 0) {
        unset($_SESSION['instant_sell_plan']);
        echo json_encode([
            'success' => false,
            'message' => 'There are no Buy Orders for this product!',
            'type' => 'warning'
        ]);
        exit;
    }

    if ($quantity > $plan['inventory_amount']) {
        unset($_SESSION['instant_sell_plan']);
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => 'Insufficient amount in inventory.',
            'type' => 'warning'
        ]);
        exit;
    }

    $_SESSION['instant_sell_plan'] = [
        'seller_id' => $playerId,
        'item_id' => $itemId,
        'offers' => $plan['offers'],
        'total_quantity' => $plan['total_quantity'],
        'total_revenue' => $plan['total_revenue']
    ];

    echo json_encode([
        'success' => true,
        'total_quantity' => $plan['total_quantity'],
        'total_revenue' => $plan['total_revenue'],
        'average_price' => $plan['average_price'],
        'inventory_amount' => $plan['inventory_amount'],
        'csrf_token' => $_SESSION['csrf_token']
    ]);

}
catch (Throwable $e) {
    error_log($e -> getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'An unexpected server error occurred.'
    ]);
}
