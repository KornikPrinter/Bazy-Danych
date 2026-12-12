<?php

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/items.php';

try {
    $pdo = require __DIR__ . '/database.php';
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid request data');
    }

    if (isset($data['id'])) {
        $items = addItemStats($pdo, [['id' => $data['id']]]);
        $items = $items[0];
    }
    else if (isset($data['filters'])) {
        $items = getItems($pdo, $data);
        $items = addImagePath($pdo, $items);
        $items = addItemStats($pdo, $items);
    }
    elseif (isset($data['suggestions'])) {
        $items = getItemSuggestions($pdo, $data);
    }
    elseif (isset($data['search'])) {
        $items = searchItems($pdo, $data);
    }
    else {
        throw new InvalidArgumentException('Invalid request');
    }

    echo json_encode($items);


}
catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e -> getMessage()]);

}
catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database request failed']);
}
