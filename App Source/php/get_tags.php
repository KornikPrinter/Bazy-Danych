<?php

header('Content-Type: application/json; charset=utf-8');

try {
    $pdo = require __DIR__ . '/database.php';

    $stmt = $pdo -> query("SELECT id, name, type, color, parent_id FROM tags");

    $tags = $stmt -> fetchAll();

    echo json_encode($tags);

}
catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database request failed']);
}


