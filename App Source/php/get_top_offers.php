<?php

function getTopOffers($pdo, $data) {
    if (!isset($data['item_id']) || !is_int($data['item_id']) || $data['item_id'] <= 0) {
        throw new InvalidArgumentException('Invalid item ID');
    }

    $sql = '
        (
            SELECT
                type,
                price,
                SUM(original_amount - filled_amount) AS amount
            FROM offers
            WHERE
                item_id = :buy_item_id
                AND type = \'BUY\'
                AND status = \'ACTIVE\'
            GROUP BY price, type
            ORDER BY price DESC
            LIMIT 10
        )
        UNION ALL
        (
            SELECT
                type,
                price,
                SUM(original_amount - filled_amount) AS amount
            FROM offers
            WHERE
                item_id = :sell_item_id
                AND type = \'SELL\'
                AND status = \'ACTIVE\'
            GROUP BY price, type
            ORDER BY price ASC
            LIMIT 10
        )
    ';

    $stmt = $pdo -> prepare($sql);
    $stmt -> execute([
        'buy_item_id' => $data['item_id'],
        'sell_item_id' => $data['item_id']
    ]);

    $offers = [
        'buy' => [],
        'sell' => []
    ];

    while ($row = $stmt -> fetch(PDO::FETCH_ASSOC)) {
        $key = strtolower($row['type']);

        $offers[$key][] = [
            'price' => (int) $row['price'],
            'amount' => (int) $row['amount']
        ];
    }

    return $offers;
}

try {
    $pdo = require __DIR__ . '/database.php';
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid request data');
    }

    $offers = getTopOffers($pdo, $data);

    echo json_encode($offers);

}
catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e -> getMessage()]);

}
catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database request failed']);
}
