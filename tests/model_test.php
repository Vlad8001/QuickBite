<?php
// Модульні тести математичних моделей (api/model.php).
// Запуск: php tests/model_test.php
require __DIR__ . '/../api/model.php';

$fail = 0; $n = 0;
function check(string $id, string $name, $got, $expected): void
{
    global $fail, $n;
    $n++;
    $ok = is_float($expected) ? abs($got - $expected) < 0.001 : $got === $expected;
    if (!$ok) $fail++;
    printf("%s  %s  %-52s отримано: %s, очікувалось: %s\n", $ok ? 'PASS' : 'FAIL', $id, $name,
        json_encode($got, JSON_UNESCAPED_UNICODE), json_encode($expected, JSON_UNESCAPED_UNICODE));
}

// --- Модель прогнозу часу готовності ---
check('M01', 'T_own: одна позиція (9 хв)', own_prep_minutes([['prep' => 9, 'qty' => 1]], 0.5), 9.0);
check('M02', 'T_own: 9, 4×2, 1×2 хв → 9 + 0,5·4', own_prep_minutes([['prep' => 9, 'qty' => 1], ['prep' => 4, 'qty' => 2], ['prep' => 1, 'qty' => 2]], 0.5), 11.0);
check('M03', 'T_own: порожнє замовлення', own_prep_minutes([], 0.5), 0.0);
check('M04', 'r_k: нове замовлення = T_own', remaining_minutes('new', 8.0, null), 8.0);
check('M05', 'r_k: готується 3 хв із 8', remaining_minutes('cooking', 8.0, 3.0), 5.0);
check('M06', 'r_k: готується довше нормативу → 0', remaining_minutes('cooking', 8.0, 12.0), 0.0);
check('M07', 'T_q: (8 + 5 + 3) / 2 кухарі', queue_minutes([8, 5, 3], 2), 8.0);
check('M08', 'T_q: порожня черга', queue_minutes([], 2), 0.0);
check('M09', 'T = ⌈8 + 11⌉', estimate_minutes(8.0, 11.0), 19);
check('M10', 'T = ⌈2,5 + 6,1⌉ (округлення вгору)', estimate_minutes(2.5, 6.1), 9);

// --- ABC-аналіз ---
$abc = abc_analysis(['Бургер' => 5000, 'Фрі' => 2500, 'Кола' => 1500, 'Салат' => 600, 'Пончик' => 400]);
check('M11', 'ABC: найбільша виручка — клас A', $abc['Бургер']['class'], 'A');
check('M12', 'ABC: накопичена частка 2-ї позиції 75 %', $abc['Фрі']['cum'], 0.75);
check('M13', 'ABC: позиція, що перетинає 80 %, — A', $abc['Кола']['class'], 'A');
check('M14', 'ABC: накопичено 90 % до позиції → B', $abc['Салат']['class'], 'B');
check('M15', 'ABC: накопичено 96 % до позиції → C', $abc['Пончик']['class'], 'C');
check('M16', 'ABC: сума часток = 1', array_sum(array_column($abc, 'share')), 1.0);

echo "-----\nПройдено: " . ($n - $fail) . " з $n\n";
exit($fail ? 1 : 0);
