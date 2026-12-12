<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_csrf.php';

require_once __DIR__ . '/instant_buy.php';

$pdo = require __DIR__ . '/database.php';

$playerId = (int) $_SESSION['player_id'];

$plan = $_SESSION['instant_buy_plan'] ?? null;

if (
    !$plan ||
    (int) $plan['buyer_id'] !== $playerId
) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'A valid purchase plan could not be found.'
    ]);

    exit;
}

try {

    executeInstantBuy(
        $pdo,
        $plan,
        $playerId,
        (int) $plan['item_id']
    );

    unset($_SESSION['instant_buy_plan']);

    echo json_encode([
        'success' => true,
        'message' => 'Instant Buy completed successfully.',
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
