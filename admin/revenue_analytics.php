<?php
require_once __DIR__ . '/includes/auth.php';
$admin = requireAdmin();
$pdo = getDB();

$currentYear = (int)date('Y');
$currentMonth = (int)date('n');

$monthNames = [
    1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr',
    5 => 'May', 6 => 'Jun', 7 => 'Jul', 8 => 'Aug',
    9 => 'Sep', 10 => 'Oct', 11 => 'Nov', 12 => 'Dec',
];
$monthFullNames = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
];

// Discover all years with Delivered orders (always include current year)
$yrStmt = $pdo->prepare("
    SELECT DISTINCT YEAR(created_at) AS yr
    FROM orders
    WHERE order_status = 'Delivered'
    ORDER BY yr DESC
");
$yrStmt->execute();
$availableYears = array_map(fn($r) => (int)$r['yr'], $yrStmt->fetchAll());
if (!in_array($currentYear, $availableYears, true)) {
    array_unshift($availableYears, $currentYear);
}
rsort($availableYears);

$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;
if ($selectedYear < 2000 || $selectedYear > 2100) {
    $selectedYear = $currentYear;
}
if (!in_array($selectedYear, $availableYears, true)) {
    $availableYears[] = $selectedYear;
    rsort($availableYears);
}

$selectedMonth = isset($_GET['month']) ? (int)$_GET['month'] : 0;
if ($selectedMonth < 0 || $selectedMonth > 12) {
    $selectedMonth = 0;
}

// 1. Current Month Revenue KPI (strictly Delivered orders)
$curMonthStmt = $pdo->prepare("
    SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
    FROM orders
    WHERE order_status = 'Delivered'
      AND YEAR(created_at) = ?
      AND MONTH(created_at) = ?
");
$curMonthStmt->execute([$currentYear, $currentMonth]);
$currentMonthKpi = $curMonthStmt->fetch();

// 2. Current Year Revenue KPI (strictly Delivered orders)
$curYearStmt = $pdo->prepare("
    SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
    FROM orders
    WHERE order_status = 'Delivered'
      AND YEAR(created_at) = ?
");
$curYearStmt->execute([$currentYear]);
$currentYearKpi = $curYearStmt->fetch();

// 3. Filtered Period KPI
if ($selectedMonth >= 1 && $selectedMonth <= 12) {
    $filtStmt = $pdo->prepare("
        SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
        FROM orders
        WHERE order_status = 'Delivered'
          AND YEAR(created_at) = ?
          AND MONTH(created_at) = ?
    ");
    $filtStmt->execute([$selectedYear, $selectedMonth]);
    $filteredLabel = $monthFullNames[$selectedMonth] . ' ' . $selectedYear;
} else {
    $filtStmt = $pdo->prepare("
        SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
        FROM orders
        WHERE order_status = 'Delivered'
          AND YEAR(created_at) = ?
    ");
    $filtStmt->execute([$selectedYear]);
    $filteredLabel = 'Full Year ' . $selectedYear;
}
$filteredKpi = $filtStmt->fetch();

// 4. All-time Delivered Revenue KPI
$allTimeStmt = $pdo->prepare("
    SELECT COUNT(*) AS order_count, COALESCE(SUM(total_amount), 0) AS revenue
    FROM orders
    WHERE order_status = 'Delivered'
");
$allTimeStmt->execute();
$allTimeKpi = $allTimeStmt->fetch();

// 5. Monthly Revenue Jan-Dec for Selected Year
$monthlyStmt = $pdo->prepare("
    SELECT MONTH(created_at) AS m,
           COUNT(*) AS order_count,
           COALESCE(SUM(total_amount), 0) AS revenue
    FROM orders
    WHERE order_status = 'Delivered'
      AND YEAR(created_at) = ?
    GROUP BY MONTH(created_at)
    ORDER BY m ASC
");
$monthlyStmt->execute([$selectedYear]);
$monthlyMap = [];
foreach ($monthlyStmt->fetchAll() as $row) {
    $monthlyMap[(int)$row['m']] = [
        'order_count' => (int)$row['order_count'],
        'revenue'     => round((float)$row['revenue'], 2),
    ];
}

$monthlyChartData = [];
$selectedYearTotalFromMonths = 0.0;
for ($m = 1; $m <= 12; $m++) {
    $rev = $monthlyMap[$m]['revenue'] ?? 0.0;
    $cnt = $monthlyMap[$m]['order_count'] ?? 0;
    $selectedYearTotalFromMonths += $rev;
    $monthlyChartData[] = [
        'label'       => $monthNames[$m],
        'fullLabel'   => $monthFullNames[$m] . ' ' . $selectedYear,
        'revenue'     => $rev,
        'order_count' => $cnt,
        'highlight'   => ($selectedMonth === $m),
    ];
}

// 6. Yearly Revenue across all available years
$yearlyStmt = $pdo->prepare("
    SELECT YEAR(created_at) AS y,
           COUNT(*) AS order_count,
           COALESCE(SUM(total_amount), 0) AS revenue
    FROM orders
    WHERE order_status = 'Delivered'
    GROUP BY YEAR(created_at)
    ORDER BY y ASC
");
$yearlyStmt->execute();
$yearlyRows = $yearlyStmt->fetchAll();

$yearlyChartData = [];
$yearlyGrandTotal = 0.0;
foreach ($yearlyRows as $yrRow) {
    $y = (int)$yrRow['y'];
    $rev = round((float)$yrRow['revenue'], 2);
    $yearlyGrandTotal += $rev;
    $yearlyChartData[] = [
        'label'       => (string)$y,
        'fullLabel'   => 'Year ' . $y,
        'revenue'     => $rev,
        'order_count' => (int)$yrRow['order_count'],
        'highlight'   => ($selectedYear === $y),
    ];
}
if (empty($yearlyChartData)) {
    $yearlyChartData[] = [
        'label'       => (string)$selectedYear,
        'fullLabel'   => 'Year ' . $selectedYear,
        'revenue'     => 0.0,
        'order_count' => 0,
        'highlight'   => true,
    ];
}

// 7. Delivered Orders matching current filter (for transparent verification)
if ($selectedMonth >= 1 && $selectedMonth <= 12) {
    $ordListStmt = $pdo->prepare("
        SELECT id, order_number, customer_name, payment_method, total_amount, created_at
        FROM orders
        WHERE order_status = 'Delivered'
          AND YEAR(created_at) = ?
          AND MONTH(created_at) = ?
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $ordListStmt->execute([$selectedYear, $selectedMonth]);
} else {
    $ordListStmt = $pdo->prepare("
        SELECT id, order_number, customer_name, payment_method, total_amount, created_at
        FROM orders
        WHERE order_status = 'Delivered'
          AND YEAR(created_at) = ?
        ORDER BY created_at DESC
        LIMIT 50
    ");
    $ordListStmt->execute([$selectedYear]);
}
$deliveredOrders = $ordListStmt->fetchAll();

$adminTitle = "Revenue Analytics — Shantilal & Son's Admin";
$adminHeading = 'Revenue Analytics (Delivered Orders)';
require __DIR__ . '/includes/layout_top.php';
?>

<div class="alert alert-success" style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem;">
    <span>
        📊 Showing verified revenue strictly from orders marked <strong>Delivered</strong> (excluding Pending, Confirmed, Preparing, Out for Delivery, and Cancelled).
    </span>
    <span style="font-size:0.82rem;">Currency: <strong>INR (₹)</strong></span>
</div>

<div class="kpi-grid">
    <div class="kpi-card">
        <div class="kpi-label">Current Month Revenue</div>
        <div class="kpi-value"><?= formatINR((float)$currentMonthKpi['revenue']) ?></div>
        <div class="kpi-sub">
            <?= e($monthFullNames[$currentMonth] . ' ' . $currentYear) ?> &bull;
            <?= (int)$currentMonthKpi['order_count'] ?> Delivered order<?= (int)$currentMonthKpi['order_count'] === 1 ? '' : 's' ?>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">Current Year Revenue</div>
        <div class="kpi-value"><?= formatINR((float)$currentYearKpi['revenue']) ?></div>
        <div class="kpi-sub">
            Year <?= $currentYear ?> &bull;
            <?= (int)$currentYearKpi['order_count'] ?> Delivered order<?= (int)$currentYearKpi['order_count'] === 1 ? '' : 's' ?>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">Filtered Revenue</div>
        <div class="kpi-value"><?= formatINR((float)$filteredKpi['revenue']) ?></div>
        <div class="kpi-sub">
            <?= e($filteredLabel) ?> &bull;
            <?= (int)$filteredKpi['order_count'] ?> Delivered order<?= (int)$filteredKpi['order_count'] === 1 ? '' : 's' ?>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-label">All-Time Delivered</div>
        <div class="kpi-value"><?= formatINR((float)$allTimeKpi['revenue']) ?></div>
        <div class="kpi-sub">
            <?= (int)$allTimeKpi['order_count'] ?> total Delivered order<?= (int)$allTimeKpi['order_count'] === 1 ? '' : 's' ?>
        </div>
    </div>
</div>

<div class="panel">
    <form method="get" class="analytics-filters">
        <div class="filter-item">
            <label for="yearFilter">Select Year</label>
            <select id="yearFilter" name="year" class="form-control" onchange="this.form.submit()">
                <?php foreach ($availableYears as $yr): ?>
                    <option value="<?= $yr ?>" <?= $selectedYear === $yr ? 'selected' : '' ?>><?= $yr ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-item">
            <label for="monthFilter">Select Month</label>
            <select id="monthFilter" name="month" class="form-control" onchange="this.form.submit()">
                <option value="0" <?= $selectedMonth === 0 ? 'selected' : '' ?>>All Months (Jan – Dec)</option>
                <?php foreach ($monthFullNames as $mNum => $mName): ?>
                    <option value="<?= $mNum ?>" <?= $selectedMonth === $mNum ? 'selected' : '' ?>><?= e($mName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button type="submit" class="btn btn-primary">Apply Filter</button>
            <?php if ($selectedYear !== $currentYear || $selectedMonth !== 0): ?>
                <a href="<?= BASE_URL ?>/admin/revenue_analytics.php" class="btn btn-ghost">Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<div class="chart-grid">
    <div class="panel">
        <div class="panel-head">
            <div>
                <h2>Monthly Revenue (Jan – Dec <?= $selectedYear ?>)</h2>
                <div style="font-size:0.82rem; color:var(--ad-muted);">
                    Year <?= $selectedYear ?> Total: <strong><?= formatINR($selectedYearTotalFromMonths) ?></strong>
                </div>
            </div>
            <span class="badge badge-green">Delivered Only</span>
        </div>
        <div id="monthlyRevenueChart" class="chart-box" data-chart='<?= e(json_encode($monthlyChartData)) ?>'></div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <div>
                <h2>Yearly Revenue (All Years)</h2>
                <div style="font-size:0.82rem; color:var(--ad-muted);">
                    Cumulative Total: <strong><?= formatINR($yearlyGrandTotal) ?></strong>
                </div>
            </div>
            <span class="badge badge-blue">Annual Trend</span>
        </div>
        <div id="yearlyRevenueChart" class="chart-box" data-chart='<?= e(json_encode($yearlyChartData)) ?>'></div>
    </div>
</div>

<div class="grid-2">
    <div class="panel">
        <div class="panel-head">
            <h2>Monthly Breakdown — <?= $selectedYear ?></h2>
        </div>
        <div class="table-wrap">
            <table class="ad-table">
                <thead>
                    <tr>
                        <th>Month</th>
                        <th>Delivered Orders</th>
                        <th>Revenue (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($monthlyChartData as $mRow): ?>
                        <tr class="<?= $mRow['highlight'] ? 'row-highlight' : '' ?>">
                            <td><strong><?= e($mRow['fullLabel']) ?></strong></td>
                            <td><?= (int)$mRow['order_count'] ?></td>
                            <td><strong><?= formatINR((float)$mRow['revenue']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <h2>Delivered Orders — <?= e($filteredLabel) ?></h2>
            <a href="<?= BASE_URL ?>/admin/orders.php?status=Delivered" class="btn btn-outline btn-sm">View in Orders</a>
        </div>
        <div class="table-wrap">
            <table class="ad-table ad-mobile-cards">
                <thead>
                    <tr>
                        <th>Order #</th>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($deliveredOrders)): ?>
                        <tr>
                            <td colspan="4" style="color:var(--ad-muted);">
                                No Delivered orders found for <?= e($filteredLabel) ?>.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($deliveredOrders as $do): ?>
                            <tr>
                                <td class="ad-cell-primary" data-label="Order #">
                                    <a href="<?= BASE_URL ?>/admin/order_detail.php?id=<?= (int)$do['id'] ?>" style="color:var(--ad-primary); font-weight:700;">
                                        <?= e($do['order_number']) ?>
                                    </a>
                                </td>
                                <td data-label="Date" style="font-size:0.82rem;"><?= e(date('d M Y, h:i A', strtotime($do['created_at']))) ?></td>
                                <td data-label="Customer">
                                    <strong><?= e($do['customer_name']) ?></strong>
                                    <div style="font-size:0.76rem; color:var(--ad-muted);">
                                        <?= $do['payment_method'] === 'cod' ? 'Cash on Delivery' : 'UPI Payment' ?>
                                    </div>
                                </td>
                                <td data-label="Amount"><strong><?= formatINR((float)$do['total_amount']) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_bottom.php'; ?>
