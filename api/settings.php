<?php
// Налаштування закладу (лише адміністратор).
// GET api/settings.php                       — поточні налаштування
// PUT api/settings.php {cooks_count, extra_item_minutes}
require_once __DIR__ . '/helpers.php';

require_staff(['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'PUT') {
    $d = input();
    $cooks = filter_var($d['cooks_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 20]]);
    $extra = filter_var($d['extra_item_minutes'] ?? null, FILTER_VALIDATE_FLOAT);
    if ($cooks === false) json_error('Кількість кухарів — від 1 до 20');
    if ($extra === false || $extra < 0 || $extra > 10) json_error('Додатковий час — від 0 до 10 хв');
    $st = db()->prepare('REPLACE INTO settings (name, value) VALUES (?, ?)');
    $st->execute(['cooks_count', (string)$cooks]);
    $st->execute(['extra_item_minutes', (string)$extra]);
} elseif ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_error('Метод не підтримується', 405);
}

json_response([
    'cooks_count'        => (int)setting('cooks_count', '2'),
    'extra_item_minutes' => (float)setting('extra_item_minutes', '0.5'),
]);
