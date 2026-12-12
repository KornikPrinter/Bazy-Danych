<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';

require_once __DIR__ . '/sell_offer.php';

$pdo = require __DIR__ . '/database.php';

$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
$price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_INT);

if (
    !$itemId || !$quantity || !$price ||
    $itemId <= 0 || $quantity <= 0 || $price <= 0
) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid quantity, price or item ID.'
    ]);

    exit;
}

$playerId = (int)$_SESSION['player_id'];

try {

    $plan = prepareSellOffer(
        $pdo,
        $playerId,
        $itemId,
        $quantity,
        $price
    );

    if (!$plan['can_afford']) {
        unset($_SESSION['sell_offer_plan']);

        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Insufficient amount in inventory.',
            'type' => 'warning'
        ]);

        exit;
    }

    $_SESSION['sell_offer_plan'] = [
        'seller_id' => $playerId,
        'item_id' => $itemId,
        'quantity' => $plan['quantity'],
        'price' => $plan['price'],
        'total_value' => $plan['total_value'],
        'can_afford' => $plan['can_afford']
    ];

    echo json_encode([
        'success' => true,
        'total_quantity' => $plan['quantity'],
        'price' => $plan['price'],
        'potential_revenue' => $plan['total_value'],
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
