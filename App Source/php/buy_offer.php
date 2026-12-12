<?php

function prepareBuyOffer(
    PDO $pdo,
    int $playerId,
    int $itemId,
    int $quantity,
    int $price
): array {

    if (
        $quantity <= 0 ||
        $price <= 0 ||
        $quantity > 2147483647 ||
        $price > 2147483647
    ) {
        throw new InvalidArgumentException('Invalid quantity or price.');
    }

    if ($quantity > intdiv(PHP_INT_MAX, $price)) {
        throw new InvalidArgumentException('Reserved amount is too large.');
    }

    $reservedCoins = $quantity * $price;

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

    $canAfford = $coins >= $reservedCoins;

    return [
        'quantity' => $quantity,
        'price' => $price,
        'reserved_coins' => $reservedCoins,
        'coins' => $coins,
        'can_afford' => $canAfford
    ];
}


function executeBuyOffer(
    PDO $pdo,
    array $plan,
    int $buyerId,
    int $itemId
): void {

    $quantity = (int)$plan['quantity'];
    $price = (int)$plan['price'];
    $reservedCoins = (int)$plan['reserved_coins'];

    if (!$plan['can_afford']) {
        throw new DomainException('Insufficient amount of coins.');
    }

    if (
        $quantity <= 0 ||
        $price <= 0 ||
        $reservedCoins <= 0 ||
        $quantity > intdiv(PHP_INT_MAX, $price) ||
        $reservedCoins !== $quantity * $price
    ) {
        throw new RuntimeException('Invalid Buy Offer plan.');
    }

    $pdo -> beginTransaction();

    try {

        $stmtPurse = $pdo -> prepare("
            UPDATE purses
            SET coins = coins - :reserved_coins
            WHERE player_id = :buyer_id
            AND coins >= :required_coins
        ");

        $stmtPurse -> execute([
            'reserved_coins' => $reservedCoins,
            'buyer_id' => $buyerId,
            'required_coins' => $reservedCoins
        ]);

        if ($stmtPurse -> rowCount() !== 1) {
            throw new DomainException('Insufficient amount of coins.');
        }

        $stmtOrder = $pdo -> prepare("
            INSERT INTO offers (
                type,
                item_id,
                original_amount,
                filled_amount,
                unclaimed_amount,
                player_id,
                price,
                status
            )
            VALUES (
                'BUY',
                :item_id,
                :quantity,
                0,
                0,
                :buyer_id,
                :price,
                'ACTIVE'
            )
        ");

        $stmtOrder -> execute([
            'item_id' => $itemId,
            'quantity' => $quantity,
            'buyer_id' => $buyerId,
            'price' => $price
        ]);

        $pdo -> commit();
    }
    catch (Throwable $e) {

        if ($pdo -> inTransaction()) {
            $pdo -> rollBack();
        }

        throw $e;
    }
}
