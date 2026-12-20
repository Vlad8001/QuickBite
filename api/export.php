<?php
// Експорт замовлень у CSV (лише адміністратор).
// GET api/export.php?days=14
require_once __DIR__ . '/helpers.php';

require_staff(['admin']);
$days = (int)get_param('days', '14');
if ($days < 1 || $days > 365) json_error('Період — від 1 до 365 днів');
$from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));

$st = db()->prepare("SELECT o.number, o.created_at, o.customer_name, o.order_type, o.status, o.total,
                            o.estimated_minutes,
                            ROUND(TIMESTAMPDIFF(SECOND, o.created_at, o.ready_at) / 60, 1) AS actual_minutes,
                            (SELECT GROUP_CONCAT(CONCAT(m.name, ' ×', oi.quantity) ORDER BY m.name SEPARATOR ', ')
                               FROM order_items oi JOIN menu_items m ON m.id = oi.menu_item_id
                              WHERE oi.order_id = o.id) AS items
                       FROM orders o WHERE o.created_at >= ? ORDER BY o.created_at");
$st->execute([$from]);

$types = ['dine_in' => 'У закладі', 'takeaway' => 'З собою'];
$statuses = ['new' => 'Нове', 'cooking' => 'Готується', 'ready' => 'Готове', 'completed' => 'Видано', 'cancelled' => 'Скасовано'];

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="quickbite_orders_' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // BOM для коректної кирилиці в Excel
fputcsv($out, ['№', 'Дата і час', 'Клієнт', 'Тип', 'Статус', 'Склад', 'Сума, грн', 'Прогноз, хв', 'Факт, хв'], ';');
foreach ($st->fetchAll() as $r) {
    fputcsv($out, [
        $r['number'], $r['created_at'], $r['customer_name'], $types[$r['order_type']], $statuses[$r['status']],
        $r['items'], str_replace('.', ',', $r['total']), $r['estimated_minutes'],
        $r['actual_minutes'] === null ? '—' : str_replace('.', ',', $r['actual_minutes']),
    ], ';');
}
fclose($out);
