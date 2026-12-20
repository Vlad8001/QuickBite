<?php
// Статистика продажів (лише адміністратор).
// GET api/stats.php?days=14
//
// Показники за період (без скасованих замовлень):
//   Виручка R = Σ total;   Середній чек = R / кількість замовлень
//   Фактичний час готовності = ready_at − created_at, хв
//   Похибка прогнозу MAE = (1/n) · Σ |T_факт − T_прогноз|
//   Частка вчасних = частка замовлень, де T_факт ≤ T_прогноз
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/model.php';

require_staff(['admin']);
$days = (int)get_param('days', '14');
if ($days < 1 || $days > 365) json_error('Період — від 1 до 365 днів');
$from = date('Y-m-d', strtotime('-' . ($days - 1) . ' day'));
$pdo = db();

// Зведені показники
$st = $pdo->prepare("SELECT
        COALESCE(SUM(status <> 'cancelled'), 0)                             AS orders,
        COALESCE(SUM(status = 'cancelled'), 0)                              AS cancelled,
        COALESCE(SUM(CASE WHEN status <> 'cancelled' THEN total END), 0)    AS revenue,
        AVG(CASE WHEN ready_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, created_at, ready_at) / 60 END) AS avg_actual,
        AVG(CASE WHEN ready_at IS NOT NULL THEN ABS(TIMESTAMPDIFF(SECOND, created_at, ready_at) / 60 - estimated_minutes) END) AS mae,
        AVG(CASE WHEN ready_at IS NOT NULL THEN TIMESTAMPDIFF(SECOND, created_at, ready_at) / 60 <= estimated_minutes END) AS on_time
      FROM orders WHERE created_at >= ?");
$st->execute([$from]);
$s = $st->fetch();
$orders = (int)$s['orders'];
$summary = [
    'orders'      => $orders,
    'cancelled'   => (int)$s['cancelled'],
    'revenue'     => round((float)$s['revenue'], 2),
    'avg_check'   => $orders ? round((float)$s['revenue'] / $orders, 2) : 0,
    'avg_actual_minutes' => $s['avg_actual'] === null ? null : round((float)$s['avg_actual'], 1),
    'mae_minutes' => $s['mae'] === null ? null : round((float)$s['mae'], 1),
    'on_time_rate'=> $s['on_time'] === null ? null : round((float)$s['on_time'], 3),
];

// Виручка по днях
$st = $pdo->prepare("SELECT DATE(created_at) d, COUNT(*) n, SUM(total) r FROM orders
                      WHERE created_at >= ? AND status <> 'cancelled' GROUP BY DATE(created_at)");
$st->execute([$from]);
$map = [];
foreach ($st->fetchAll() as $r) $map[$r['d']] = $r;
$daily = [];
for ($i = $days - 1; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i day"));
    $daily[] = ['date' => $d, 'orders' => (int)($map[$d]['n'] ?? 0), 'revenue' => round((float)($map[$d]['r'] ?? 0), 2)];
}

// Навантаження по годинах доби (пікові години)
$st = $pdo->prepare("SELECT HOUR(created_at) h, COUNT(*) n FROM orders
                      WHERE created_at >= ? AND status <> 'cancelled' GROUP BY HOUR(created_at)");
$st->execute([$from]);
$hours = array_fill(0, 24, 0);
foreach ($st->fetchAll() as $r) $hours[(int)$r['h']] = (int)$r['n'];

// Продажі за позиціями + ABC-аналіз
$st = $pdo->prepare("SELECT m.name, m.icon, SUM(oi.quantity) qty, SUM(oi.quantity * oi.unit_price) revenue
                       FROM order_items oi JOIN orders o ON o.id = oi.order_id JOIN menu_items m ON m.id = oi.menu_item_id
                      WHERE o.created_at >= ? AND o.status <> 'cancelled'
                   GROUP BY m.id ORDER BY revenue DESC");
$st->execute([$from]);
$rows = $st->fetchAll();
$abc = abc_analysis(array_column(array_map(fn($r) => [$r['name'], (float)$r['revenue']], $rows), 1, 0));
$items = array_map(fn($r) => [
    'name' => $r['name'], 'icon' => $r['icon'], 'qty' => (int)$r['qty'],
] + $abc[$r['name']], $rows);

// Частки типів замовлень
$st = $pdo->prepare("SELECT order_type, COUNT(*) n FROM orders WHERE created_at >= ? AND status <> 'cancelled' GROUP BY order_type");
$st->execute([$from]);
$types = ['dine_in' => 0, 'takeaway' => 0];
foreach ($st->fetchAll() as $r) $types[$r['order_type']] = (int)$r['n'];

json_response(['summary' => $summary, 'daily' => $daily, 'hours' => $hours, 'items' => $items, 'types' => $types]);
