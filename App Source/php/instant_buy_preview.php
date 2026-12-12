<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';

require_once __DIR__ . '/instant_buy.php';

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

$playerId = (int) $_SESSION['player_id'];

try {

    $plan = prepareInstantBuy(
        $pdo,
        $playerId,
        $itemId,
        $quantity
    );

    if ($plan['total_quantity'] === 0) {
        echo json_encode([
            'success' => false,
            'message' => 'There are no Sell Offers for this product!',
            'type' => 'warning'
        ]);
        exit;
    }

    $_SESSION['instant_buy_plan'] = [
        'buyer_id' => $playerId,
        'item_id' => $itemId,
        'offers' => $plan['offers'],
        'total_quantity' => $plan['total_quantity'],
        'total_cost' => $plan['total_cost'],
        'can_afford' => $plan['can_afford']
    ];

    echo json_encode([
        'success' => true,
        'total_quantity' => $plan['total_quantity'],
        'total_cost' => $plan['total_cost'],
        'average_price' => $plan['average_price'],
        'coins' => $plan['coins'],
        'can_afford' => $plan['can_afford'],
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
