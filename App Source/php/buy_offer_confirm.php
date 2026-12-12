<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_csrf.php';

require_once __DIR__ . '/buy_offer.php';

$pdo = require __DIR__ . '/database.php';

$playerId = (int) $_SESSION['player_id'];

$plan = $_SESSION['buy_offer_plan'] ?? null;

if (
    !is_array($plan) ||
    !isset($plan['buyer_id'], $plan['item_id']) ||
    (int) $plan['buyer_id'] !== $playerId
) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid or expired Buy Offer plan.'
    ]);
    exit;
}

try {

    executeBuyOffer(
        $pdo,
        $plan,
        $playerId,
        (int) $plan['item_id']
    );

    unset($_SESSION['buy_offer_plan']);

    echo json_encode([
        'success' => true,
        'message' => 'Buy Offer created successfully.',
        'type' => 'success'
    ]);
}
catch (DomainException $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e -> getMessage(),
        'type' => 'warning'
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
