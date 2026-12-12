<?php

function prepareInstantBuy(
    PDO $pdo,
    int $playerId,
    int $itemId,
    int $quantity
): array {

    if ($quantity <= 0) {
        throw new InvalidArgumentException('Quantity must be greater than zero.');
    }

    // 1. Pobranie ofert sprzedaży

    $sql = '
    WITH available_orders AS (
        SELECT
        id,
        player_id,
        price,
        created_at,
        (original_amount - filled_amount) AS available,

        SUM(original_amount - filled_amount) OVER (
            ORDER BY price ASC, created_at ASC, id ASC
            ) AS cumulative

            FROM offers
            WHERE
            item_id = :item_id
            AND type = \'SELL\'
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
                        ) AS amount_to_buy

                        FROM available_orders
                        )

                        SELECT
                        id AS sell_order_id,
                        player_id AS seller_id,
                        price,
                        created_at,
                        amount_to_buy,
                        price::BIGINT * amount_to_buy AS total_price

                        FROM allocation
                        WHERE amount_to_buy > 0
                        ORDER BY price ASC, created_at ASC, id ASC
                        ';

    $stmt = $pdo -> prepare($sql);

    $stmt -> execute([
        'item_id' => $itemId,
        'quantity' => $quantity
    ]);

    $offers = $stmt -> fetchAll();

    // 2. Obliczenie podsumowania

    $totalQuantity = 0;
    $totalCost = 0;

    foreach ($offers as $offer) {
        $totalQuantity += (int)$offer['amount_to_buy'];
        $totalCost += (int)$offer['total_price'];
    }

    // 3. Pobranie salda kupującego

    $stmt = $pdo -> prepare("
        SELECT COALESCE(
            (SELECT coins FROM purses WHERE player_id = :player_id),
            0
        ) AS coins
    ");

    $stmt -> execute([
        'player_id' => $playerId
    ]);

    $coins = (int)$stmt -> fetchColumn();

    // 4. Obliczenie średniej ceny i sprawdzenie salda

    $averagePrice = $totalQuantity > 0
    ? $totalCost / $totalQuantity
    : 0;

    $canAfford = $coins >= $totalCost && $totalQuantity > 0;

    return [
        'offers' => $offers,
        'total_quantity' => $totalQuantity,
        'total_cost' => $totalCost,
        'average_price' => $averagePrice,
        'coins' => $coins,
        'can_afford' => $canAfford
    ];
}

function executeInstantBuy(PDO $pdo, array $plan, int $buyerId, int $itemId): void
{
    $offers = $plan['offers'];
    $totalCost = (int)$plan['total_cost'];
    $totalQuantity = (int)$plan['total_quantity'];

    if (!$plan['can_afford']) {
        throw new DomainException('Insufficient amount of coins.');
    }

    if (
        empty($offers) ||
        $totalQuantity <= 0 ||
        $totalCost <= 0
    ) {
        throw new RuntimeException('Invalid purchase plan.');
    }

    $pdo -> beginTransaction();

    try {

        // 1. Pobranie monet kupującego

        $stmtPurse = $pdo -> prepare("
        UPDATE purses
        SET coins = coins - :total_cost
        WHERE player_id = :buyer_id
        AND coins >= :required_cost
        ");

        $stmtPurse -> execute([
            'total_cost' => $totalCost,
            'buyer_id' => $buyerId,
            'required_cost' => $totalCost
        ]);

        if ($stmtPurse -> rowCount() !== 1) {
            throw new DomainException('Insufficient amount of coins.');
        }


        // 2. Przygotowanie zapytania aktualizującego oferty SELL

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
        ");


        // 3. Przygotowanie zapytania zapisującego transakcje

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
            :sell_order_id,
            NULL,
            :seller_id,
            :buyer_id,
            :amount,
            :price
        )
        ");


        // 4. Realizacja wszystkich wybranych ofert

        foreach ($offers as $offer) {

            $amount = (int)$offer['amount_to_buy'];

            $stmtOrder -> execute([
                'amount_filled' => $amount,
                'amount_claimable' => $amount,
                'amount_status' => $amount,
                'amount_ended' => $amount,
                'order_id' => (int)$offer['sell_order_id']
            ]);

            if ($stmtOrder -> rowCount() !== 1) {
                throw new RuntimeException('Failed to update the offer.');
            }

            $stmtTrade -> execute([
                'sell_order_id' => (int)$offer['sell_order_id'],
                'seller_id' => (int)$offer['seller_id'],
                'buyer_id' => $buyerId,
                'amount' => $amount,
                'price' => (int)$offer['price']
            ]);
        }


        // 5. Dodanie zakupionych przedmiotów do ekwipunku

        $stmtItems = $pdo -> prepare("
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

        $stmtItems -> execute([
            'player_id' => $buyerId,
            'item_id' => $itemId,
            'amount' => $totalQuantity
        ]);


        // 6. Zatwierdzenie transakcji

        $pdo -> commit();

    }
    catch (Throwable $e) {

        if ($pdo -> inTransaction()) {
            $pdo -> rollBack();
        }

        throw $e;
    }
}
