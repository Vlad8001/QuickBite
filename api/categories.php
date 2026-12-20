<?php
// Категорії меню.
// GET    api/categories.php          — список категорій з кількістю позицій
// POST   api/categories.php          — (адміністратор) створити {name, icon?, sort_order?}
// PUT    api/categories.php?id=N     — (адміністратор) змінити
// DELETE api/categories.php?id=N     — (адміністратор) видалити порожню категорію
require_once __DIR__ . '/helpers.php';

$id = (int)get_param('id', '0');

function validate_category(array $d): array
{
    $name = trim((string)($d['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 60) json_error('Назва категорії обовʼязкова (до 60 символів)');
    $icon = trim((string)($d['icon'] ?? '🍽'));
    $sort = filter_var($d['sort_order'] ?? 0, FILTER_VALIDATE_INT);
    return [$name, $icon === '' ? '🍽' : mb_substr($icon, 0, 4), $sort === false ? 0 : $sort];
}

switch ($_SERVER['REQUEST_METHOD']) {
    case 'GET':
        json_response(db()->query('SELECT c.*, COUNT(m.id) AS items FROM categories c
                                   LEFT JOIN menu_items m ON m.category_id = c.id
                                   GROUP BY c.id ORDER BY c.sort_order, c.name')->fetchAll());

    case 'POST':
        require_staff(['admin']);
        $c = validate_category(input());
        $st = db()->prepare('SELECT id FROM categories WHERE name = ?');
        $st->execute([$c[0]]);
        if ($st->fetch()) json_error('Така категорія вже існує', 409);
        db()->prepare('INSERT INTO categories (name, icon, sort_order) VALUES (?, ?, ?)')->execute($c);
        json_response(['id' => (int)db()->lastInsertId(), 'name' => $c[0], 'icon' => $c[1], 'sort_order' => $c[2]], 201);

    case 'PUT':
        require_staff(['admin']);
        $c = validate_category(input());
        $st = db()->prepare('SELECT id FROM categories WHERE name = ? AND id <> ?');
        $st->execute([$c[0], $id]);
        if ($st->fetch()) json_error('Така категорія вже існує', 409);
        $st = db()->prepare('UPDATE categories SET name = ?, icon = ?, sort_order = ? WHERE id = ?');
        $st->execute([...$c, $id]);
        $chk = db()->prepare('SELECT id FROM categories WHERE id = ?');
        $chk->execute([$id]);
        if (!$chk->fetch()) json_error('Категорію не знайдено', 404);
        json_response(['id' => $id, 'name' => $c[0], 'icon' => $c[1], 'sort_order' => $c[2]]);

    case 'DELETE':
        require_staff(['admin']);
        $st = db()->prepare('SELECT COUNT(*) FROM menu_items WHERE category_id = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) json_error('У категорії є позиції — спочатку перенесіть або видаліть їх', 409);
        $st = db()->prepare('DELETE FROM categories WHERE id = ?');
        $st->execute([$id]);
        if ($st->rowCount() === 0) json_error('Категорію не знайдено', 404);
        json_response(['ok' => true]);

    default:
        json_error('Метод не підтримується', 405);
}
