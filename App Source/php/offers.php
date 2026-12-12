<?php

session_start();

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/require_login.php';
require_once __DIR__ . '/items.php';

if (!defined('TOOLTIP_TOP_VENDORS')) {
    define('TOOLTIP_TOP_VENDORS', 5);
}

$pdo = require __DIR__ . '/database.php';

$playerId = (int) $_SESSION['player_id'];

function getOffers($pdo, $playerId) {
    $stmt = $pdo -> prepare("
        SELECT
        o.id,
        o.type,
        o.item_id,
        i.name,
        i.img_src,
        i.glint,
        o.original_amount,
        o.filled_amount,
        o.unclaimed_amount,
        o.price,
        o.created_at,
        o.status,
        (
            SELECT COUNT(*)
            FROM offers b
            WHERE b.item_id = o.item_id
            AND b.type = o.type
            AND b.status = 'ACTIVE'
            AND b.player_id != o.player_id
            AND (
                (o.type = 'BUY' AND b.price > o.price)
                OR (o.type = 'SELL' AND b.price < o.price)
                OR (b.price = o.price AND b.created_at < o.created_at)
                OR (b.price = o.price AND b.created_at = o.created_at AND b.id < o.id)
            )
        ) AS better_offers_count,
        (
            SELECT COALESCE(SUM(b.original_amount - b.filled_amount), 0)
            FROM offers b
            WHERE b.item_id = o.item_id
            AND b.type = o.type
            AND b.status = 'ACTIVE'
            AND b.player_id != o.player_id
            AND (
                (o.type = 'BUY' AND b.price > o.price)
                OR (o.type = 'SELL' AND b.price < o.price)
                OR (b.price = o.price AND b.created_at < o.created_at)
                OR (b.price = o.price AND b.created_at = o.created_at AND b.id < o.id)
            )
        ) AS better_offers_amount,
        (
            SELECT b.price
            FROM offers b
            WHERE b.item_id = o.item_id
            AND b.type = o.type
            AND b.status = 'ACTIVE'
            AND b.player_id != o.player_id
            ORDER BY
                CASE WHEN o.type = 'BUY' THEN b.price END DESC,
                CASE WHEN o.type = 'SELL' THEN b.price END ASC,
                b.created_at ASC,
                b.id ASC
            LIMIT 1
        ) AS best_price
        FROM offers o
        JOIN items i ON i.id = o.item_id
        WHERE o.player_id = :player_id
        AND (
            o.status = 'ACTIVE'
            OR o.unclaimed_amount > 0
        )
        ORDER BY o.created_at DESC
    ");

    $stmt -> execute([
        'player_id' => $playerId
    ]);

    $offers = $stmt -> fetchAll(PDO::FETCH_ASSOC);

    foreach ($offers as &$offer) {
        $offer['offer_id'] = $offer['id'];
        $offer['id'] = $offer['item_id'];

        $offer['is_top_offer'] = $offer['better_offers_count'] == 0;
    }
    unset($offer);

    $offers = addImagePath($pdo, $offers);

    foreach ($offers as &$offer) {
        $offer['id'] = $offer['offer_id'];

        unset($offer['offer_id']);
    }
    unset($offer);

    return $offers;
}

function getOfferVendors($pdo, $playerId, $offerId) {
    $offerId = filter_var($offerId, FILTER_VALIDATE_INT);

    if ($offerId === false || $offerId < 1) {
        throw new InvalidArgumentException('Invalid offer ID.');
    }

    $stmt = $pdo -> prepare("
        SELECT type
        FROM offers
        WHERE id = :offer_id
        AND player_id = :player_id
    ");

    $stmt -> execute([
        'offer_id' => $offerId,
        'player_id' => $playerId
    ]);

    $offer = $stmt -> fetch(PDO::FETCH_ASSOC);

    if (!$offer) {
        return [
            'vendors' => [],
            'others' => 0
        ];
    }

    if ($offer['type'] === 'BUY') {
        $playerColumn = 'sell_player_id';
        $offerColumn = 'buy_offer_id';
    }
    else if ($offer['type'] === 'SELL') {
        $playerColumn = 'buy_player_id';
        $offerColumn = 'sell_offer_id';
    }
    else {
        throw new InvalidArgumentException('Invalid offer type.');
    }

    $stmt = $pdo -> prepare("
        WITH vendor_totals AS (
            SELECT
                $playerColumn AS player_id,
                SUM(amount) AS amount,
                MAX(happened_at) AS last_trade_at
            FROM trades
            WHERE $offerColumn = :offer_id
            GROUP BY $playerColumn
        )
        SELECT
            p.name AS player_name,
            vt.amount,
            vt.last_trade_at,
            COUNT(*) OVER() AS total_vendors
        FROM vendor_totals vt
        JOIN players p ON p.id = vt.player_id
        ORDER BY vt.amount DESC
        LIMIT :limit
    ");

    $stmt -> bindValue(':offer_id', $offerId, PDO::PARAM_INT);
    $stmt -> bindValue(':limit', TOOLTIP_TOP_VENDORS, PDO::PARAM_INT);
    $stmt -> execute();

    $vendors = $stmt -> fetchAll(PDO::FETCH_ASSOC);

    $totalVendors = empty($vendors)
        ? 0
        : (int) $vendors[0]['total_vendors'];

    foreach ($vendors as &$vendor) {
        unset($vendor['total_vendors']);
    }
    unset($vendor);

    return [
        'vendors' => $vendors,
        'others' => max(0, $totalVendors - count($vendors))
    ];
}


function cancelOffer($pdo, $playerId, $offerId) {
    $offerId = filter_var($offerId, FILTER_VALIDATE_INT);

    if ($offerId === false || $offerId < 1) {
        throw new InvalidArgumentException('Invalid offer ID.');
    }

    $pdo -> beginTransaction();

    try {

        $stmt = $pdo -> prepare("
            SELECT
                type,
                item_id,
                original_amount,
                filled_amount,
                price,
                status
            FROM offers
            WHERE id = :offer_id
            AND player_id = :player_id
            FOR UPDATE
        ");

        $stmt -> execute([
            'offer_id' => $offerId,
            'player_id' => $playerId
        ]);

        $offer = $stmt -> fetch(PDO::FETCH_ASSOC);

        if (!$offer) {
            throw new InvalidArgumentException('Offer not found.');
        }

        if ($offer['status'] !== 'ACTIVE') {
            throw new InvalidArgumentException('Offer is not active.');
        }

        $remainingAmount = (int)$offer['original_amount'] - (int)$offer['filled_amount'];

        if ($offer['type'] === 'BUY') {

            $refundCoins = $remainingAmount * (int)$offer['price'];

            $stmt = $pdo -> prepare("
                UPDATE purses
                SET coins = coins + :coins
                WHERE player_id = :player_id
            ");

            $stmt -> execute([
                'coins' => $refundCoins,
                'player_id' => $playerId
            ]);

        }
        else if ($offer['type'] === 'SELL'){

            $stmt = $pdo -> prepare("
                INSERT INTO player_items (
                    player_id,
                    item_id,
                    amount
                )
                VALUES (
                    :player_id,
                    :item_id,
                    :amount
                )
                ON CONFLICT (player_id, item_id)
                DO UPDATE SET
                amount = player_items.amount + EXCLUDED.amount
            ");

            $stmt -> execute([
                'player_id' => $playerId,
                'item_id' => $offer['item_id'],
                'amount' => $remainingAmount
            ]);
        }
        else {
            throw new InvalidArgumentException('Invalid offer type.');
        }

        $stmt = $pdo -> prepare("
            UPDATE offers
            SET status = 'CANCELED',
            ended_at = CURRENT_TIMESTAMP
            WHERE id = :offer_id
        ");

        $stmt -> execute([
            'offer_id' => $offerId
        ]);

        $pdo -> commit();

        return [
            'success' => true
        ];

    }
    catch (Throwable $e) {

        if ($pdo -> inTransaction()) {
            $pdo -> rollBack();
        }

        throw $e;
    }
}


function claimOffer($pdo, $playerId, $offerId) {
    $offerId = filter_var($offerId, FILTER_VALIDATE_INT);

    if ($offerId === false || $offerId < 1) {
        throw new InvalidArgumentException('Invalid offer ID.');
    }

    $pdo -> beginTransaction();

    try {

        $stmt = $pdo -> prepare("
            SELECT
                type,
                item_id,
                unclaimed_amount,
                price
            FROM offers
            WHERE id = :offer_id
            AND player_id = :player_id
            FOR UPDATE
        ");

        $stmt -> execute([
            'offer_id' => $offerId,
            'player_id' => $playerId
        ]);

        $offer = $stmt -> fetch(PDO::FETCH_ASSOC);

        if (!$offer) {
            throw new InvalidArgumentException('Offer not found.');
        }

        $unclaimedAmount = (int)$offer['unclaimed_amount'];

        if ($unclaimedAmount <= 0) {
            throw new InvalidArgumentException('Nothing to claim.');
        }

        if ($offer['type'] === 'BUY') {

            $stmt = $pdo -> prepare("
                INSERT INTO player_items (
                    player_id,
                    item_id,
                    amount
                )
                VALUES (
                    :player_id,
                    :item_id,
                    :amount
                )
                ON CONFLICT (player_id, item_id)
                DO UPDATE SET
                amount = player_items.amount + EXCLUDED.amount
            ");

            $stmt -> execute([
                'player_id' => $playerId,
                'item_id' => $offer['item_id'],
                'amount' => $unclaimedAmount
            ]);

        }
        else if ($offer['type'] === 'SELL') {

            $coins = $unclaimedAmount * (int)$offer['price'];

            $stmt = $pdo -> prepare("
                INSERT INTO purses (
                    player_id,
                    coins
                )
                VALUES (
                    :player_id,
                    :coins
                )
                ON CONFLICT (player_id)
                DO UPDATE SET
                coins = purses.coins + EXCLUDED.coins
            ");

            $stmt -> execute([
                'player_id' => $playerId,
                'coins' => $coins
            ]);
        }
        else {
            throw new InvalidArgumentException('Invalid offer type.');
        }

        $stmt = $pdo -> prepare("
            UPDATE offers
            SET unclaimed_amount = 0
            WHERE id = :offer_id
        ");

        $stmt -> execute([
            'offer_id' => $offerId
        ]);

        $pdo -> commit();

        return [
            'success' => true
        ];

    }
    catch (Throwable $e) {

        if ($pdo -> inTransaction()) {
            $pdo -> rollBack();
        }

        throw $e;
    }
}


try {
    $data = json_decode(file_get_contents('php://input'), true);

    if (!is_array($data)) {
        throw new InvalidArgumentException('Invalid request data.');
    }

    $action = $data['action'] ?? '';

    if ($action === 'getOffers') {
        $response = getOffers($pdo, $playerId);
    }
    else if ($action === 'getOfferVendors') {
        $response = getOfferVendors($pdo, $playerId, $data['offer_id'] ?? null);
    }
    else if ($action === 'cancelOffer') {
        $response = cancelOffer($pdo, $playerId, $data['offer_id'] ?? null);
    }
    else if ($action === 'claimOffer') {
        $response = claimOffer($pdo, $playerId, $data['offer_id'] ?? null);
    }
    else {
        throw new InvalidArgumentException('Invalid action.');
    }

    echo json_encode($response);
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
