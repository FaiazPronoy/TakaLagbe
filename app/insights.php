<?php
require_once __DIR__ . '/config/helpers.php';
require_once __DIR__ . '/lib/view.php';

$phone = require_login();

$range  = in_array(get('range'), ['30', '90', '365'], true) ? get('range') : '30';
$days   = (int) $range;
$since  = date('Y-m-d', strtotime("-$days day"));

$catRows = all(
    "SELECT category, SUM(amount + fee) total, COUNT(*) n
       FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release')
        AND DATE(transaction_time) >= ?
      GROUP BY category ORDER BY total DESC", [$phone, $since]);

$categories = [];
foreach ($catRows as $r) {
    $categories[] = ['label' => $r['category'], 'value' => (float) $r['total'],
                     'count' => (int) $r['n'], 'colour' => category_colour($r['category'])];
}
$spendTotal = array_sum(array_column($categories, 'value'));

$trendRows = all(
    "SELECT DATE_FORMAT(transaction_time, '%Y-%m') ym,
            SUM(CASE WHEN transaction_from = ? THEN amount + fee ELSE 0 END) outgoing,
            SUM(CASE WHEN transaction_to   = ? THEN amount ELSE 0 END) incoming
       FROM transactions
      WHERE (transaction_from = ? OR transaction_to = ?) AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release')
        AND transaction_time >= DATE_FORMAT(CURDATE() - INTERVAL 5 MONTH, '%Y-%m-01')
      GROUP BY ym ORDER BY ym", [$phone, $phone, $phone, $phone]);

$byMonth = [];
foreach ($trendRows as $r) {
    $byMonth[$r['ym']] = $r;
}
$trend = [];
foreach (array_reverse(last_months(6)) as $first) {
    $ym = date('Y-m', $first);
    $trend[] = [
        'label'    => local_date('M', $first),
        'outgoing' => (float) ($byMonth[$ym]['outgoing'] ?? 0),
        'incoming' => (float) ($byMonth[$ym]['incoming'] ?? 0),
    ];
}
$trendMax = max(1.0, max(array_merge(array_column($trend, 'outgoing'),
                                     array_column($trend, 'incoming'))));

$topPeople = all(
    "SELECT t.transaction_to who, u.firstname, u.lastname, u.avatar_color, SUM(t.amount) total, COUNT(*) n
       FROM transactions t LEFT JOIN user u ON u.phone = t.transaction_to
      WHERE t.transaction_from = ? AND t.transaction_type = 'Send Money'
        AND t.status = 'success' AND t.transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(t.transaction_time) >= ?
      GROUP BY t.transaction_to, u.firstname, u.lastname, u.avatar_color
      ORDER BY total DESC LIMIT 5", [$phone, $since]);

$busiestDay = one(
    "SELECT DAYNAME(transaction_time) d, COUNT(*) n
       FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(transaction_time) >= ?
      GROUP BY d ORDER BY n DESC LIMIT 1", [$phone, $since]);

$avgSpend = (float) scalar(
    "SELECT COALESCE(AVG(amount + fee),0) FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(transaction_time) >= ?",
    [$phone, $since], 0);

$biggest = one(
    "SELECT * FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(transaction_time) >= ?
      ORDER BY amount DESC LIMIT 1", [$phone, $since]);

$feesPaid = (float) scalar(
    "SELECT COALESCE(SUM(fee),0) FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(transaction_time) >= ?",
    [$phone, $since], 0);

$cashbackEarned = (float) scalar(
    "SELECT COALESCE(SUM(cashback),0) FROM transactions
      WHERE transaction_from = ? AND status = 'success' AND transaction_type NOT IN ('Savings', 'Savings Release') AND DATE(transaction_time) >= ?",
    [$phone, $since], 0);

$failedCount = (int) scalar(
    "SELECT COUNT(*) FROM transactions
      WHERE transaction_from = ? AND status = 'failed' AND DATE(transaction_time) >= ?",
    [$phone, $since], 0);

$dailyAvg = $days > 0 ? $spendTotal / $days : 0;

$pageTitle = __('Insights');
$activeNav = 'insights';
include('views/insights.php');
