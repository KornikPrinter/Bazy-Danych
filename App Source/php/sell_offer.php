<?php

function prepareSellOffer(
    PDO $pdo,
    int $playerId,
    int $itemId,
    int $quantity,
    int $price
): array {

    if ($quantity <= 0) {
        throw new InvalidArgumentException('Quantity must be greater than zero.');
    }

    if ($price <= 0) {
        throw new InvalidArgumentException('Price must be greater than zero.');
    }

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

    $inventoryAmount = (int)$stmt -> fetchColumn();

    $canAfford = $inventoryAmount >= $quantity;

    return [
        'quantity' => $quantity,
        'price' => $price,
        'total_value' => $quantity * $price,
        'inventory_amount' => $inventoryAmount,
        'can_afford' => $canAfford
    ];
}


function executeSellOffer(
    PDO $pdo,
    array $plan,
    int $sellerId,
    int $itemId
): void {

    $quantity = (int)($plan['quantity'] ?? 0);
    $price = (int)($plan['price'] ?? 0);

    if (!$plan['can_afford']) {
        throw new DomainException('Insufficient amount in inventory.');
    }

    if ($quantity <= 0 || $price <= 0) {
        throw new RuntimeException('Invalid sell offer plan.');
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
            'amount' => $quantity,
            'seller_id' => $sellerId,
            'item_id' => $itemId,
            'required_amount' => $quantity
        ]);

        if ($stmtItems -> rowCount() !== 1) {
            throw new DomainException(
                'Insufficient amount in inventory.'
            );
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
                'SELL',
                :item_id,
                :original_amount,
                0,
                0,
                :seller_id,
                :price,
                'ACTIVE'
            )
        ");

        $stmtOrder -> execute([
            'item_id' => $itemId,
            'original_amount' => $quantity,
            'seller_id' => $sellerId,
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
