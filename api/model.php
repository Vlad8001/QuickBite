<?php
// Математичні моделі системи QuickBite.
//
// 1) Прогноз часу готовності замовлення:
//        T = ⌈ T_q + T_own ⌉
//    T_own = max(t_i) + δ · (Q − 1)        — власний час приготування замовлення
//        t_i — норматив приготування i-ї позиції, хв; Q — загальна кількість одиниць;
//        δ   — додатковий час на кожну додаткову одиницю, хв (налаштування extra_item_minutes)
//    T_q   = (Σ r_k) / N                  — час очікування в черзі кухні
//        r_k — залишок часу k-го активного замовлення:
//              «нове»       → r_k = T_own,k
//              «готується»  → r_k = max(0, T_own,k − τ_k), τ_k — хв від початку приготування
//        N   — кількість кухарів на зміні (налаштування cooks_count)
//
// 2) ABC-аналіз продажів: позиції сортуються за виручкою за спаданням,
//    накопичена частка c_j = Σ_{m≤j} R_m / Σ R; позиція j належить до класу A, якщо
//    c_{j−1} < 80 %, до B — якщо c_{j−1} < 95 %, інакше до C (c_0 = 0).

// Власний час приготування замовлення; $items — масив ['prep' => t_i, 'qty' => q_i]
function own_prep_minutes(array $items, float $delta): float
{
    if (!$items) return 0.0;
    $maxPrep = max(array_map(fn($i) => (float)$i['prep'], $items));
    $units   = array_sum(array_map(fn($i) => (int)$i['qty'], $items));
    return round($maxPrep + $delta * max(0, $units - 1), 1);
}

// Залишок часу активного замовлення
function remaining_minutes(string $status, float $ownMinutes, ?float $minutesSinceCooking): float
{
    if ($status === 'new') return $ownMinutes;
    if ($status === 'cooking') return max(0.0, $ownMinutes - (float)$minutesSinceCooking);
    return 0.0;
}

// Час очікування в черзі
function queue_minutes(array $remaining, int $cooks): float
{
    return array_sum($remaining) / max(1, $cooks);
}

// Прогноз часу готовності, хв (округлення вгору)
function estimate_minutes(float $queue, float $own): int
{
    return (int)ceil($queue + $own);
}

// ABC-аналіз: $revenue — [назва => виручка]; повертає [назва => ['revenue','share','cum','class']]
function abc_analysis(array $revenue): array
{
    arsort($revenue);
    $total = array_sum($revenue);
    $cum = 0.0;
    $result = [];
    foreach ($revenue as $name => $r) {
        $share = $total > 0 ? $r / $total : 0;
        $prevCum = $cum;
        $cum += $share;
        // позиція належить до класу, у межі якого потрапляє початок її частки
        $class = $prevCum < 0.80 ? 'A' : ($prevCum < 0.95 ? 'B' : 'C');
        $result[$name] = ['revenue' => round($r, 2), 'share' => round($share, 4), 'cum' => round($cum, 4), 'class' => $class];
    }
    return $result;
}
