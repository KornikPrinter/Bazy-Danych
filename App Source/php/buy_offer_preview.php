<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';

require_once __DIR__ . '/buy_offer.php';

$pdo = require __DIR__ . '/database.php';

$itemId = filter_input(INPUT_POST, 'item_id', FILTER_VALIDATE_INT);
$quantity = filter_input(INPUT_POST, 'quantity', FILTER_VALIDATE_INT);
$price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_INT);

if (
    !$itemId ||
    !$quantity ||
    !$price ||
    $itemId <= 0 ||
    $quantity <= 0 ||
    $price <= 0
) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid quantity, price or item ID.'
    ]);
    exit;
}

$playerId = (int) $_SESSION['player_id'];

try {

    $plan = prepareBuyOffer(
        $pdo,
        $playerId,
        $itemId,
        $quantity,
        $price
    );

    $_SESSION['buy_offer_plan'] = [
        'buyer_id' => $playerId,
        'item_id' => $itemId,
        'quantity' => $plan['quantity'],
        'price' => $plan['price'],
        'reserved_coins' => $plan['reserved_coins'],
        'can_afford' => $plan['can_afford']
    ];

    echo json_encode([
        'success' => true,
        'total_quantity' => $plan['quantity'],
        'price' => $plan['price'],
        'reserved_coins' => $plan['reserved_coins'],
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
