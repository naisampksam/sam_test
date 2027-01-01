<?php
// Unit tests: the app's calculations and rules on their own (no pages, no browser).
// Run from the app folder with a TEST database in config.php:  php tests/unit/run.php
declare(strict_types=1);

$_SERVER['HTTP_HOST'] = 'localhost';
$root = dirname(__DIR__, 2);
require $root . '/inc/bootstrap.php';
require $root . '/inc/orders.php';
require $root . '/inc/billing.php';
require $root . '/inc/label.php';
require $root . '/inc/tasks.php';
require $root . '/inc/staff_links.php';
define('LOOMA_ATT_CORE', true);
require $root . '/attendance/includes/class-looma-time.php';
require $root . '/attendance/includes/class-looma-calc.php';

$fails = 0;
$count = 0;
function t(string $name, bool $ok, $got = null): void
{
    global $fails, $count;
    $count++;
    echo ($ok ? 'PASS ' : 'FAIL ') . $name . ($ok || $got === null ? '' : '  → got ' . json_encode($got, JSON_UNESCAPED_UNICODE)) . "\n";
    if (!$ok) {
        $fails++;
    }
}
$near = fn($a, $b) => abs((float)$a - (float)$b) < 0.011;

// ---------------------------------------------------------------- money: words, bills, labels
t('amount in words: 1250', amount_in_words(1250) === 'One Thousand Two Hundred Fifty Rupees Only', amount_in_words(1250));
t('amount in words: zero', amount_in_words(0) === 'Zero Rupees Only');
t('amount in words: crore / lakh', amount_in_words(12345678) === 'One Crore Twenty Three Lakh Forty Five Thousand Six Hundred Seventy Eight Rupees Only', amount_in_words(12345678));
t('amount in words: rounds paise', amount_in_words(99.6) === 'One Hundred Rupees Only', amount_in_words(99.6));
$cod = cod_line(['payment_type' => 'cod', 'cod_amount' => 1178]);
t('COD line: amount in figures and words', str_starts_with($cod, 'COD - 1178 (') && str_ends_with($cod, ' Rupees Only)'), $cod);
t('COD line: none for prepaid', cod_line(['payment_type' => 'prepaid', 'cod_amount' => 500]) === '');
t('COD line: none for zero', cod_line(['payment_type' => 'cod', 'cod_amount' => 0]) === '');

[$lines, $b] = compute_bill([['qty' => 10, 'rate' => 100, 'gst_rate' => 5]], 0, 100, false, 5);
t('bill: taxable before GST', $near($b['taxable'], 1000), $b);
t('bill: 5% GST on goods + 5% on shipping', $near($b['tax_total'], 55), $b['tax_total']);
t('bill: CGST + SGST split in half (same state)', $near($b['cgst'], 27.5) && $near($b['sgst'], 27.5) && $near($b['igst'], 0));
t('bill: total = taxable + tax + shipping, rounded', $b['total'] == 1155, $b['total']);
[, $b] = compute_bill([['qty' => 10, 'rate' => 100, 'gst_rate' => 5]], 0, 100, true, 5);
t('bill: other state → IGST only', $near($b['igst'], 55) && $near($b['cgst'], 0), $b);
[, $b] = compute_bill([['qty' => 10, 'rate' => 100, 'gst_rate' => 5]], 100, 0, false, 5);
t('bill: discount lowers the taxable value', $near($b['taxable'], 900) && $near($b['tax_total'], 45), $b);
[, $b] = compute_bill([['qty' => 1, 'rate' => 100, 'gst_rate' => 5]], 500, 0, false, 5);
t('bill: discount never above the subtotal', $near($b['discount'], 100) && $b['total'] == 0, $b);
[, $b] = compute_bill([['qty' => 2, 'rate' => 50, 'gst_rate' => 5], ['qty' => 1, 'rate' => 1000, 'gst_rate' => 12]], 0, 0, false, 5);
t('bill: tax grouped by rate', count($b['by_rate']) === 2 && $near($b['tax_total'], 5 + 120), $b['by_rate']);
[, $b] = compute_bill([['qty' => 1, 'rate' => 100, 'gst_rate' => 5]], 0, 100, false, 0);
t('bill: old bills without GST on shipping keep their total', $near($b['ship_tax'], 0) && $b['total'] == 205, $b['total']);
t('neck label: ₹10 each for 1–9 pieces', neck_label_price(9) == 10, neck_label_price(9));
t('neck label: ₹5 each for 10 or more', neck_label_price(10) == 5 && neck_label_price(50) == 5);
t('order number format', order_no(12) === 'LA00012', order_no(12));

// ---------------------------------------------------------------- work score
$s = work_points(['orders' => 1, 'orders_tees' => 10, 'processed' => 1, 'processed_tees' => 10, 'printed' => 10, 'printed_late' => 2,
    'packed' => 1, 'shipped' => 1, 'done_given' => 1]);
t('points: order created = 5 + 1 per T-shirt (10 T-shirts → 15)', $near($s['lines']['order']['points'] + $s['lines']['order_pc']['points'], 15));
t('points: print processed = 1 + 0.5 per T-shirt (→ 6)', $near($s['lines']['processed']['points'] + $s['lines']['processed_pc']['points'], 6));
t('points: printed 1 per piece, late work half (8 + 2×0.5 = 9)', $near($s['lines']['printed']['points'], 9), $s['lines']['printed']);
t('points: packed 1, shipped 0', $near($s['lines']['packed']['points'], 1) && $near($s['lines']['shipped']['points'], 0));
t('points: task given by someone else = 10', $near($s['lines']['task']['points'], 10));
t('points: total', $s['total'] === 41, $s['total']);
t('points: nothing done = 0', work_points([])['total'] === 0);
$s2 = work_points(['done' => 3, 'done_given' => 0]);
t('points: own tasks earn nothing', $s2['total'] === 0, $s2['total']);

// ---------------------------------------------------------------- task pages: cleaning what is typed
$c = block_html_clean('<script>alert(1)</script><b onclick="x()">hi</b> <a href="javascript:alert(1)">bad</a> <a href="https://looma.example/x">ok</a>');
t('page text: scripts removed with what is inside them', !str_contains($c, '<script') && !str_contains($c, 'alert(1)') && !str_contains($c, 'onclick'), $c);
t('page text: styles and frames dropped', block_html_clean('a<style>body{}</style><iframe src="x">y</iframe>b') === 'ab', block_html_clean('a<style>body{}</style><iframe src="x">y</iframe>b'));
t('page text: javascript: links become plain text', str_contains($c, 'bad') && !str_contains($c, 'javascript:'), $c);
t('page text: https links kept, opened in a new tab', str_contains($c, '<a href="https://looma.example/x" target="_blank" rel="noopener">ok</a>'), $c);
t('page text: bold kept, attributes dropped', str_contains($c, '<b>hi</b>'), $c);
t('page text: plain text escaped', block_html_clean('a < b & c') === 'a &lt; b &amp; c', block_html_clean('a < b & c'));
t('page text: line breaks kept', block_html_clean('one<br>two<div>three</div>') === 'one<br>two<br>three', block_html_clean('one<br>two<div>three</div>'));
$p = block_props_clean(['links' => [['u' => 'ftp://x', 't' => 'no'], ['u' => 'https://ok.example', 't' => 'yes']], 'imgs' => ['../../etc/passwd', '2026/10/' . str_repeat('a', 24) . '.jpg'],
    'ind' => 9, 'sec' => 99999, 'color' => 'neon', 'done' => 1, 'conn' => [['k' => 'order', 'id' => 5], ['k' => 'user', 'id' => 1]]]);
t('line extras: only http(s) links', count($p['links']) === 1 && $p['links'][0]['u'] === 'https://ok.example', $p['links'] ?? null);
t('line extras: only image files of the app (no paths outside)', $p['imgs'] === ['2026/10/' . str_repeat('a', 24) . '.jpg'], $p['imgs'] ?? null);
t('line extras: indent max 4, timing max 1 hour, colour from the list', $p['ind'] === 4 && $p['sec'] == 3600 && !isset($p['color']), $p);
t('line extras: connect only orders and tasks', count($p['conn']) === 1 && $p['conn'][0]['k'] === 'order', $p['conn'] ?? null);
$d = details_blocks("# Title\n- one\n[] buy fabric\nplain line\n\n");
t('typed details become page lines', array_column($d, 'type') === ['h2', 'bullet', 'todo', 'p'] && $d[2]['html'] === 'buy fabric', $d);

// ---------------------------------------------------------------- teams and access
t('team: production job → Production team', task_team(['job' => 'production', 'role' => 'staff', 'caps' => []]) === 'production');
foreach (['video_editor', 'marketing', 'design', 'other'] as $j) {
    t("team: $j → Creative team", task_team(['job' => $j, 'role' => 'staff', 'caps' => []]) === 'creative');
}
t('creative staff get the task workspace', task_page_cap(['job' => 'video_editor', 'role' => 'staff', 'caps' => []]));
t('production staff get the production task screen', !task_page_cap(['job' => 'production', 'role' => 'staff', 'caps' => []]));
t('admin is never tracked', !perf_tracked(['role' => 'admin', 'track_perf' => 1]));
t('staff tracked unless switched off', perf_tracked(['role' => 'staff', 'track_perf' => 1]) && !perf_tracked(['role' => 'staff', 'track_perf' => 0]));
$_COOKIE['looma_theme'] = 'dark';
t('theme: dark from the cookie', theme_choice() === 'dark' && theme_attr() === ' data-theme="dark"');
$_COOKIE['looma_theme'] = '"><script>';
t('theme: anything else means Automatic', theme_choice() === 'auto' && theme_attr() === '');
unset($_COOKIE['looma_theme']);

// ---------------------------------------------------------------- staff links (attendance ↔ orders by name)
$users = [1 => ['name' => 'Faiz', 'username' => 'faiz'], 2 => ['name' => 'Rahul Kumar', 'username' => 'rahul'], 3 => ['name' => '', 'username' => 'nadeem'],
    4 => ['name' => 'Anu', 'username' => 'anu'], 5 => ['name' => 'Vyshnav', 'username' => 'vy']];
$people = ['p1' => ['id' => 'p1', 'name' => 'Fayis'], 'p2' => ['id' => 'p2', 'name' => 'Rahul  Kumar.'], 'p3' => ['id' => 'p3', 'name' => 'Nadeem Anshin'],
    'p4' => ['id' => 'p4', 'name' => 'Anu A'], 'p5' => ['id' => 'p5', 'name' => 'Anu B'], 'p6' => ['id' => 'p6', 'name' => 'VYSHNAV']];
$m = auto_staff_links($users, $people);
t('links: same full name (spacing / dots / case ignored)', ($m[2]['id'] ?? '') === 'p2' && $m[2]['how'] === 'name', $m[2] ?? null);
t('links: account without a name matched by its username', ($m[3]['id'] ?? '') === 'p3', $m[3] ?? null);
$m2 = auto_staff_links([7 => ['name' => 'Naz', 'username' => 'fayis']], ['p1' => ['id' => 'p1', 'name' => 'Fayis']]);
t('links: username is the first name', ($m2[7]['id'] ?? '') === 'p1' && $m2[7]['how'] === 'username', $m2[7] ?? null);
t('links: similar spelling flagged to check (Faiz / Fayis)', ($m[1]['id'] ?? '') === 'p1' && $m[1]['how'] === 'similar', $m[1] ?? null);
t('links: two people with the same first name → no guess', !isset($m[4]), $m[4] ?? null);
t('links: capitals do not matter', ($m[5]['id'] ?? '') === 'p6', $m[5] ?? null);
t('links: each attendance person used once', count(array_unique(array_column($m, 'id'))) === count($m));
$ag = auto_staff_links([1 => ['name' => 'Fayiz', 'username' => 'fayiz'], 2 => ['name' => 'Nadeem Anshin', 'username' => 'nadeem'], 3 => ['name' => 'Vyshnav', 'username' => 'vy']],
    ['a' => ['id' => 'a', 'name' => 'Fayis'], 'b' => ['id' => 'b', 'name' => 'Nadeem Anshin'], 'c' => ['id' => 'c', 'name' => 'Vyshnav']]);
t('confirmed links: Fayiz ↔ Fayis, Nadeem Anshin, Vyshnav', ($ag[1]['id'] ?? '') === 'a' && $ag[1]['how'] === 'agreed' && ($ag[2]['id'] ?? '') === 'b' && ($ag[3]['id'] ?? '') === 'c', $ag);

// ---------------------------------------------------------------- attendance: salary and incentive
$settings = ['hoursPerDay' => 9, 'incentivePercent' => 1];
$row = fn($id, $basic, $leave, $hours) => ['id' => $id, 'name' => $id, 'position' => '', 'basicSalary' => $basic, 'leaveDays' => $leave, 'totalMinutes' => $hours * 60,
    'daysPresent' => 0, 'openSessions' => 0, 'incentive' => true, 'attendance' => true];
$r = Looma_Calc::compute_salary([$row('A', 26000, 1, 225), $row('B', 13000, 0, 234)], 26, 100000, $settings);
$A = $r['rows'][0];
$B = $r['rows'][1];
t('salary: pool = 1% of total sales', $near($r['pool'], 1000), $r['pool']);
t('salary: leave cut = basic ÷ working days × leave days', $near($A['leaveDeduction'], 1000) && $near($A['salaryAfterLeave'], 25000), $A);
t('salary: required hours = (working days − leave) × hours a day', $near($A['requiredHours'], 225) && $near($B['requiredHours'], 234));
t('salary: incentive shares add up to the pool', $near($A['totalIncentive'] + $B['totalIncentive'], 1000), [$A['totalIncentive'], $B['totalIncentive']]);
t('salary: both exactly on their required hours → 100 points each, equal share', $near($A['score'], 100) && $near($B['score'], 100) && $near($A['totalIncentive'], $B['totalIncentive']));
// points: 100 + 3 per extra hour − 3 per short hour (December: Fayiz +7.15 h, Shahana −3 h, Sumana −2.9 h)
$pr = fn($id, $req, $worked) => ['id' => $id, 'name' => $id, 'position' => '', 'basicSalary' => 12000, 'leaveDays' => 0, 'totalMinutes' => $worked * 60,
    'daysPresent' => 0, 'openSessions' => 0, 'incentive' => true, 'attendance' => true, 'requiredDays' => $req / 9];
$pts = Looma_Calc::compute_salary([$pr('F', 216, 223.15), $pr('Sh', 225, 222), $pr('Su', 207, 204.10)], 27, 507742.24, $settings)['rows'];
t('points: Fayiz 121.45, Shahana 91, Sumana 91.3', $near($pts[0]['score'], 121.45) && $near($pts[1]['score'], 91) && $near($pts[2]['score'], 91.3), array_column($pts, 'score'));
t('points: incentive ₹2,030 / ₹1,521 / ₹1,526 of ₹5,077.42', abs($pts[0]['totalIncentive'] - 2030.2) < 1 && abs($pts[1]['totalIncentive'] - 1521.2) < 1 && abs($pts[2]['totalIncentive'] - 1526.2) < 1, array_column($pts, 'totalIncentive'));
$half = $pr('J', 100, 100); $half['employedShare'] = 0.5;
$pj = Looma_Calc::compute_salary([$pr('F', 216, 216), $half], 26, 100000, $settings)['rows'];
t('points: joined mid-month (half the month) → base 50 points', $near($pj[1]['score'], 50) && $near($pj[0]['score'], 100), array_column($pj, 'score'));
t('salary: net pay = salary after leave + incentive', $near($A['netPay'], $A['salaryAfterLeave'] + $A['totalIncentive']) && $near($B['netPay'], $B['salaryAfterLeave'] + $B['totalIncentive']));
$r0 = Looma_Calc::compute_salary([$row('A', 26000, 0, 0)], 26, 100000, $settings);
t('salary: nobody worked → incentive not shared out', $near($r0['undistributed'], 1000) && $near($r0['rows'][0]['totalIncentive'], 0));
$off = $row('C', 20000, 0, 0);
$off['incentive'] = false;
$r1 = Looma_Calc::compute_salary([$row('A', 26000, 0, 234), $off], 26, 50000, $settings);
t('salary: incentive switched off → no share', $near($r1['rows'][1]['totalIncentive'], 0) && $near($r1['rows'][0]['totalIncentive'], 500));
t('salary: leave days never more than working days', Looma_Calc::compute_salary([$row('A', 26000, 40, 0)], 26, 0, $settings)['rows'][0]['salaryAfterLeave'] == 0);

// someone who left mid-month (marked inactive): the working days they did not come are leave, not paid
$mk = function (bool $active) {
    $db = ['settings' => ['hoursPerDay' => 9, 'weeklyOffs' => [0], 'sickLeaveFrom' => '2026-01-01', 'halfDayShortHours' => 2, 'fullDayShortHours' => 5],
        'employees' => [['id' => 'e1', 'name' => 'Left', 'active' => $active, 'basicSalary' => 13000, 'joinedOn' => '2025-01-01']],
        'sessions' => [], 'leaves' => [], 'leaveRequests' => [], 'holidays' => []];
    $n = 0;
    foreach (Looma_Time::month_dates('2026-10') as $d) {
        if (Looma_Time::weekday($d) === 0 || $n >= 17) continue;
        $db['sessions'][] = ['id' => 's' . $n, 'employeeId' => 'e1', 'date' => $d, 'in' => '09:30', 'out' => '18:30', 'status' => 'approved'];
        $n++;
    }
    return Looma_Calc::attendance_summary($db, '2026-10', '2026-11-02')['employees'][0];
};
$left = $mk(false); $stay = $mk(true);
t('left mid-month (inactive): 17 days present, the other 10 working days are leave', $left['daysPresent'] === 17 && $left['leaveDays'] == 10, [$left['daysPresent'], $left['leaveDays']]);
t('same for someone still active', $stay['leaveDays'] == 10, $stay['leaveDays']);

// required hours = days the person came in × hours a day; leave (and a holiday inside a typed working-days count) not counted
$db = ['settings' => ['hoursPerDay' => 9, 'weeklyOffs' => [0], 'sickLeaveFrom' => '2026-01-01', 'halfDayShortHours' => 2, 'fullDayShortHours' => 5],
    'employees' => [['id' => 'v', 'name' => 'Vy', 'active' => true, 'basicSalary' => 20000, 'joinedOn' => '2025-01-01']],
    'sessions' => [], 'leaves' => [], 'leaveRequests' => [], 'holidays' => [['date' => '2026-12-25', 'name' => 'Christmas']]];
foreach (Looma_Time::month_dates('2026-12') as $d) {
    if (Looma_Time::weekday($d) === 0 || in_array($d, ['2026-12-05', '2026-12-12', '2026-12-23', '2026-12-25'], true)) continue;
    $db['sessions'][] = ['id' => 'v' . $d, 'employeeId' => 'v', 'date' => $d, 'in' => '09:10', 'out' => '18:00', 'status' => 'approved'];
}
$db['sessions'][] = ['id' => 'vsun', 'employeeId' => 'v', 'date' => '2026-12-27', 'in' => '10:00', 'out' => '12:00', 'status' => 'approved']; // came on a Sunday
$vy = Looma_Calc::attendance_summary($db, '2026-12', '2027-01-02')['employees'][0];
$vs = Looma_Calc::compute_salary([$vy], 27, 0, $db['settings'])['rows'][0];
t('required hours: 23 working days came in × 9 h = 207 h (3 unplanned leave, Christmas and a Sunday visit need none)',
    $vy['leaveDays'] == 3 && $near($vs['requiredHours'], 207), [$vy['daysPresent'], $vy['leaveDays'], $vs['requiredHours']]);
t('worked hours: only those 23 working days (the 2 h on a Sunday left out): 23 × 8 h 50 m', $near($vs['workedHours'], 23 * (8 + 50 / 60)), $vs['workedHours']);
t('required hours: short = 207 h − worked', $near($vs['shortHours'], 207 - $vs['workedHours']), [$vs['workedHours'], $vs['shortHours']]);

t('inr_number with a minus: -504 → -504.00, -1222 → -1,222.00, -1234567.5 → -12,34,567.50, -0.001 → 0.00',
    [inr_number(-504, 2), inr_number(-1222, 2), inr_number(-1234567.5, 2), inr_number(-0.001, 2), inr_number(123456)] === ['-504.00', '-1,222.00', '-12,34,567.50', '0.00', '1,23,456']);
// ---- partner shipping: Kerala / outside Kerala per piece; bulk by weight; recharge rounded up to ₹100
require_once $root . '/inc/partners.php';
require_once $root . '/inc/partner_money.php';
$pp = ['settings' => json_encode(['prices' => ['print' => 100, 'ship_first' => 80, 'ship_extra' => 20, 'ship_first_kl' => 60, 'ship_extra_kl' => 20, 'bulk_grams' => 300, 'bulk_kg' => 60]]), 'gst_add' => 0];
$its = fn(int $n) => [['qty' => $n, 'gsm' => '230 GSM', 'product' => 'Oversized Fit', 'color' => 'Black', 'size' => 'M', 'design_id' => 0, 'design' => 'x']];
$shipOf = function (array $lines): float { foreach ($lines as $l) { if (str_starts_with($l['description'], 'Shipping')) { return (float)$l['rate']; } } return 0.0; };
$shp = fn(int $n, string $pin, bool $bulk = false, ?float $typed = null) => $shipOf(partner_price_lines($pp, $its($n), 'prepaid', ['pincode' => $pin, 'bulk' => $bulk, 'bulk_ship' => $typed]));
t('shipping Kerala: 1 piece ₹60, 2 pieces ₹80', $shp(1, '682011') == 60 && $shp(2, '695001') == 80, [$shp(1, '682011'), $shp(2, '695001')]);
t('shipping outside Kerala: 1 piece ₹80, 2 pieces ₹100', $shp(1, '560001') == 80 && $shp(2, '110001') == 100, [$shp(1, '560001'), $shp(2, '110001')]);
t('bulk by weight: 3 × 300 g = 0.9 kg → ₹60; 4 → 1.2 kg → 2 kg → ₹120; 10 → 3 kg → ₹180', $shp(3, '560001', true) == 60 && $shp(4, '682011', true) == 120 && $shp(10, '560001', true) == 180,
    [$shp(3, '560001', true), $shp(4, '682011', true), $shp(10, '560001', true)]);
t('bulk: amount typed by Looma on the order wins', $shp(4, '560001', true, 95.0) == 95);
t('Kerala pincodes 67/68/69', is_kerala_pincode('671121') && is_kerala_pincode('695001') && !is_kerala_pincode('600001') && !is_kerala_pincode('6820'));
t('recharge rounded up to ₹100: 540→600, 450→500, 650→700, 500→500, 504→600',
    [partner_round_up(540), partner_round_up(450), partner_round_up(650), partner_round_up(500), partner_round_up(504)] === [600.0, 500.0, 700.0, 500.0, 600.0]);

// UPI payment: which UPI ID a partner pays to, and the link the QR holds
t('UPI ID check: name@bank ok; spaces / no @ / no bank refused', partner_upi_valid('looma78qr@fbl') && partner_upi_valid('loomaapparels1@oksbi') && partner_upi_valid('a.b-c_9@ybl')
    && !partner_upi_valid('looma78qr') && !partner_upi_valid('loo ma@fbl') && !partner_upi_valid('@fbl') && !partner_upi_valid('x@'));
$upiSaved = [];
foreach (['partner_upi_gst', 'partner_upi_gst_name', 'partner_upi_nogst', 'partner_upi_nogst_name'] as $k) {
    $upiSaved[$k] = setting($k);
    $c = &settings_cache(); unset($c[$k]); unset($c);
}
$pu = fn(string $gstin, array $s = []) => partner_upi(['gstin' => $gstin, 'settings' => json_encode($s)]);
t('GST partner (auto) → looma78qr@fbl, LOOMA APPARELS LLP', $pu('29ABCDE1234F1Z5') === ['id' => 'looma78qr@fbl', 'name' => 'LOOMA APPARELS LLP'], $pu('29ABCDE1234F1Z5'));
t('non-GST partner (auto) → loomaapparels1@oksbi, Looma Apparels', $pu('') === ['id' => 'loomaapparels1@oksbi', 'name' => 'Looma Apparels'], $pu(''));
t('chosen “GST QR” for a partner without GSTIN → the GST UPI', ($pu('', ['qr' => 'gst'])['id'] ?? '') === 'looma78qr@fbl');
t('chosen “Non-GST QR” for a GST partner → the non-GST UPI', ($pu('29ABCDE1234F1Z5', ['qr' => 'nogst'])['id'] ?? '') === 'loomaapparels1@oksbi');
t('their own UPI ID → that one; own picture only → none (picture shown)', ($pu('', ['qr' => 'own', 'own_upi' => 'crew@okaxis', 'own_upi_name' => 'Crew'])['id'] ?? '') === 'crew@okaxis'
    && $pu('', ['qr' => 'own', 'qr_file' => 'x.png']) === null);
t('“No QR (WhatsApp only)” → none', $pu('', ['qr' => 'none']) === null);
set_setting('partner_upi_gst', '');
t('GST UPI emptied in Partner payments → none (the uploaded picture is shown)', $pu('29ABCDE1234F1Z5') === null);
foreach ($upiSaved as $k => $v) {
    if ($v === null) { q('DELETE FROM settings WHERE k = ?', [$k]); $c = &settings_cache(); unset($c[$k]); unset($c); } else { set_setting($k, $v); }
}
$lk = partner_upi_link(['id' => 'looma78qr@fbl', 'name' => 'LOOMA APPARELS LLP'], 1234.5, 'Looma PTEST1 OC-0012');
t('QR link: UPI ID (@ kept), name, amount with 2 decimals, INR, note', $lk === 'upi://pay?pa=looma78qr@fbl&pn=LOOMA%20APPARELS%20LLP&am=1234.50&cu=INR&tn=Looma%20PTEST1%20OC-0012', $lk);
t('QR link without an amount: no am= (they type it)', !str_contains(partner_upi_link(['id' => 'a@b', 'name' => 'X'], 0), 'am='));
t('payment note: “Looma CODE REF”', partner_upi_note(['code' => 'PTEST1'], 'OC-0012') === 'Looma PTEST1 OC-0012' && partner_upi_note(['code' => 'PTEST1']) === 'Looma PTEST1');

// GST: print-only jobs (their own T-shirt) and DTF rolls 18%; T-shirts and printing on our T-shirts stay at the default 5%
$gp = setting('inv_print_only_gst');
$c = &settings_cache(); unset($c['inv_print_only_gst']); unset($c);
$gl = bill_lines_from_items([
    ['item_type' => 'print_only', 'quantity' => 2, 'length_m' => null, 'rate' => 150, 'gsm' => '', 'product' => '', 'color' => '', 'size' => '', 'front_print' => '', 'back_print' => '', 'chest_print' => '', 'custom_print' => 'A4 DTF'],
    ['item_type' => 'dtf_roll', 'quantity' => 1, 'length_m' => 2, 'rate' => 250, 'gsm' => '', 'product' => '', 'color' => '', 'size' => '', 'front_print' => '', 'back_print' => '', 'chest_print' => '', 'custom_print' => ''],
    ['item_type' => 'plain', 'quantity' => 1, 'length_m' => null, 'rate' => 300, 'gsm' => '230 GSM', 'product' => 'Oversized Fit', 'color' => 'Black', 'size' => 'M', 'front_print' => '', 'back_print' => '', 'chest_print' => '', 'custom_print' => ''],
], false);
$byDesc = [];
foreach ($gl as $l) { $byDesc[explode(' ', $l['description'])[0]] = (float)$l['gst_rate']; }
t('print only → 18% GST, DTF roll → 18%, T-shirt stays ' . setting('inv_default_gst', '5') . '%', ($byDesc['Printing'] ?? 0) == 18 && ($byDesc['DTF'] ?? 0) == 18 && ($byDesc['T-shirt'] ?? 0) == (float)setting('inv_default_gst', '5'), $byDesc);
set_setting('inv_print_only_gst', '12');
t('print-only GST follows Settings (12%)', (float)bill_lines_from_items([['item_type' => 'print_only', 'quantity' => 1, 'length_m' => null, 'rate' => 100, 'gsm' => '', 'product' => '', 'color' => '', 'size' => '', 'front_print' => '', 'back_print' => '', 'chest_print' => '', 'custom_print' => 'x']], false)[0]['gst_rate'] === 12.0);
if ($gp === null) { q("DELETE FROM settings WHERE k = 'inv_print_only_gst'"); $c = &settings_cache(); unset($c['inv_print_only_gst']); unset($c); } else { set_setting('inv_print_only_gst', $gp); }

// partner payment screenshots: deleted 30 days after sending; one still waiting to be checked is kept
$pid = (int)(q('SELECT id FROM partners ORDER BY id LIMIT 1')->fetchColumn() ?: 0);
if ($pid) {
    $mk = function (string $status, string $sent, ?string $done) use ($pid) {
        $f = date('Y/m') . '/' . bin2hex(random_bytes(12)) . '.webp';
        @mkdir(dirname(upload_dir() . '/' . $f), 0755, true);
        file_put_contents(upload_dir() . '/' . $f, 'x'); file_put_contents(upload_dir() . '/' . preg_replace('/(\.\w+)$/', '_t$1', $f), 'x');
        q("INSERT INTO partner_ledger (partner_id, kind, amount, status, proof, note, created_at, done_at) VALUES (?, 'payment', 1, ?, ?, 'UNITPROOF', ?, ?)", [$pid, $status, $f, $sent, $done]);
        return [(int)db()->lastInsertId(), $f];
    };
    $old = $mk('ok', date('Y-m-d H:i:s', strtotime('-40 days')), date('Y-m-d H:i:s', strtotime('-39 days')));
    $new = $mk('ok', date('Y-m-d H:i:s', strtotime('-5 days')), date('Y-m-d H:i:s', strtotime('-4 days')));
    $wait = $mk('pending', date('Y-m-d H:i:s', strtotime('-40 days')), null);
    $late = $mk('ok', date('Y-m-d H:i:s', strtotime('-40 days')), date('Y-m-d H:i:s', strtotime('-3 days'))); // checked only 3 days ago
    partner_proof_cleanup();
    $row = fn(array $x) => q('SELECT proof, note FROM partner_ledger WHERE id = ?', [$x[0]])->fetch();
    t('screenshot older than 30 days: file + small copy deleted, payment kept with a note', $row($old)['proof'] === '' && !is_file(upload_dir() . '/' . $old[1])
        && !is_file(upload_dir() . '/' . preg_replace('/(\.\w+)$/', '_t$1', $old[1])) && str_contains($row($old)['note'], 'screenshot removed after 30 days'), $row($old));
    t('recent screenshot kept', $row($new)['proof'] === $new[1] && is_file(upload_dir() . '/' . $new[1]));
    t('waiting to be checked: kept; checked 3 days ago: kept (30 days count from the check)', $row($wait)['proof'] === $wait[1] && $row($late)['proof'] === $late[1]);
    foreach ([$old, $new, $wait, $late] as $x) {
        q('DELETE FROM partner_ledger WHERE id = ?', [$x[0]]);
        foreach ([$x[1], preg_replace('/(\.\w+)$/', '_t$1', $x[1])] as $f) { @unlink(upload_dir() . '/' . $f); }
    }
}

// Bank check: the bank drops the paise; partner names in the bank text; order numbers typed by hand
require_once $root . '/inc/bank.php';
t('bank amount: ₹542 matches a ₹542.20 bill, ₹541 does not', bank_amount_ok(542, 542.20) && bank_amount_ok(542.2, 542.2) && !bank_amount_ok(541, 542.20) && !bank_amount_ok(544, 542.20));
t('bank text “FT IMPS/…/OUTFITCREW LLP/null” → partner Outfitcrew; “Looma Apparels” words alone do not count', bank_name_hit('Outfitcrew', 'FT IMPS/IFI/630511615776/OUTFITCREW LLP/null')
    && !bank_name_hit('Looma Apparels', 'UPI IN/1/looma-apparels@ok/') && !bank_name_hit('Kanye', 'UPI IN/123/someone@okaxis'));
t('order no. typed: “LA00081”, “81”, “#81” → 81', order_id_from_text('LA00081') === 81 && order_id_from_text('81') === 81 && order_id_from_text('#81') === 81 && order_id_from_text('abc') === 0);
t('days between: order 1 Dec, money 2 Dec = 1', bank_days('2026-12-01', '2026-12-02') === 1 && bank_days('2026-12-02', '2026-12-01') === -1);

// Bulk orders from Excel: headings in the partner's own words
require_once $root . '/inc/partner_bulk.php';
t('sheet headings: “Order No.”, “Customer Name”, “Mobile”, “PIN code”, “Product name”, “Color”, “Quantity”, “COD Amount”, “Payment mode”', partner_bulk_field('Order No.') === 'order'
    && partner_bulk_field('Customer Name') === 'name' && partner_bulk_field('Mobile') === 'phone' && partner_bulk_field('PIN code') === 'pincode'
    && partner_bulk_field('Product name') === 'product' && partner_bulk_field('Color') === 'color' && partner_bulk_field('Quantity') === 'qty'
    && partner_bulk_field('COD Amount') === 'cod' && partner_bulk_field('Payment mode') === 'payment' && partner_bulk_field('Alternate phone') === 'phone2' && partner_bulk_field('xyz') === '');
t('sheet without Product / Size columns: says which are missing', str_contains(partner_bulk_orders(['id' => 0, 'code' => '-'], [['Customer name', 'Phone', 'Address', 'Pincode', 'Qty'], ['A', '9876543210', 'x', '682016', '1']])[1][0] ?? '', 'Product, Size'));

// Partner shipping + packing: boxes of 3 pieces (Kerala ₹60 + ₹20, outside ₹80 + ₹20)
require_once $root . '/inc/partner_money.php';
$kl = array_map(fn($n) => partner_ship_cost(60, 20, $n), range(1, 10));
$out = array_map(fn($n) => partner_ship_cost(80, 20, $n), range(1, 10));
t('shipping Kerala 1–10 pcs: 60 80 100 120 140 160 180 200 220 240', $kl === [60.0, 80.0, 100.0, 120.0, 140.0, 160.0, 180.0, 200.0, 220.0, 240.0]);
t('shipping outside Kerala 1–10 pcs: 80 100 120 160 180 200 240 260 280 320', $out === [80.0, 100.0, 120.0, 160.0, 180.0, 200.0, 240.0, 260.0, 280.0, 320.0]);

// Sleeves: both sleeves can have their own size (left = sleeve size, right = its own); each priced by its size
$pp1 = print_price('Logo', 1); $pp6 = print_price('A6', 1);
[$chg, $txt] = print_charge(['sleeve_print' => 'x', 'sleeve_size' => 'Logo', 'print_spec' => json_encode(['sleeve_print' => ['m' => 'dtf', 'sd' => 'B', 'sz2' => 'A6']])], 1);
t('both sleeves, left Pocket + right A6: priced Pocket + A6', $near($chg, $pp1 + $pp6), [$chg, $pp1 + $pp6]);
t('both sleeves, two sizes: the bill says left and right', str_contains($txt, 'left Logo') && str_contains($txt, 'right A6'), $txt);
[$chg2] = print_charge(['sleeve_print' => 'x', 'sleeve_size' => 'Logo', 'print_spec' => json_encode(['sleeve_print' => ['m' => 'dtf', 'sd' => 'B']])], 1);
t('both sleeves, one size: priced 2 × Pocket', $near($chg2, 2 * $pp1), $chg2);
t('one sleeve keeps no second size', print_spec(['print_spec' => json_encode(['sleeve_print' => ['m' => 'dtf', 'sd' => 'L', 'sz2' => 'A6']])])['sleeve_print']['sz2'] === '');
[$pv] = partner_print_clean(['pf' => 'A4', 'pb' => 'none', 'sd' => 'B', 'ssz' => 'Logo', 'ssz2' => 'A6'], 'x');
t('partner order: both sleeves keep the right sleeve size', $pv['ssz'] === 'Logo' && $pv['ssz2'] === 'A6', $pv);
[$pv2] = partner_print_clean(['pf' => 'A4', 'pb' => 'none', 'sd' => 'B', 'ssz' => 'A6', 'ssz2' => 'A6'], 'x');
t('partner order: right sleeve the same as the left → no second size', $pv2['ssz2'] === '', $pv2);
[$pv3] = partner_print_clean(['pf' => 'A4', 'pb' => 'none', 'sd' => 'L', 'ssz' => 'A6', 'ssz2' => 'Logo'], 'x');
t('partner order: one sleeve → no second size', $pv3['ssz2'] === '', $pv3);
$pfx = partner_item_print_fields(['pf' => 'none', 'pb' => 'none', 'sd' => 'B', 'sm' => 'dtf', 'ssz' => 'Logo', 'ssz2' => 'A6', 'design' => 'x']);
t('partner order line → Looma order item: right sleeve size kept for the print list', str_starts_with(print_spec($pfx)['sleeve_print']['sz2'], 'A6') && str_starts_with($pfx['sleeve_size'], 'Logo'), $pfx);
t('partner order text: “Left sleeve Pocket · Right sleeve A6”', str_contains(partner_print_text(['pset' => 1, 'pf' => 'none', 'pb' => 'none', 'sd' => 'B', 'sm' => 'dtf', 'ssz' => 'Logo', 'ssz2' => 'A6']), 'Left sleeve Pocket · Right sleeve A6'));
t('print list shows the right sleeve size', print_method_text(['sd' => 'B', 'm' => 'dtf', 'sz2' => 'A6 (4×6)', 'st' => 0, 'n' => 2]) === 'Both sleeves · right sleeve A6');

echo "---\n" . ($fails ? "$fails of $count FAILED\n" : "ALL PASSED ($count checks)\n");
exit($fails ? 1 : 0);
