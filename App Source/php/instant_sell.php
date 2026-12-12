<?php

function prepareInstantSell(PDO $pdo, int $playerId, int $itemId, int $quantity): array
{
    if ($quantity <= 0) {
        throw new InvalidArgumentException('Quantity must be greater than zero.');
    }

    $stmt = $pdo -> prepare("
        SELECT amount
        FROM player_items
        WHERE player_id = :player_id AND item_id = :item_id
    ");
    $stmt -> execute([
        'player_id' => $playerId,
        'item_id' => $itemId
    ]);

    $inventory = $stmt -> fetch(PDO::FETCH_ASSOC);
    $inventoryAmount = $inventory ? (int)$inventory['amount'] : 0;

    $sql = '
        WITH available_orders AS (
            SELECT
                id,
                player_id,
                price,
                created_at,
                (original_amount - filled_amount) AS available,
                SUM(original_amount - filled_amount) OVER (
                    ORDER BY price DESC, created_at ASC, id ASC
                ) AS cumulative
            FROM offers
            WHERE item_id = :item_id
              AND type = \'BUY\'
              AND status = \'ACTIVE\'
        ),
        allocation AS (
            SELECT
                id,
                player_id,
                price,
                created_at,
                available,
                LEAST(
                    available,
                    GREATEST(
                        0,
                        CAST(:quantity AS BIGINT) - (cumulative - available)
                    )
                ) AS amount_to_sell
            FROM available_orders
        )
        SELECT
            id AS buy_order_id,
            player_id AS buyer_id,
            price,
            created_at,
            amount_to_sell,
            price::BIGINT * amount_to_sell AS total_price
        FROM allocation
        WHERE amount_to_sell > 0
        ORDER BY price DESC, created_at ASC, buy_order_id ASC
    ';

    $stmt = $pdo -> prepare($sql);
    $stmt -> execute([
        'item_id' => $itemId,
        'quantity' => $quantity
    ]);

    $offers = $stmt -> fetchAll(PDO::FETCH_ASSOC);

    $totalQuantity = 0;
    $totalRevenue = 0;

    foreach ($offers as $offer) {
        $totalQuantity += (int)$offer['amount_to_sell'];
        $totalRevenue += (int)$offer['total_price'];
    }

    $averagePrice = $totalQuantity > 0
        ? $totalRevenue / $totalQuantity
        : 0;

    return [
        'offers' => $offers,
        'total_quantity' => $totalQuantity,
        'total_revenue' => $totalRevenue,
        'average_price' => $averagePrice,
        'inventory_amount' => $inventoryAmount
    ];
}


function executeInstantSell(PDO $pdo, array $plan, int $sellerId, int $itemId): void
{
    $offers = $plan['offers'] ?? [];
    $totalQuantity = (int)($plan['total_quantity'] ?? 0);
    $totalRevenue = (int)($plan['total_revenue'] ?? 0);

    if (empty($offers) || $totalQuantity <= 0 || $totalRevenue <= 0) {
        throw new RuntimeException('Invalid sale plan.');
    }

    $pdo -> beginTransaction();

    try {

        $stmtItems = $pdo -> prepare("
            UPDATE player_items
            SET amount = amount - :amount
            WHERE player_id = :seller_id
              AND item_id = :item_id
              AND amount >= :required_amount
        ");
        $stmtItems -> execute([
            'amount' => $totalQuantity,
            'seller_id' => $sellerId,
            'item_id' => $itemId,
            'required_amount' => $totalQuantity
        ]);

        if ($stmtItems -> rowCount() !== 1) {
            throw new DomainException(
                'Insufficient amount in inventory.'
            );
        }

        $stmtPurse = $pdo -> prepare("
            INSERT INTO purses (player_id, coins)
            VALUES (:seller_id, :total_revenue)
            ON CONFLICT (player_id)
            DO UPDATE SET
            coins = purses.coins + EXCLUDED.coins
        ");
        $stmtPurse -> execute([
            'total_revenue' => $totalRevenue,
            'seller_id' => $sellerId
        ]);

        $stmtOrder = $pdo -> prepare("
            UPDATE offers
            SET
                filled_amount = filled_amount + :amount_filled,
                unclaimed_amount = unclaimed_amount + :amount_claimable,
                status = CASE
                    WHEN filled_amount + :amount_status >= original_amount
                    THEN 'FILLED'
                    ELSE 'ACTIVE'
                END,
                ended_at = CASE
                    WHEN filled_amount + :amount_ended >= original_amount
                    THEN CURRENT_TIMESTAMP
                    ELSE ended_at
                END
            WHERE id = :order_id
              AND status = 'ACTIVE'
              AND original_amount - filled_amount >= :required_amount
        ");

        $stmtTrade = $pdo -> prepare("
            INSERT INTO trades (
                sell_offer_id,
                buy_offer_id,
                sell_player_id,
                buy_player_id,
                amount,
                price
            )
            VALUES (
                NULL,
                :buy_order_id,
                :seller_id,
                :buyer_id,
                :amount,
                :price
            )
        ");

        foreach ($offers as $offer) {
            $amount = (int)$offer['amount_to_sell'];

            $stmtOrder -> execute([
                'amount_filled' => $amount,
                'amount_claimable' => $amount,
                'amount_status' => $amount,
                'amount_ended' => $amount,
                'order_id' => (int)$offer['buy_order_id'],
                'required_amount' => $amount
            ]);

            if ($stmtOrder -> rowCount() !== 1) {
                throw new RuntimeException('Failed to update the buy offer.');
            }

            $stmtTrade -> execute([
                'buy_order_id' => (int)$offer['buy_order_id'],
                'seller_id' => $sellerId,
                'buyer_id' => (int)$offer['buyer_id'],
                'amount' => $amount,
                'price' => (int)$offer['price']
            ]);
        }

        $pdo -> commit();
    }
    catch (Throwable $e) {
        if ($pdo -> inTransaction()) {
            $pdo -> rollBack();
        }
        throw $e;
    }
}
