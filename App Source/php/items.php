<?php

function addImagePath($pdo, $items) {
    if (!$items) {
        return [];
    }

    // Get item categories

    $ids = array_column($items, 'id');
    $stmt = $pdo -> query("
        SELECT it.item_id, t.id, t.name, t.parent_id
        FROM item_tags it
        JOIN tags t ON t.id = it.tag_id
        WHERE t.type = 'CATEGORIES'
        AND it.item_id IN (" . implode(',', $ids) . ")
    ");

    $categories = [];

    foreach ($stmt -> fetchAll(PDO::FETCH_ASSOC) as $tag) {
        $categories[$tag['item_id']][$tag['parent_id'] ?? 0] = $tag;
    }

    // Build image paths

    foreach ($items as &$item) {
        $path = [];
        $parent = 0;

        while (isset($categories[$item['id']][$parent])) {
            $category = $categories[$item['id']][$parent];

            $path[] = strtolower(str_replace(' ', '_', $category['name']));
            $parent = $category['id'];
        }

        $item['img_path'] = $item['img_src'] !== null
            ? 'images/textures/' . implode('/', $path) . '/' . $item['img_src']
            : null;

        unset($item['img_src']);
    }

    unset($item);

    return $items;
}

function addItemRarity($pdo, $items) {
    if (!$items) {
        return [];
    }

    $ids = array_column($items, 'id');

    $stmt = $pdo -> query("
        SELECT it.item_id, t.name, t.color
        FROM item_tags it
        JOIN tags t ON t.id = it.tag_id
        WHERE t.type = 'RARITY'
        AND it.item_id IN (" . implode(',', $ids) . ")
    ");

    $rarities = [];

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rarities[$row['item_id']] = [
            'name' => $row['name'],
            'color' => $row['color']
        ];
    }

    foreach ($items as &$item) {
        $item['rarity'] = $rarities[$item['id']]['name'] ?? null;
        $item['color'] = $rarities[$item['id']]['color'] ?? null;
    }
    unset($item);

    return $items;
}

function addItemStats($pdo, $items) {
    if (!$items) {
        return [];
    }

    $ids = array_column($items, 'id');

    $stmt = $pdo -> query("
        SELECT
            item_id,
            SUM(original_amount - filled_amount) FILTER (WHERE type = 'SELL') AS supply,
            SUM(original_amount - filled_amount) FILTER (WHERE type = 'BUY') AS demand,
            MIN(price) FILTER (WHERE type = 'SELL') AS buy_price,
            MAX(price) FILTER (WHERE type = 'BUY') AS sell_price
            FROM offers
        WHERE item_id IN (" . implode(',', $ids) . ")
        AND status = 'ACTIVE'
        GROUP BY item_id
    ");

    $stats = [];

    foreach ($stmt -> fetchAll(PDO::FETCH_ASSOC) as $row) {
        $stats[$row['item_id']] = $row;
    }

    foreach ($items as &$item) {
        $itemStats = $stats[$item['id']] ?? [];

        $item['supply'] = $itemStats['supply'] ?? 0;
        $item['demand'] = $itemStats['demand'] ?? 0;
        $item['buy_price'] = $itemStats['buy_price'] ?? null;
        $item['sell_price'] = $itemStats['sell_price'] ?? null;
    }
    unset($item);

    return $items;
}

function getItems($pdo, $data) {
    if (!is_array($data['filters'] ?? []) ) {
        throw new InvalidArgumentException('Invalid filters');
    }

    // Build filters

    $filters = $data['filters'] ?? [];

    if (!is_array($filters) || array_filter($filters, fn($ids) =>
        !is_array($ids) || array_filter($ids, fn($id) =>
        filter_var($id, FILTER_VALIDATE_INT) === false || $id < 1
        )
    )) {
        throw new InvalidArgumentException('Invalid filters');
    }

    $joins = [];

    foreach ($filters as $ids) {
        if (empty($ids)) continue;

        $index = count($joins);

        $joins[] = "
            JOIN item_tags it$index
            ON it$index.item_id = i.id
            AND it$index.tag_id IN (" . implode(',', $ids) . ")
        ";
    }

    $stmt = $pdo -> query("
        SELECT DISTINCT i.id, i.name, i.glint, i.img_src
        FROM items i
        " . implode("\n", $joins) . "
        ORDER BY i.id
    ");

    return $stmt -> fetchAll(PDO::FETCH_ASSOC);
}

function getItemSuggestions($pdo, $data) {
    if (!is_string($data['suggestions'] ?? null) || trim($data['suggestions']) === '') {
        throw new InvalidArgumentException('Invalid suggestions');
    }

    $query = trim($data['suggestions']);

    $stmt = $pdo -> prepare("
        SELECT i.id, i.name, i.glint, i.img_src
        FROM items i
        WHERE i.name ILIKE :query
        ORDER BY i.id
        LIMIT 4
    ");

    $stmt -> execute(['query' => '%' . $query . '%']);

    $items = $stmt -> fetchAll(PDO::FETCH_ASSOC);

    return addImagePath($pdo, $items);
}

function searchItems($pdo, $data) {
    if (!is_string($data['search'] ?? null) || trim($data['search']) === '') {
        throw new InvalidArgumentException('Invalid search');
    }

    $query = trim($data['search']);

    $stmt = $pdo -> prepare("
        SELECT i.id, i.name, i.glint, i.img_src
        FROM items i
        WHERE i.name ILIKE :query
        ORDER BY i.id
    ");

    $stmt -> execute(['query' => '%' . $query . '%']);

    $items = $stmt -> fetchAll(PDO::FETCH_ASSOC);

    $items = addImagePath($pdo, $items);
    return  addItemStats($pdo, $items);
}
