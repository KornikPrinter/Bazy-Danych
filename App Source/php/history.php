<?php

session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/items.php';

$pdo = require __DIR__ . '/database.php';
$playerId = (int) $_SESSION['player_id'];
$PAGE_SIZE = 100;

function historyFilters(array $data, int $playerId): array {
    $where = [
        '(t.sell_player_id = :player_id_sell OR t.buy_player_id = :player_id_buy)'
    ];
    $params = [
        'player_id_sell' => $playerId,
        'player_id_buy' => $playerId
    ];

    $item = trim((string)($data['item'] ?? ''));
    if ($item !== '') {
        $where[] = 'i.name ILIKE :item_name';
        $params['item_name'] = '%' . $item . '%';
    }

    $type = $data['type'] ?? 'ALL';

    $allowedTypes = [
        'ALL',
        'INSTA_BUY',
        'INSTA_SELL',
        'BUY_OFFER',
        'SELL_OFFER'
    ];

    if (!in_array($type, $allowedTypes, true)) {
        throw new InvalidArgumentException('Invalid transaction type.');
    }

    if ($type === 'INSTA_BUY') {
        $where[] = 't.buy_player_id = :insta_buy_player';
        $where[] = 't.buy_offer_id IS NULL';
        $params['insta_buy_player'] = $playerId;

    }
    elseif ($type === 'INSTA_SELL') {
        $where[] = 't.sell_player_id = :insta_sell_player';
        $where[] = 't.sell_offer_id IS NULL';
        $params['insta_sell_player'] = $playerId;

    }
    elseif ($type === 'BUY_OFFER') {
        $where[] = "(
            (t.buy_player_id = :buy_offer_player AND buy_offer.type = 'BUY')
            OR
            (t.sell_player_id = :buy_offer_player_2 AND sell_offer.type = 'BUY')
            )";
            $params['buy_offer_player'] = $playerId;
            $params['buy_offer_player_2'] = $playerId;

    }
    elseif ($type === 'SELL_OFFER') {
        $where[] = "(
            (t.buy_player_id = :sell_offer_player AND buy_offer.type = 'SELL')
            OR
            (t.sell_player_id = :sell_offer_player_2 AND sell_offer.type = 'SELL')
            )";
            $params['sell_offer_player'] = $playerId;
            $params['sell_offer_player_2'] = $playerId;
    }

    $otherPlayer = trim((string)($data['player'] ?? ''));
    if ($otherPlayer !== '') {
        $where[] = "other_player.name ILIKE :other_player";
        $params['other_player'] = '%' . $otherPlayer . '%';
    }

    $from = $data['date_from'] ?? '';
    if ($from !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $from);
        if (!$date || $date->format('Y-m-d') !== $from) {
            throw new InvalidArgumentException('Invalid start date.');
        }
        $where[] = 't.happened_at >= CAST(:date_from AS DATE)';
        $params['date_from'] = $from;
    }

    $to = $data['date_to'] ?? '';
    if ($to !== '') {
        $date = DateTime::createFromFormat('!Y-m-d', $to);
        if (!$date || $date->format('Y-m-d') !== $to) {
            throw new InvalidArgumentException('Invalid end date.');
        }
        $where[] = "t.happened_at < (CAST(:date_to AS DATE) + INTERVAL '1 day')";
        $params['date_to'] = $to;
    }

    if ($from !== '' && $to !== '' && $from > $to) {
        throw new InvalidArgumentException('Start date must not be later than end date.');
    }

    return [implode(' AND ', $where), $params];
}

function baseHistorySql(): string {
    return "
        SELECT
            t.id AS trade_id,
            t.sell_offer_id,
            t.buy_offer_id,
            t.sell_player_id,
            t.buy_player_id,
            t.amount,
            t.price,
            t.happened_at,
            CASE WHEN t.buy_player_id = :current_player_buy THEN 'BUY' ELSE 'SELL' END AS direction,
            CASE
                WHEN CASE WHEN t.sell_player_id = :current_player_sell
                          THEN t.sell_offer_id ELSE t.buy_offer_id END IS NULL
                    THEN CASE WHEN t.buy_player_id = :current_player_buy
                              THEN 'INSTA_BUY' ELSE 'INSTA_SELL' END
                WHEN CASE WHEN t.sell_player_id = :current_player_type
                           THEN sell_offer.type ELSE buy_offer.type END = 'BUY'
                    THEN 'BUY_OFFER'
                ELSE 'SELL_OFFER'
            END AS transaction_type,
            other_player.name AS other_player_name,
            i.id AS item_id,
            i.name AS item_name,
            i.img_src,
            i.glint,
            CASE WHEN t.sell_player_id = :current_player_sell
                 THEN t.sell_offer_id ELSE t.buy_offer_id END AS own_offer_id,
            CASE WHEN t.sell_player_id = :current_player_created
                 THEN sell_offer.created_at ELSE buy_offer.created_at END AS own_offer_created_at,
            CASE WHEN t.sell_player_id = :current_player_type
                 THEN sell_offer.type ELSE buy_offer.type END AS own_offer_type,
            CASE WHEN t.sell_player_id = :current_player_status
                 THEN sell_offer.status ELSE buy_offer.status END AS own_offer_status,
            CASE WHEN t.sell_player_id = :current_player_item
                 THEN sell_offer.original_amount ELSE buy_offer.original_amount END AS own_offer_original_amount,
            CASE WHEN t.sell_player_id = :current_player_filled
                 THEN sell_offer.filled_amount ELSE buy_offer.filled_amount END AS own_offer_filled_amount
        FROM trades t
        LEFT JOIN offers sell_offer ON sell_offer.id = t.sell_offer_id
        LEFT JOIN offers buy_offer ON buy_offer.id = t.buy_offer_id
        JOIN items i ON i.id = COALESCE(sell_offer.item_id, buy_offer.item_id)
        JOIN players other_player
          ON other_player.id = CASE
              WHEN t.buy_player_id = :current_player_other THEN t.sell_player_id
              ELSE t.buy_player_id
          END
    ";
}

function addHistoryImages(PDO $pdo, array $rows): array {
    if (!$rows) return $rows;
    $items = [];
    foreach ($rows as $row) {
        $id = (int)$row['item_id'];
        if (!isset($items[$id])) {
            $items[$id] = [
                'id' => $id,
                'name' => $row['item_name'],
                'img_src' => $row['img_src'],
                'glint' => $row['glint']
            ];
        }
    }
    $withPaths = addImagePath($pdo, array_values($items));
    $paths = [];
    foreach ($withPaths as $item) $paths[(int)$item['id']] = $item['img_path'];
    foreach ($rows as &$row) {
        $row['img_path'] = $paths[(int)$row['item_id']] ?? null;
        $row['amount'] = (int)$row['amount'];
        $row['price'] = (int)$row['price'];
        $row['trade_id'] = (int)$row['trade_id'];
        $row['item_id'] = (int)$row['item_id'];
        $row['glint'] = (bool)$row['glint'];
        $row['total'] = $row['amount'] * $row['price'];
        $row['own_offer_id'] = $row['own_offer_id'] !== null ? (int)$row['own_offer_id'] : null;
    }
    unset($row);
    return $rows;
}

function fetchFlatHistory(PDO $pdo, int $playerId, string $where, array $params, int $page, int $limit): array {
    $countSql = "
        SELECT COUNT(*)
        FROM trades t
        LEFT JOIN offers sell_offer ON sell_offer.id = t.sell_offer_id
        LEFT JOIN offers buy_offer ON buy_offer.id = t.buy_offer_id
        JOIN items i ON i.id = COALESCE(sell_offer.item_id, buy_offer.item_id)
        JOIN players other_player ON other_player.id = CASE
            WHEN t.buy_player_id = :count_player THEN t.sell_player_id
            ELSE t.buy_player_id END
        WHERE $where
    ";
    $countParams = $params;
    $countParams['count_player'] = $playerId;
    $stmt = $pdo -> prepare($countSql);
    $stmt -> execute($countParams);
    $total = (int)$stmt -> fetchColumn();

    $sql = baseHistorySql() . "
        WHERE $where
        ORDER BY t.happened_at DESC, t.id DESC
        LIMIT :limit OFFSET :offset
    ";
    $queryParams = $params + [
        'current_player_buy' => $playerId,
        'current_player_sell' => $playerId,
        'current_player_created' => $playerId,
        'current_player_type' => $playerId,
        'current_player_status' => $playerId,
        'current_player_item' => $playerId,
        'current_player_filled' => $playerId,
        'current_player_other' => $playerId
    ];
    $stmt = $pdo -> prepare($sql);
    foreach ($queryParams as $key => $value) $stmt -> bindValue(':' . $key, $value);
    $stmt -> bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt -> bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $stmt -> execute();
    $rows = addHistoryImages($pdo, $stmt -> fetchAll(PDO::FETCH_ASSOC));

    return [
        'trades' => $rows,
        'total' => $total,
        'pages' => max(1, (int)ceil($total / $limit)),
        'page' => $page,
        'limit' => $limit
    ];
}

function fetchGroupedHistory(PDO $pdo, int $playerId, string $where, array $params, int $page, int $limit): array {
    $base = baseHistorySql();
    $bindings = $params + [
        'current_player_buy' => $playerId,
        'current_player_sell' => $playerId,
        'current_player_created' => $playerId,
        'current_player_type' => $playerId,
        'current_player_status' => $playerId,
        'current_player_item' => $playerId,
        'current_player_filled' => $playerId,
        'current_player_other' => $playerId
    ];

    $filtered = "WITH filtered AS ($base WHERE $where)";
    $groupsCte = ",
        grouped AS (
            SELECT
                CASE WHEN own_offer_id IS NULL THEN 'instant-' || trade_id::text
                     ELSE 'offer-' || own_offer_id::text END AS group_key,
                own_offer_id,
                MIN(own_offer_created_at) AS offer_created_at,
                MAX(own_offer_type) AS offer_type,
                MAX(own_offer_status) AS offer_status,
                MAX(item_id) AS item_id,
                MAX(item_name) AS item_name,
                MAX(img_src) AS img_src,
                BOOL_OR(glint) AS glint,
                COUNT(*) AS trade_count,
                SUM(amount) AS total_amount,
                BOOL_OR(own_offer_id IS NULL) AS is_instant
            FROM filtered
            GROUP BY
                CASE WHEN own_offer_id IS NULL THEN 'instant-' || trade_id::text
                     ELSE 'offer-' || own_offer_id::text END,
                own_offer_id
        ),
        page_groups AS (
            SELECT *
            FROM grouped
            ORDER BY offer_created_at DESC NULLS LAST, group_key DESC
            LIMIT :limit OFFSET :offset
        )
    ";

    $countSql = $filtered . ",
        grouped AS (
            SELECT CASE WHEN own_offer_id IS NULL THEN 'instant-' || trade_id::text
                        ELSE 'offer-' || own_offer_id::text END AS group_key
            FROM filtered
            GROUP BY CASE WHEN own_offer_id IS NULL THEN 'instant-' || trade_id::text
                          ELSE 'offer-' || own_offer_id::text END
        )
        SELECT COUNT(*) FROM grouped
    ";
    $stmt = $pdo -> prepare($countSql);
    foreach ($bindings as $key => $value) $stmt -> bindValue(':' . $key, $value);
    $stmt -> execute();
    $total = (int)$stmt -> fetchColumn();

    $sql = $filtered . $groupsCte . "
        SELECT
            f.*,
            pg.group_key,
            pg.trade_count AS group_trade_count,
            pg.total_amount AS group_total_amount,
            pg.is_instant AS group_is_instant
        FROM page_groups pg
        JOIN filtered f
          ON (CASE WHEN f.own_offer_id IS NULL THEN 'instant-' || f.trade_id::text
                   ELSE 'offer-' || f.own_offer_id::text END) = pg.group_key
        ORDER BY pg.offer_created_at DESC NULLS LAST, pg.group_key DESC,
                 f.happened_at ASC, f.trade_id ASC
    ";
    $stmt = $pdo -> prepare($sql);
    foreach ($bindings as $key => $value) $stmt -> bindValue(':' . $key, $value);
    $stmt -> bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt -> bindValue(':offset', ($page - 1) * $limit, PDO::PARAM_INT);
    $stmt -> execute();
    $rows = addHistoryImages($pdo, $stmt -> fetchAll(PDO::FETCH_ASSOC));

    $groups = [];
    foreach ($rows as $row) {
        $key = $row['group_key'];
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'offer_id' => $row['own_offer_id'],
                'offer_created_at' => $row['own_offer_created_at'],
                'offer_type' => $row['own_offer_type'],
                'offer_status' => $row['own_offer_status'],
                'item_name' => $row['item_name'],
                'img_path' => $row['img_path'],
                'glint' => $row['glint'],
                'is_instant' => (bool)$row['group_is_instant'],
                'trade_count' => (int)$row['group_trade_count'],
                'total_amount' => (int)$row['group_total_amount'],
                'trades' => []
            ];
        }
        unset($row['group_key'], $row['group_trade_count'], $row['group_total_amount'], $row['group_is_instant']);
        $groups[$key]['trades'][] = $row;
    }

    return [
        'groups' => array_values($groups),
        'total' => $total,
        'pages' => max(1, (int)ceil($total / $limit)),
        'page' => $page,
        'limit' => $limit
    ];
}

try {
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) throw new InvalidArgumentException('Invalid request data.');

    $page = filter_var($data['page'] ?? 1, FILTER_VALIDATE_INT);
    if ($page === false || $page < 1) throw new InvalidArgumentException('Invalid page number.');

    $limit = $PAGE_SIZE;
    [$where, $params] = historyFilters($data, $playerId);
    $grouped = filter_var($data['grouped'] ?? false, FILTER_VALIDATE_BOOLEAN);

    $result = $grouped
        ? fetchGroupedHistory($pdo, $playerId, $where, $params, $page, $limit)
        : fetchFlatHistory($pdo, $playerId, $where, $params, $page, $limit);

    echo json_encode(['success' => true] + $result, JSON_UNESCAPED_UNICODE);

}
catch (InvalidArgumentException $e) {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => $e -> getMessage()
    ]);
}
catch (Throwable $e) {
    error_log('History endpoint: ' . $e -> getMessage());

    http_response_code(500);

    echo json_encode([
        'success' => false,
        'message' => 'An unexpected server error occurred.'
    ]);
}
