<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

function isPlayerLoggedIn() {
    return isset($_SESSION['player_id']);
}

function getSession() {
    return [
        'loggedIn' => isset($_SESSION['player_id']),
        'playerName' => $_SESSION['player_name'] ?? null
    ];
}

function getCsrfToken() {
    require_once __DIR__ . '/require_login.php';

    return $_SESSION['csrf_token'];
}

function logoutPlayer($data) {

    require_once __DIR__ . '/require_login.php';
    require_once __DIR__ . '/require_csrf.php';

    unset(
        $_SESSION['player_id'],
        $_SESSION['csrf_token'],
        $_SESSION['instant_buy_plan']
    );

    session_destroy();

    return [
        'success' => true,
        'message' => 'Logged out successfully.'
    ];
}

try {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid request data.');
    }

    $action = $data['action'] ?? '';

    if ($action === 'check') {
        $response = isPlayerLoggedIn();
    }
    elseif ($action === 'getSession') {
        $response = getSession();
    }
    elseif ($action === 'getCsrfToken') {
        $response = getCsrfToken();
    }
    elseif ($action === 'logout') {
        $response = logoutPlayer($data);
    }
    else {
        throw new InvalidArgumentException('Invalid action.');
    }

    echo json_encode($response);
}
catch (DomainException $e) {

    http_response_code(403);

    echo json_encode([
        'success' => false,
        'message' => $e -> getMessage()
    ]);
}
catch (InvalidArgumentException $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e -> getMessage()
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
