<?php
require_once __DIR__ . '/inc/config.php';
require_once __DIR__ . '/inc/icons.php';
require_once __DIR__ . '/inc/finance.php';
require_auth();

finance_ensure_tables($pdo);

$adminUser = (string)($_SESSION['admin_user'] ?? 'admin');
$range = (string)($_GET['range'] ?? 'since_start');
$customFrom = isset($_GET['from']) ? (string)$_GET['from'] : null;
$customTo   = isset($_GET['to']) ? (string)$_GET['to'] : null;
$selectedPanelId = isset($_GET['panel_id']) && ctype_digit((string)$_GET['panel_id']) ? (int)$_GET['panel_id'] : null;

$buildRedirect = static function (?int $pid, string $r, ?string $f, ?string $t): string {
    $q = ['range' => $r];
    if ($pid !== null && $pid > 0) $q['panel_id'] = $pid;
    if ($r === 'custom' && $f) $q['from'] = $f;
    if ($r === 'custom' && $t) $q['to'] = $t;
    return 'finance.php?' . http_build_query($q);
};

// Handle POST Actions (CSRF protected)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check_post();
    $act = (string)($_POST['action'] ?? '');
    $pid = (int)($_POST['panel_id'] ?? 0);
    $retRange = (string)($_POST['ret_range'] ?? $range);
    $retFrom  = isset($_POST['ret_from']) ? (string)$_POST['ret_from'] : $customFrom;
    $retTo    = isset($_POST['ret_to']) ? (string)$_POST['ret_to'] : $customTo;

    if ($act === 'save_settings') {
        $startDate = (string)($_POST['start_date'] ?? '');
        $initialCost = (int)preg_replace('/[^0-9]/', '', (string)($_POST['initial_cost'] ?? '0'));
        $notes = (string)($_POST['notes'] ?? '');
        $res = finance_save_panel_settings($pdo, $pid, $startDate, $initialCost, $notes, $adminUser);
        flash($res['ok'] ? 'success' : 'error', $res['msg']);
    } elseif ($act === 'add_expense') {
        $type = (string)($_POST['expense_type'] ?? 'other');
        $title = (string)($_POST['title'] ?? '');
        $amount = (int)preg_replace('/[^0-9]/', '', (string)($_POST['amount'] ?? '0'));
        $expDate = (string)($_POST['expense_date'] ?? finance_today());
        $note = (string)($_POST['note'] ?? '');
        $res = finance_add_expense($pdo, $pid, $type, $title, $amount, $expDate, $note, $adminUser);
        flash($res['ok'] ? 'success' : 'error', $res['msg']);
    } elseif ($act === 'update_expense') {
        $expId = (int)($_POST['expense_id'] ?? 0);
        $type = (string)($_POST['expense_type'] ?? 'other');
        $title = (string)($_POST['title'] ?? '');
        $amount = (int)preg_replace('/[^0-9]/', '', (string)($_POST['amount'] ?? '0'));
        $expDate = (string)($_POST['expense_date'] ?? finance_today());
        $note = (string)($_POST['note'] ?? '');
        $res = finance_update_expense($pdo, $expId, $pid, $type, $title, $amount, $expDate, $note, $adminUser);
        flash($res['ok'] ? 'success' : 'error', $res['msg']);
    } elseif ($act === 'delete_expense') {
        $expId = (int)($_POST['expense_id'] ?? 0);
        $res = finance_delete_expense($pdo, $expId, $pid, $adminUser);
        flash($res['ok'] ? 'success' : 'error', $res['msg']);
    }

    header('Location: ' . $buildRedirect($pid > 0 ? $pid : $selectedPanelId, $retRange, $retFrom, $retTo));
    exit;
}

// Compute report first to determine default selected panel if none explicitly chosen
$allPanelsCheck = $pdo->query("SELECT id FROM marzban_panel ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
if ($selectedPanelId === null && !empty($allPanelsCheck)) {
    $selectedPanelId = (int)$allPanelsCheck[0];
} elseif ($selectedPanelId !== null && !in_array($selectedPanelId, array_map('intval', $allPanelsCheck), true)) {
    $selectedPanelId = !empty($allPanelsCheck) ? (int)$allPanelsCheck[0] : null;
}

$report = finance_compute_report($pdo, $range, $customFrom, $customTo, $selectedPanelId);
$totals = $report['totals'];
$panels = $report['panels'];
$selPanel = ($selectedPanelId !== null && isset($panels[$selectedPanelId])) ? $panels[$selectedPanelId] : null;
$expenseTypes = finance_expense_types();

$fmtMoney = static function (int $val): string {
    return ($val < 0 ? '-' : '') . number_format(abs($val)) . ' تومان';
};

$pageTitle = 'مدیریت مالی و سود و زیان پنل‌ها';
$pageLede = 'محاسبه دقیق و مستقل درآمد، هزینه‌ها و سود خالص هر پنل بر اساس داده‌های واقعی فروش (منطقه زمانی: ترکیه UTC+3 — شروع روز از ۰۰:۰۰)';
$activeNav = 'finance';
$showPageHead = true;
include __DIR__ . '/inc/layout_head.php';
?>

<style>
.fin-legend { display:flex; gap:16px; flex-wrap:wrap; font-size:.8rem; color:var(--t2); align-items:center; }
.fin-dot { width:10px; height:10px; border-radius:3px; display:inline-block; margin-left:5px; vertical-align:middle; }
.fin-profit-pos { color:var(--ok, #22C55E); font-weight:700; }
.fin-profit-neg { color:var(--no, #F43F5E); font-weight:700; }
.fin-panel-tabs { display:flex; gap:8px; flex-wrap:wrap; margin-bottom:16px; }
.fin-panel-tab { padding:8px 14px; border-radius:10px; border:1px solid var(--bd); background:var(--s2); color:var(--t2); text-decoration:none; font-size:.82rem; font-weight:600; transition:.15s; }
.fin-panel-tab:hover { border-color:var(--ac); color:var(--t1); }
.fin-panel-tab.active { background:var(--ac); color:#fff; border-color:var(--ac); }
.fin-form-grid { display:grid; grid-template-columns:repeat(auto-fit, minmax(175px, 1fr)); gap:12px; }
.fin-field label { display:block; font-size:.78rem; color:var(--t2); margin-bottom:5px; font-weight:600; }
.fin-field input, .fin-field select, .fin-field textarea { width:100%; padding:9px 11px; border-radius:9px; border:1px solid var(--bd); background:var(--s1); color:var(--t1); font-size:.84rem; font-family:inherit; }
.fin-tz-pill { display:inline-flex; align-items:center; gap:6px; padding:5px 12px; border-radius:999px; background:var(--s2); border:1px solid var(--bd); font-size:.76rem; color:var(--t2); margin-bottom:14px; }
.fin-modal-bg { position:fixed; inset:0; background:rgba(0,0,0,.65); display:none; align-items:center; justify-content:center; z-index:999; padding:16px; }
.fin-modal-bg.open { display:flex; }
.fin-modal { background:var(--s1); border:1px solid var(--bd); border-radius:16px; padding:22px; width:100%; max-width:480px; }
.fin-custom-form { display:flex; gap:8px; align-items:center; flex-wrap:wrap; margin-top:10px; }
.fin-custom-form input[type=date] { padding:6px 10px; border-radius:8px; border:1px solid var(--bd); background:var(--s2); color:var(--t1); font-size:.82rem; }
</style>

<div class="fin-tz-pill fade-up">
    <span>🕒 منطقه زمانی گزارش‌گیری: <b>ترکیه (Europe/Istanbul — شروع روز ۰۰:۰۰)</b></span>
    <span>|</span>
    <span>📅 تاریخ امروز ترکیه: <b dir="ltr"><?= htmlspecialchars($report['today_istanbul']) ?></b></span>
</div>

<!-- Range Tabs -->
<div class="card fade-up" style="margin-bottom:18px;padding:14px 16px;">
    <div class="range-tabs" style="margin-bottom:0;">
        <?php
        $rangeLabels = [
            'since_start' => 'از تاریخ شروع فعالیت تا امروز',
            'daily'       => 'گزارش روزانه (امروز)',
            'weekly'      => 'گزارش هفتگی (۷ روز)',
            'monthly'     => 'گزارش ماهانه (۳۰ روز)',
            'custom'      => 'بازه زمانی دلخواه',
        ];
        foreach ($rangeLabels as $rk => $rl):
            $href = $buildRedirect($selectedPanelId, $rk, $report['window_from'] ?: $report['today_istanbul'], $report['window_to']);
        ?>
            <a href="<?= htmlspecialchars($href) ?>" class="<?= $report['range'] === $rk ? 'active' : '' ?>"><?= $rl ?></a>
        <?php endforeach; ?>
    </div>
    <?php if ($report['range'] === 'custom'): ?>
        <form method="get" action="finance.php" class="fin-custom-form">
            <input type="hidden" name="range" value="custom">
            <?php if ($selectedPanelId !== null): ?>
                <input type="hidden" name="panel_id" value="<?= $selectedPanelId ?>">
            <?php endif; ?>
            <label style="font-size:.8rem;color:var(--t2);">از تاریخ:</label>
            <input type="date" name="from" value="<?= htmlspecialchars((string)$report['window_from']) ?>" required>
            <label style="font-size:.8rem;color:var(--t2);">تا تاریخ:</label>
            <input type="date" name="to" value="<?= htmlspecialchars((string)$report['window_to']) ?>" required>
            <button type="submit" class="btn btn-ok" style="padding:7px 16px;font-size:.82rem;">اعمال بازه</button>
        </form>
    <?php endif; ?>
</div>

<!-- Global Business KPI Stats -->
<div class="stats fade-up">
    <div class="stat ok">
        <div class="stat-label">درآمد کل تمام پنل‌ها</div>
        <div class="stat-num"><?= number_format($totals['total_revenue']) ?> <span style="font-size:.75rem;opacity:.75;">تومان</span></div>
        <div class="stat-meta">فروش سرویس + تمدیدهای پرداخت‌شده</div>
    </div>
    <div class="stat no">
        <div class="stat-label">مجموع هزینه‌های تمام پنل‌ها</div>
        <div class="stat-num" style="color:var(--no);"><?= number_format($totals['total_expenses']) ?> <span style="font-size:.75rem;opacity:.75;">تومان</span></div>
        <div class="stat-meta">خرید اولیه + تمدید سرور + هزینه‌های جانبی</div>
    </div>
    <div class="stat <?= $totals['net_profit'] >= 0 ? 'ok' : 'no' ?>">
        <div class="stat-label">سود خالص کل کسب‌وکار</div>
        <div class="stat-num" style="color:<?= $totals['net_profit'] >= 0 ? 'var(--ok)' : 'var(--no)' ?>;">
            <?= ($totals['net_profit'] < 0 ? '-' : '') . number_format(abs($totals['net_profit'])) ?> <span style="font-size:.75rem;opacity:.75;">تومان</span>
        </div>
        <div class="stat-meta"><?= $totals['net_profit'] >= 0 ? 'وضعیت سودده' : 'وضعیت زیان‌ده' ?> (درآمد − هزینه‌ها)</div>
    </div>
    <div class="stat">
        <div class="stat-label">مجموع تعداد فروش و تمدید</div>
        <div class="stat-num"><?= number_format($totals['sales_count']) ?></div>
        <div class="stat-meta">در <?= count($panels) ?> پنل ثبت‌شده</div>
    </div>
</div>

<?php if ($report['unmapped']['sales_count'] > 0): ?>
    <div class="notice notice-warn fade-up">
        ⚠️ تعداد <b><?= number_format($report['unmapped']['sales_count']) ?></b> فروش/تمدید به مبلغ <b><?= $fmtMoney($report['unmapped']['total_revenue']) ?></b> دارای نام پنل نامشخص یا حذف‌شده هستند و طبق قوانین سیستم به هیچ پنلی به‌صورت تصادفی نسبت داده نشده‌اند.
    </div>
<?php endif; ?>

<!-- Per-Panel Revenue / Expense / Profit Grouped Bar Chart -->
<div class="card fade-up" style="margin-bottom:18px;">
    <div class="card-head" style="flex-wrap:wrap;gap:10px;">
        <div>
            <div class="card-title">📊 نمودار مقایسه درآمد، هزینه و سود خالص به تفکیک پنل‌ها</div>
            <div class="card-subtitle">روی ستون هر پنل کلیک کنید تا گزارش اختصاصی و هزینه‌های آن پنل باز شود</div>
        </div>
        <div class="fin-legend">
            <span><i class="fin-dot" style="background:#22C55E;"></i>درآمد فروش</span>
            <span><i class="fin-dot" style="background:#F43F5E;"></i>مجموع هزینه‌ها</span>
            <span><i class="fin-dot" style="background:#8B5CF6;"></i>سود خالص</span>
        </div>
    </div>
    <div class="panel-finance-chart"
         data-panels="<?= htmlspecialchars(json_encode($report['chart_data'], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>"
         data-link-base="<?= htmlspecialchars('finance.php?range=' . urlencode($report['range']) . ($report['range'] === 'custom' ? '&from=' . urlencode((string)$report['window_from']) . '&to=' . urlencode((string)$report['window_to']) : '') . '&panel_id=') ?>">
    </div>
</div>

<!-- All Panels Breakdown Table -->
<div class="card fade-up" style="margin-bottom:20px;">
    <div class="card-head">
        <div>
            <div class="card-title">گزارش مالی تفکیکی هر پنل</div>
            <div class="card-subtitle">محاسبات هر پنل از تاریخ شروع اختصاصی خودش به‌صورت کاملاً مستقل انجام می‌شود</div>
        </div>
    </div>
    <div class="tbl-wrap">
        <table class="tbl-sm">
            <thead>
                <tr>
                    <th>پنل / سرور</th>
                    <th>تاریخ شروع</th>
                    <th>تعداد فروش</th>
                    <th>درآمد فروش</th>
                    <th>مجموع هزینه‌ها</th>
                    <th>سود خالص</th>
                    <th>عملیات</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($panels)): ?>
                    <tr><td colspan="7"><div class="empty" style="padding:24px;">هیچ پنلی در سیستم ثبت نشده است.</div></td></tr>
                <?php else: foreach ($panels as $p):
                    $isSel = ($selPanel && $selPanel['id'] === $p['id']);
                ?>
                    <tr style="<?= $isSel ? 'background:rgba(124,58,237,.08);' : '' ?>">
                        <td>
                            <div style="font-weight:700;"><?= htmlspecialchars($p['name_panel']) ?></div>
                            <div class="cf" style="font-size:.74rem;opacity:.75;">کد: <?= htmlspecialchars($p['code_panel'] ?: '-') ?> | نوع: <?= htmlspecialchars($p['type'] ?: '-') ?></div>
                        </td>
                        <td dir="ltr" style="white-space:nowrap;">
                            <?= htmlspecialchars($p['start_date']) ?>
                            <?php if (!$p['has_saved_settings']): ?>
                                <div style="font-size:.7rem;color:var(--warn);">پیش‌فرض (تنظیم‌نشده)</div>
                            <?php endif; ?>
                        </td>
                        <td class="cn">
                            <b><?= number_format($p['sales_count']) ?></b>
                            <div style="font-size:.72rem;opacity:.7;">جدید: <?= $p['new_sales_count'] ?> | تمدید: <?= $p['renewal_sales_count'] ?></div>
                        </td>
                        <td class="cn" style="color:var(--ok);font-weight:600;white-space:nowrap;"><?= $fmtMoney($p['total_revenue']) ?></td>
                        <td class="cn" style="color:var(--no);font-weight:600;white-space:nowrap;">
                            <?= $fmtMoney($p['total_expenses']) ?>
                            <div style="font-size:.71rem;opacity:.7;color:var(--t2);">
                                اولیه: <?= number_format($p['initial_cost_applied'] + $p['initial_extra_exp']) ?> | تمدید: <?= number_format($p['renewal_expenses']) ?> | جانبی: <?= number_format($p['other_expenses']) ?>
                            </div>
                        </td>
                        <td class="cn" style="white-space:nowrap;">
                            <span class="<?= $p['net_profit'] >= 0 ? 'fin-profit-pos' : 'fin-profit-neg' ?>">
                                <?= $fmtMoney($p['net_profit']) ?>
                            </span>
                        </td>
                        <td>
                            <a href="<?= htmlspecialchars($buildRedirect($p['id'], $report['range'], $report['window_from'], $report['window_to'])) ?>#panel-workspace"
                               class="btn <?= $isSel ? 'btn-ok' : 'btn-ghost' ?>" style="padding:5px 12px;font-size:.76rem;white-space:nowrap;">
                                <?= $isSel ? 'پنل انتخاب‌شده' : 'مدیریت مالی' ?>
                            </a>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Dedicated Per-Panel Management Workspace -->
<?php if ($selPanel): ?>
<div id="panel-workspace" class="fade-up">
    <div class="fin-panel-tabs">
        <?php foreach ($panels as $p): ?>
            <a href="<?= htmlspecialchars($buildRedirect($p['id'], $report['range'], $report['window_from'], $report['window_to'])) ?>#panel-workspace"
               class="fin-panel-tab <?= $p['id'] === $selPanel['id'] ? 'active' : '' ?>">
                🖥️ <?= htmlspecialchars(trunc($p['name_panel'], 30)) ?>
            </a>
        <?php endforeach; ?>
    </div>

    <div class="card" style="margin-bottom:18px;">
        <div class="card-head" style="flex-wrap:wrap;gap:8px;">
            <div>
                <div class="card-title">مدیریت مالی اختصاصی: <?= htmlspecialchars($selPanel['name_panel']) ?></div>
                <div class="card-subtitle">
                    بازه مؤثر محاسبه این پنل:
                    <b dir="ltr"><?= htmlspecialchars($selPanel['eff_from']) ?></b> تا <b dir="ltr"><?= htmlspecialchars($selPanel['eff_to']) ?></b>
                    (شروع فعالیت پنل: <b dir="ltr"><?= htmlspecialchars($selPanel['start_date']) ?></b>)
                </div>
            </div>
        </div>

        <div class="stats" style="margin-bottom:4px;">
            <div class="stat ok">
                <div class="stat-label">درآمد این پنل</div>
                <div class="stat-num" style="font-size:1.25rem;"><?= $fmtMoney($selPanel['total_revenue']) ?></div>
                <div class="stat-meta">خرید جدید: <?= number_format($selPanel['new_sales_revenue']) ?> | تمدید: <?= number_format($selPanel['renewal_revenue']) ?></div>
            </div>
            <div class="stat no">
                <div class="stat-label">هزینه‌های این پنل</div>
                <div class="stat-num" style="font-size:1.25rem;color:var(--no);"><?= $fmtMoney($selPanel['total_expenses']) ?></div>
                <div class="stat-meta">اولیه: <?= number_format($selPanel['initial_cost_applied'] + $selPanel['initial_extra_exp']) ?> | تمدید: <?= number_format($selPanel['renewal_expenses']) ?> | جانبی: <?= number_format($selPanel['other_expenses']) ?></div>
            </div>
            <div class="stat <?= $selPanel['net_profit'] >= 0 ? 'ok' : 'no' ?>">
                <div class="stat-label">سود خالص این پنل</div>
                <div class="stat-num" style="font-size:1.25rem;color:<?= $selPanel['net_profit'] >= 0 ? 'var(--ok)' : 'var(--no)' ?>;"><?= $fmtMoney($selPanel['net_profit']) ?></div>
                <div class="stat-meta">فرمول: درآمد پنل − هزینه‌های پنل</div>
            </div>
            <div class="stat">
                <div class="stat-label">تعداد فروش پنل</div>
                <div class="stat-num" style="font-size:1.25rem;"><?= number_format($selPanel['sales_count']) ?></div>
                <div class="stat-meta">خرید: <?= $selPanel['new_sales_count'] ?> | تمدید: <?= $selPanel['renewal_sales_count'] ?></div>
            </div>
        </div>
    </div>

    <div class="two-col" style="margin-bottom:18px;">
        <!-- Panel Initial Settings Form -->
        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">⚙️ تنظیمات شروع فعالیت و مبلغ خرید اولیه سرور</div>
                    <div class="card-subtitle">تمام درآمدها و هزینه‌های این پنل از تاریخ شروع محاسبه می‌شوند</div>
                </div>
            </div>
            <form method="post" action="finance.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_settings">
                <input type="hidden" name="panel_id" value="<?= $selPanel['id'] ?>">
                <input type="hidden" name="ret_range" value="<?= htmlspecialchars($report['range']) ?>">
                <input type="hidden" name="ret_from" value="<?= htmlspecialchars((string)$report['window_from']) ?>">
                <input type="hidden" name="ret_to" value="<?= htmlspecialchars((string)$report['window_to']) ?>">
                <div class="fin-form-grid">
                    <div class="fin-field">
                        <label>تاریخ خرید / شروع فعالیت سرور (میلادی)</label>
                        <input type="date" name="start_date" value="<?= htmlspecialchars($selPanel['start_date']) ?>" required>
                    </div>
                    <div class="fin-field">
                        <label>مبلغ اولیه خرید سرور (تومان)</label>
                        <input type="number" name="initial_cost" min="0" step="1000" value="<?= (int)$selPanel['initial_cost'] ?>" required>
                    </div>
                </div>
                <div class="fin-field" style="margin-top:12px;">
                    <label>توضیحات سرور (اختیاری)</label>
                    <input type="text" name="notes" value="<?= htmlspecialchars($selPanel['notes']) ?>" placeholder="مثلاً: سرور هتزنر ترکیه - تمدید ماهانه پنجم هر ماه">
                </div>
                <div style="margin-top:14px;">
                    <button type="submit" class="btn btn-ok">ذخیره تنظیمات مالی پنل</button>
                </div>
            </form>
        </div>

        <!-- Add Expense Form -->
        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">➕ ثبت هزینه جدید برای این پنل</div>
                    <div class="card-subtitle">این هزینه فقط برای پنل انتخاب‌شده ثبت می‌شود و با سایر پنل‌ها ترکیب نخواهد شد</div>
                </div>
            </div>
            <form method="post" action="finance.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_expense">
                <input type="hidden" name="panel_id" value="<?= $selPanel['id'] ?>">
                <input type="hidden" name="ret_range" value="<?= htmlspecialchars($report['range']) ?>">
                <input type="hidden" name="ret_from" value="<?= htmlspecialchars((string)$report['window_from']) ?>">
                <input type="hidden" name="ret_to" value="<?= htmlspecialchars((string)$report['window_to']) ?>">
                <div class="fin-form-grid">
                    <div class="fin-field">
                        <label>نوع هزینه</label>
                        <select name="expense_type" required>
                            <?php foreach ($expenseTypes as $tk => $tl): ?>
                                <option value="<?= htmlspecialchars($tk) ?>"><?= htmlspecialchars($tl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="fin-field">
                        <label>مبلغ هزینه (تومان)</label>
                        <input type="number" name="amount" min="1" step="1000" placeholder="مثلاً 1500000" required>
                    </div>
                    <div class="fin-field">
                        <label>تاریخ هزینه (به وقت ترکیه)</label>
                        <input type="date" name="expense_date" value="<?= htmlspecialchars($report['today_istanbul']) ?>" required>
                    </div>
                    <div class="fin-field">
                        <label>عنوان هزینه</label>
                        <input type="text" name="title" placeholder="مثلاً: تمدید سرور دی‌ماه" required>
                    </div>
                </div>
                <div class="fin-field" style="margin-top:12px;">
                    <label>توضیحات تکمیلی (اختیاری)</label>
                    <input type="text" name="note" placeholder="شماره فاکتور یا توضیح هزینه...">
                </div>
                <div style="margin-top:14px;">
                    <button type="submit" class="btn btn-ok">ثبت هزینه در این پنل</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Expenses Table for Selected Panel -->
    <div class="card" style="margin-bottom:18px;">
        <div class="card-head">
            <div>
                <div class="card-title">📋 هزینه‌های ثبت‌شده برای <?= htmlspecialchars($selPanel['name_panel']) ?></div>
                <div class="card-subtitle">امکان ویرایش و حذف هر هزینه با ثبت خودکار در تاریخچه تغییرات</div>
            </div>
        </div>
        <div class="tbl-wrap">
            <table class="tbl-sm">
                <thead>
                    <tr>
                        <th>تاریخ</th>
                        <th>نوع</th>
                        <th>عنوان و توضیحات</th>
                        <th>مبلغ</th>
                        <th>وضعیت در بازه فعلی</th>
                        <th>عملیات</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($report['selected_expenses'])): ?>
                        <tr><td colspan="6"><div class="empty" style="padding:22px;">هنوز هزینه دستی برای این پنل ثبت نشده است.</div></td></tr>
                    <?php else: foreach ($report['selected_expenses'] as $exp): ?>
                        <tr>
                            <td dir="ltr" style="white-space:nowrap;"><?= htmlspecialchars($exp['expense_date']) ?></td>
                            <td><span class="tag tag-info"><?= htmlspecialchars(finance_expense_type_label($exp['expense_type'])) ?></span></td>
                            <td>
                                <b><?= htmlspecialchars($exp['title']) ?></b>
                                <?php if (!empty($exp['note'])): ?>
                                    <div style="font-size:.75rem;opacity:.75;"><?= htmlspecialchars($exp['note']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td class="cn" style="color:var(--no);font-weight:700;white-space:nowrap;"><?= $fmtMoney((int)$exp['amount']) ?></td>
                            <td>
                                <?php if (!empty($exp['in_range'])): ?>
                                    <span class="tag tag-ok">محاسبه‌شده در بازه</span>
                                <?php else: ?>
                                    <span class="tag tag-plain">خارج از بازه انتخابی</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <button type="button" class="btn btn-ghost" style="padding:4px 10px;font-size:.76rem;"
                                        onclick='openEditExpenseModal(<?= htmlspecialchars(json_encode([
                                            "id" => (int)$exp["id"],
                                            "expense_type" => $exp["expense_type"],
                                            "title" => $exp["title"],
                                            "amount" => (int)$exp["amount"],
                                            "expense_date" => $exp["expense_date"],
                                            "note" => $exp["note"] ?? "",
                                        ], JSON_UNESCAPED_UNICODE), ENT_QUOTES) ?>)'>ویرایش</button>
                                <form method="post" action="finance.php" style="display:inline;" onsubmit="return confirm('آیا از حذف این هزینه مطمئن هستید؟ این تغییر در تاریخچه ثبت خواهد شد.');">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_expense">
                                    <input type="hidden" name="panel_id" value="<?= $selPanel['id'] ?>">
                                    <input type="hidden" name="expense_id" value="<?= (int)$exp['id'] ?>">
                                    <input type="hidden" name="ret_range" value="<?= htmlspecialchars($report['range']) ?>">
                                    <input type="hidden" name="ret_from" value="<?= htmlspecialchars((string)$report['window_from']) ?>">
                                    <input type="hidden" name="ret_to" value="<?= htmlspecialchars((string)$report['window_to']) ?>">
                                    <button type="submit" class="btn btn-no" style="padding:4px 10px;font-size:.76rem;">حذف</button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="two-col">
        <!-- Recent Sales for Selected Panel -->
        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">💰 فروش‌ها و تمدیدهای اخیر این پنل (در بازه انتخابی)</div>
                    <div class="card-subtitle">نمایش حداکثر ۳۰ رکورد اخیر به وقت ترکیه</div>
                </div>
            </div>
            <div class="tbl-wrap">
                <table class="tbl-sm">
                    <thead>
                        <tr>
                            <th>نوع</th>
                            <th>نام سرویس</th>
                            <th>مبلغ</th>
                            <th>تاریخ (ترکیه)</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report['selected_sales'])): ?>
                            <tr><td colspan="4"><div class="empty" style="padding:20px;">فروشی در این بازه برای این پنل یافت نشد.</div></td></tr>
                        <?php else: foreach ($report['selected_sales'] as $sl): ?>
                            <tr>
                                <td><span class="tag <?= $sl['kind'] === 'خرید جدید' ? 'tag-ok' : 'tag-info' ?>"><?= htmlspecialchars($sl['kind']) ?></span></td>
                                <td dir="ltr"><?= htmlspecialchars($sl['username']) ?></td>
                                <td class="cn" style="color:var(--ok);font-weight:600;"><?= number_format((int)$sl['amount']) ?></td>
                                <td dir="ltr" style="font-size:.78rem;white-space:nowrap;"><?= htmlspecialchars($sl['date_tr']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Audit Log for Selected Panel -->
        <div class="card">
            <div class="card-head">
                <div>
                    <div class="card-title">🧾 تاریخچه تغییرات مالی این پنل</div>
                    <div class="card-subtitle">ثبت خودکار ایجاد، ویرایش، حذف هزینه‌ها و تغییر تنظیمات</div>
                </div>
            </div>
            <div class="tbl-wrap">
                <table class="tbl-sm">
                    <thead>
                        <tr>
                            <th>عملیات</th>
                            <th>جزئیات</th>
                            <th>ادمین</th>
                            <th>زمان</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($report['selected_logs'])): ?>
                            <tr><td colspan="4"><div class="empty" style="padding:20px;">هنوز تغییری ثبت نشده است.</div></td></tr>
                        <?php else:
                            $actMap = [
                                'create'          => ['tag-ok', 'ثبت هزینه'],
                                'update'          => ['tag-warn', 'ویرایش هزینه'],
                                'delete'          => ['tag-no', 'حذف هزینه'],
                                'settings_update' => ['tag-info', 'ویرایش تنظیمات'],
                            ];
                            foreach ($report['selected_logs'] as $lg):
                                [$aCls, $aLbl] = $actMap[$lg['action']] ?? ['tag-plain', $lg['action']];
                                $newJ = $lg['new_data'] ? json_decode($lg['new_data'], true) : null;
                                $oldJ = $lg['old_data'] ? json_decode($lg['old_data'], true) : null;
                                $summary = '';
                                if ($lg['action'] === 'settings_update' && is_array($newJ)) {
                                    $summary = 'شروع: ' . ($newJ['start_date'] ?? '') . ' | اولیه: ' . number_format((int)($newJ['initial_cost'] ?? 0));
                                } elseif ($lg['action'] === 'delete' && is_array($oldJ)) {
                                    $summary = ($oldJ['title'] ?? '') . ' (' . number_format((int)($oldJ['amount'] ?? 0)) . ' تومان)';
                                } elseif (is_array($newJ)) {
                                    $summary = ($newJ['title'] ?? '') . ' (' . number_format((int)($newJ['amount'] ?? 0)) . ' تومان)';
                                }
                        ?>
                            <tr>
                                <td><span class="tag <?= $aCls ?>"><?= $aLbl ?></span></td>
                                <td style="font-size:.78rem;"><?= htmlspecialchars($summary) ?></td>
                                <td style="font-size:.78rem;"><?= htmlspecialchars($lg['admin_user'] ?: '-') ?></td>
                                <td dir="ltr" style="font-size:.74rem;white-space:nowrap;"><?= htmlspecialchars((string)$lg['created_at']) ?></td>
                            </tr>
                        <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<!-- Edit Expense Modal -->
<div class="fin-modal-bg" id="edit-exp-modal">
    <div class="fin-modal">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;">
            <h3 style="margin:0;font-size:1rem;">✏️ ویرایش هزینه پنل</h3>
            <button type="button" class="btn btn-ghost" style="padding:3px 10px;" onclick="closeEditExpenseModal()">✕</button>
        </div>
        <form method="post" action="finance.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_expense">
            <input type="hidden" name="panel_id" value="<?= $selPanel['id'] ?>">
            <input type="hidden" name="expense_id" id="edit-exp-id" value="">
            <input type="hidden" name="ret_range" value="<?= htmlspecialchars($report['range']) ?>">
            <input type="hidden" name="ret_from" value="<?= htmlspecialchars((string)$report['window_from']) ?>">
            <input type="hidden" name="ret_to" value="<?= htmlspecialchars((string)$report['window_to']) ?>">
            <div class="fin-form-grid">
                <div class="fin-field">
                    <label>نوع هزینه</label>
                    <select name="expense_type" id="edit-exp-type" required>
                        <?php foreach ($expenseTypes as $tk => $tl): ?>
                            <option value="<?= htmlspecialchars($tk) ?>"><?= htmlspecialchars($tl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="fin-field">
                    <label>مبلغ (تومان)</label>
                    <input type="number" name="amount" id="edit-exp-amount" min="1" required>
                </div>
                <div class="fin-field">
                    <label>تاریخ</label>
                    <input type="date" name="expense_date" id="edit-exp-date" required>
                </div>
                <div class="fin-field">
                    <label>عنوان</label>
                    <input type="text" name="title" id="edit-exp-title" required>
                </div>
            </div>
            <div class="fin-field" style="margin-top:12px;">
                <label>توضیحات</label>
                <input type="text" name="note" id="edit-exp-note">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end;margin-top:16px;">
                <button type="button" class="btn btn-ghost" onclick="closeEditExpenseModal()">انصراف</button>
                <button type="submit" class="btn btn-ok">ذخیره تغییرات</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
function openEditExpenseModal(exp) {
    document.getElementById('edit-exp-id').value = exp.id;
    document.getElementById('edit-exp-type').value = exp.expense_type;
    document.getElementById('edit-exp-amount').value = exp.amount;
    document.getElementById('edit-exp-date').value = exp.expense_date;
    document.getElementById('edit-exp-title').value = exp.title;
    document.getElementById('edit-exp-note').value = exp.note || '';
    document.getElementById('edit-exp-modal').classList.add('open');
}
function closeEditExpenseModal() {
    document.getElementById('edit-exp-modal').classList.remove('open');
}
var modalBg = document.getElementById('edit-exp-modal');
if (modalBg) {
    modalBg.addEventListener('click', function (e) {
        if (e.target === modalBg) closeEditExpenseModal();
    });
}
</script>
<script src="js/finance-chart.js?v=<?= time() ?>" defer></script>

<?php include __DIR__ . '/inc/layout_foot.php'; ?>
