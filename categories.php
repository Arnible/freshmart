<?php
/** /api/categories — shop departments used by the till tabs and reports. */

function category_schema($partial = false) {
    return [
        'name'        => ['type' => 'string', 'trim' => true, 'min' => 2, 'max' => 80, 'required' => !$partial, 'message' => 'Department name is required'],
        'description' => ['type' => 'string', 'trim' => true, 'max' => 255, 'nullable' => true],
        'sort_order'  => ['type' => 'int', 'min' => 0, 'default' => 0],
        'is_active'   => ['type' => 'int', 'min' => 0, 'max' => 1],
    ];
}

function route_categories($method, $rest, $body) {
    authenticate();

    if (count($rest) === 0) {
        if ($method === 'GET') {
            $active = (string) ($_GET['active'] ?? '');
            $rows = all(
                "SELECT c.*,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id) AS product_count,
                    (SELECT COUNT(*) FROM products p WHERE p.category_id = c.id AND p.is_active = 1) AS active_product_count
                 FROM categories c
                 WHERE (? = '' OR c.is_active = ?)
                 ORDER BY c.sort_order, c.name", [$active, (int) $active]);
            json_out(['data' => $rows]);
        }
        if ($method === 'POST') {
            require_admin();
            $b = validate($body, category_schema(false));
            q('INSERT INTO categories (name, description, sort_order) VALUES (?, ?, ?)',
                [$b['name'], $b['description'] ?? null, $b['sort_order'] ?? 0]);
            $created = one('SELECT * FROM categories WHERE id = ?', [last_id()]);
            audit('create', 'category', $created['id'], null, $created);
            json_out($created, 201);
        }
    }

    if (isset($rest[0]) && ctype_digit((string) $rest[0]) && count($rest) === 1) {
        $id = (int) $rest[0];
        $before = one('SELECT * FROM categories WHERE id = ?', [$id]);
        if (!$before) error_out('Department not found', 404);

        if ($method === 'PUT') {
            require_admin();
            $patch = validate($body, category_schema(true), true);
            $b = array_merge($before, $patch);
            q('UPDATE categories SET name = ?, description = ?, sort_order = ?, is_active = ? WHERE id = ?',
                [$b['name'], $b['description'] ?: null, $b['sort_order'],
                 array_key_exists('is_active', $patch) ? $patch['is_active'] : $before['is_active'], $id]);
            $after = one('SELECT * FROM categories WHERE id = ?', [$id]);
            audit('update', 'category', $id, $before, $after);
            json_out($after);
        }

        if ($method === 'DELETE') {
            require_admin();
            $used = (int) scalar('SELECT COUNT(*) FROM products WHERE category_id = ?', [$id]);
            if ($used > 0) {
                error_out("$used product(s) are still in this department — move them first, or deactivate the department instead", 400);
            }
            q('DELETE FROM categories WHERE id = ?', [$id]);
            audit('delete', 'category', $id, $before, null);
            json_out(['message' => 'Department deleted']);
        }
    }
}
