<?php

if (!isset($_SESSION['player_id'])) {
    http_response_code(401);

    echo json_encode([
        'success' => false,
        'message' => 'You are not logged in!'
    ]);

    exit;
}
