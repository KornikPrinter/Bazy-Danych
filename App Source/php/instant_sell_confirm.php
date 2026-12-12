<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/require_csrf.php';

require_once __DIR__ . '/instant_sell.php';

$pdo = require __DIR__ . '/database.php';

$playerId = (int)$_SESSION['player_id'];

$plan = $_SESSION['instant_sell_plan'] ?? null;

if (!$plan || (int)$plan['seller_id'] !== $playerId) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'A valid sell plan could not be found.'
    ]);

    exit;
}

try {
    executeInstantSell(
        $pdo,
        $plan,
        $playerId,
        (int)$plan['item_id']
    );

    unset($_SESSION['instant_sell_plan']);

    echo json_encode([
        'success' => true,
        'message' => 'Instant Sell completed successfully.',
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
