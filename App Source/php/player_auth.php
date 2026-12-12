<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

try {

    $data = json_decode(file_get_contents('php://input'), true);

    $name = trim($data['name'] ?? '');
    $password = $data['password'] ?? '';

    if (
        $name === '' ||
        strlen($name) > 20 ||
        !preg_match('/^[a-zA-Z0-9_]+( [a-zA-Z0-9_]+)*$/', $name)
    ) {
        throw new InvalidArgumentException('Invalid player name.');
    }

    if ($password === '') {
        throw new InvalidArgumentException('Enter your password.');
    }

    $pdo = require __DIR__ . '/database.php';

    $stmt = $pdo -> prepare('
        SELECT id, name, password_hash
        FROM players
        WHERE name = :name
    ');

    $stmt -> execute(['name' => $name]);

    $player = $stmt -> fetch(PDO::FETCH_ASSOC);

    if (!$player || !password_verify($password, $player['password_hash'])) {
        throw new InvalidArgumentException('Invalid name or password.');
    }

    session_regenerate_id(true);

    $_SESSION['player_id'] = (int) $player['id'];
    $_SESSION['player_name'] = $player['name'];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    echo json_encode([
        'success' => true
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
