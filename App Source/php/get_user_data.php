<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';

$pdo = require __DIR__ . '/database.php';

require_once __DIR__ . '/items.php';

$playerId = (int) $_SESSION['player_id'];

function getPurse($pdo, $playerId) {
    $stmt = $pdo -> prepare("
        SELECT coins
        FROM purses
        WHERE player_id = :player_id
    ");

    $stmt -> execute(['player_id' => $playerId]);

    return $stmt -> fetchColumn() ?: 0;
}

function getPlayerItems($pdo, $playerId, $itemId = null) {
    if ($itemId !== null) {
        $stmt = $pdo -> prepare("
            SELECT amount
            FROM player_items
            WHERE player_id = :player_id
            AND item_id = :item_id
        ");

        $stmt -> execute([
            'player_id' => $playerId,
            'item_id' => $itemId
        ]);

        return $stmt -> fetchColumn() ?: 0;
    }

    $stmt = $pdo -> prepare("
        SELECT item_id, amount
        FROM player_items
        WHERE player_id = :player_id
    ");

    $stmt -> execute(['player_id' => $playerId]);

    return $stmt -> fetchAll(PDO::FETCH_ASSOC);
}

function getPlayerInventory($pdo, $playerId) {
    $items = getItems($pdo, []);

    $items = addItemRarity($pdo, $items);

    $items = addImagePath($pdo, $items);

    $playerItems = getPlayerItems($pdo, $playerId);

    $amounts = [];

    foreach ($playerItems as $playerItem) {
        $amounts[$playerItem['item_id']] = (int) $playerItem['amount'];
    }

    foreach ($items as &$item) {
        $item['amount'] = $amounts[$item['id']] ?? 0;
    }

    unset($item);

    return $items;
}


$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid request data.'
    ]);

    exit;
}

$itemId = isset($data['item_id'])
    ? filter_var($data['item_id'], FILTER_VALIDATE_INT)
    : null;

$action = $data['action'] ?? null;

if ($action === 'get_items' && $itemId !== null && $itemId !== false && $itemId <= 0) {
    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid item ID.'
    ]);

    exit;
}

try {

    if ($action === 'get_purse') {
        $result = getPurse($pdo, $playerId);
    }
    elseif ($action === 'get_items') {
        $result = getPlayerItems($pdo, $playerId, $itemId);
    }
    elseif ($action === 'get_inventory') {
        $result = getPlayerInventory($pdo, $playerId);
    }
    else {
        throw new InvalidArgumentException('Invalid action');
    }

    echo json_encode([
        'success' => true,
        'data' => $result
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

