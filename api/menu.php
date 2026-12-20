<?php
// Меню закладу.
// GET    api/menu.php              — публічне меню: категорії з доступними позиціями
// GET    api/menu.php?all=1        — (адміністратор) усі позиції, включно зі стоп-листом
// POST   api/menu.php              — (адміністратор) створити позицію
// PUT    api/menu.php?id=N         — (адміністратор) змінити позицію (можна частково)
// DELETE api/menu.php?id=N         — (адміністратор) видалити, якщо позицію ще не замовляли
require_once __DIR__ . '/helpers.php';

$method = $_SERVER['REQUEST_METHOD'];
$id     = (int)get_param('id', '0');

function find_item(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM menu_items WHERE id = ?');
    $st->execute([$id]);
    $row = $st->fetch();
    return $row ? format_item($row) : null;
}

function format_item(array $r): array
{
    $r['price'] = (float)$r['price'];
    $r['is_available'] = (bool)$r['is_available'];
    return $r;
}

// Перевірка полів позиції меню
function validate_item(array $d): array
{
    $name = trim((string)($d['name'] ?? ''));
    if ($name === '' || mb_strlen($name) > 100) json_error('Назва позиції обовʼязкова (до 100 символів)');

    $price = filter_var($d['price'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($price === false || $price <= 0 || $price > 100000) json_error('Ціна має бути додатним числом');

    $prep = filter_var($d['prep_minutes'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 120]]);
    if ($prep === false) json_error('Час приготування — ціле число від 1 до 120 хв');

    $cat = filter_var($d['category_id'] ?? null, FILTER_VALIDATE_INT);
    $st = db()->prepare('SELECT id FROM categories WHERE id = ?');
    $st->execute([(int)$cat]);
    if ($cat === false || !$st->fetch()) json_error('Категорію не знайдено', 404);

    $icon = trim((string)($d['icon'] ?? '🍔'));
    return [
        'category_id'  => $cat,
        'name'         => $name,
        'description'  => trim((string)($d['description'] ?? '')) ?: null,
        'price'        => round($price, 2),
        'prep_minutes' => $prep,
        'icon'         => $icon === '' ? '🍔' : mb_substr($icon, 0, 4),
        'is_available' => !empty($d['is_available']) ? 1 : 0,
    ];
}

switch ($method) {

    case 'GET':
        $all = get_param('all') === '1';
        if ($all) require_staff(['admin']);

        $cats = db()->query('SELECT id, name, icon FROM categories ORDER BY sort_order, name')->fetchAll();
        $sql = 'SELECT * FROM menu_items' . ($all ? '' : ' WHERE is_available = 1') . ' ORDER BY name';
        $items = array_map('format_item', db()->query($sql)->fetchAll());

        foreach ($cats as &$c) {
            $c['items'] = array_values(array_filter($items, fn($i) => (int)$i['category_id'] === (int)$c['id']));
        }
        unset($c);
        // публічно не показуємо порожні категорії
        if (!$all) $cats = array_values(array_filter($cats, fn($c) => $c['items']));
        json_response($cats);

    case 'POST':
        require_staff(['admin']);
        $i = validate_item(input() + ['is_available' => 1]);
        $st = db()->prepare('INSERT INTO menu_items (category_id, name, description, price, prep_minutes, icon, is_available)
                             VALUES (?, ?, ?, ?, ?, ?, ?)');
        $st->execute(array_values($i));
        json_response(find_item((int)db()->lastInsertId()), 201);

    case 'PUT':
        require_staff(['admin']);
        $old = find_item($id);
        if (!$old) json_error('Позицію не знайдено', 404);
        $i = validate_item(array_merge($old, input()));   // часткове оновлення
        $st = db()->prepare('UPDATE menu_items SET category_id = ?, name = ?, description = ?, price = ?,
                             prep_minutes = ?, icon = ?, is_available = ? WHERE id = ?');
        $st->execute([...array_values($i), $id]);
        json_response(find_item($id));

    case 'DELETE':
        require_staff(['admin']);
        // позицію, яку вже замовляли, не видаляємо — інакше зникне історія продажів
        $st = db()->prepare('SELECT COUNT(*) FROM order_items WHERE menu_item_id = ?');
        $st->execute([$id]);
        if ((int)$st->fetchColumn() > 0) json_error('Позицію вже замовляли — її можна лише поставити в стоп-лист', 409);
        $st = db()->prepare('DELETE FROM menu_items WHERE id = ?');
        $st->execute([$id]);
        if ($st->rowCount() === 0) json_error('Позицію не знайдено', 404);
        json_response(['ok' => true]);

    default:
        json_error('Метод не підтримується', 405);
}
