<?php
/**
 * Per-Panel Financial Management & Profit/Loss Calculation Engine
 *
 * - Independent financial tracking per panel (start_date, initial_cost, renewals, side expenses).
 * - Automatic revenue aggregation from `invoice` (paid purchases) and `service_other` (paid renewals/extras),
 *   strictly mapped by panel without double-counting and without randomly assigning unmapped sales.
 * - Day boundaries strictly follow Turkey timezone (Europe/Istanbul, UTC+3, 00:00:00 – 23:59:59).
 * - Non-destructive: daily resets or range switches never delete or alter historical sales/expenses.
 */

declare(strict_types=1);

const FINANCE_TZ = 'Europe/Istanbul';

function finance_tz(): DateTimeZone
{
    static $tz = null;
    if ($tz === null) {
        $tz = new DateTimeZone(FINANCE_TZ);
    }
    return $tz;
}

function finance_today(): string
{
    return (new DateTimeImmutable('now', finance_tz()))->format('Y-m-d');
}

function finance_valid_date(?string $date): ?string
{
    if ($date === null) {
        return null;
    }
    $date = trim($date);
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, finance_tz());
    if (!$dt || $dt->format('Y-m-d') !== $date) {
        return null;
    }
    return $date;
}

function finance_day_start_ts(string $ymd): int
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $ymd . ' 00:00:00', finance_tz());
    return $dt ? $dt->getTimestamp() : strtotime($ymd . ' 00:00:00');
}

function finance_day_end_ts(string $ymd): int
{
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $ymd . ' 23:59:59', finance_tz());
    return $dt ? $dt->getTimestamp() : strtotime($ymd . ' 23:59:59');
}

function finance_ts_to_istanbul_date(int $ts): string
{
    return (new DateTimeImmutable('@' . $ts))->setTimezone(finance_tz())->format('Y-m-d');
}

/**
 * Parse `service_other.time` (recorded in Asia/Tehran `Y/m/d H:i:s` or `Y-m-d H:i:s` or epoch)
 * into an exact UTC Unix timestamp for accurate Europe/Istanbul 00:00 boundary comparisons.
 */
function finance_parse_service_other_ts($raw): ?int
{
    if ($raw === null || $raw === '') {
        return null;
    }
    $s = trim((string)$raw);
    if (ctype_digit($s)) {
        return (int)$s;
    }
    $tehranTz = new DateTimeZone('Asia/Tehran');
    $normalized = str_replace('/', '-', $s);
    foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d'] as $fmt) {
        $dt = DateTimeImmutable::createFromFormat('!' . $fmt, $normalized, $tehranTz);
        if ($dt !== false) {
            return $dt->getTimestamp();
        }
    }
    $ts = strtotime($normalized);
    return $ts !== false ? $ts : null;
}

function finance_expense_types(): array
{
    return [
        'renewal' => 'تمدید سرور',
        'initial' => 'خرید اولیه / ارتقا سرور',
        'other'   => 'هزینه جانبی و سایر مخارج',
    ];
}

function finance_expense_type_label(string $type): string
{
    $map = finance_expense_types();
    return $map[$type] ?? 'سایر مخارج';
}

/**
 * Idempotently ensure the 3 additive financial tables exist without touching existing bot tables.
 */
function finance_ensure_tables(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS panel_finance_settings (
            id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            panel_id INT(11) UNSIGNED NOT NULL UNIQUE,
            code_panel VARCHAR(100) NULL,
            start_date DATE NOT NULL,
            initial_cost BIGINT NOT NULL DEFAULT 0,
            notes TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
            updated_by VARCHAR(100) NULL,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS panel_expenses (
            id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            panel_id INT(11) UNSIGNED NOT NULL,
            expense_type VARCHAR(32) NOT NULL DEFAULT 'other',
            title VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
            amount BIGINT NOT NULL DEFAULT 0,
            expense_date DATE NOT NULL,
            note TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
            created_by VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_panel_expense_date (panel_id, expense_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS panel_expense_logs (
            id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            panel_id INT(11) UNSIGNED NOT NULL,
            expense_id INT(11) UNSIGNED NULL,
            action VARCHAR(32) NOT NULL,
            old_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
            new_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
            admin_user VARCHAR(100) NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_panel_log_created (panel_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $ensured = true;
}

function finance_write_log(PDO $pdo, int $panelId, ?int $expenseId, string $action, ?array $oldData, ?array $newData, string $adminUser): void
{
    $stmt = $pdo->prepare("
        INSERT INTO panel_expense_logs (panel_id, expense_id, action, old_data, new_data, admin_user)
        VALUES (:pid, :eid, :act, :old_d, :new_d, :adm)
    ");
    $stmt->execute([
        ':pid'   => $panelId,
        ':eid'   => $expenseId,
        ':act'   => $action,
        ':old_d' => $oldData !== null ? json_encode($oldData, JSON_UNESCAPED_UNICODE) : null,
        ':new_d' => $newData !== null ? json_encode($newData, JSON_UNESCAPED_UNICODE) : null,
        ':adm'   => $adminUser,
    ]);
}

function finance_save_panel_settings(PDO $pdo, int $panelId, string $startDate, int $initialCost, string $notes, string $adminUser): array
{
    finance_ensure_tables($pdo);
    $validDate = finance_valid_date($startDate);
    if ($validDate === null) {
        return ['ok' => false, 'msg' => 'تاریخ شروع فعالیت نامعتبر است (فرمت مجاز: YYYY-MM-DD).'];
    }
    if ($initialCost < 0) {
        return ['ok' => false, 'msg' => 'مبلغ اولیه خرید سرور نمی‌تواند منفی باشد.'];
    }
    $stmtPanel = $pdo->prepare("SELECT id, code_panel, name_panel FROM marzban_panel WHERE id = ? LIMIT 1");
    $stmtPanel->execute([$panelId]);
    $panel = $stmtPanel->fetch(PDO::FETCH_ASSOC);
    if (!$panel) {
        return ['ok' => false, 'msg' => 'پنل موردنظر یافت نشد.'];
    }

    $stmtOld = $pdo->prepare("SELECT * FROM panel_finance_settings WHERE panel_id = ? LIMIT 1");
    $stmtOld->execute([$panelId]);
    $old = $stmtOld->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($old) {
        $upd = $pdo->prepare("
            UPDATE panel_finance_settings
            SET code_panel = :cp, start_date = :sd, initial_cost = :ic, notes = :nt, updated_by = :ub
            WHERE panel_id = :pid
        ");
        $upd->execute([
            ':cp'  => $panel['code_panel'] ?? null,
            ':sd'  => $validDate,
            ':ic'  => $initialCost,
            ':nt'  => trim($notes),
            ':ub'  => $adminUser,
            ':pid' => $panelId,
        ]);
    } else {
        $ins = $pdo->prepare("
            INSERT INTO panel_finance_settings (panel_id, code_panel, start_date, initial_cost, notes, updated_by)
            VALUES (:pid, :cp, :sd, :ic, :nt, :ub)
        ");
        $ins->execute([
            ':pid' => $panelId,
            ':cp'  => $panel['code_panel'] ?? null,
            ':sd'  => $validDate,
            ':ic'  => $initialCost,
            ':nt'  => trim($notes),
            ':ub'  => $adminUser,
        ]);
    }

    finance_write_log($pdo, $panelId, null, 'settings_update', $old, [
        'panel_id'     => $panelId,
        'start_date'   => $validDate,
        'initial_cost' => $initialCost,
        'notes'        => trim($notes),
    ], $adminUser);

    return ['ok' => true, 'msg' => 'تنظیمات مالی پنل با موفقیت ذخیره شد.'];
}

function finance_add_expense(PDO $pdo, int $panelId, string $type, string $title, int $amount, string $expenseDate, string $note, string $adminUser): array
{
    finance_ensure_tables($pdo);
    $validDate = finance_valid_date($expenseDate);
    if ($validDate === null) {
        return ['ok' => false, 'msg' => 'تاریخ هزینه نامعتبر است.'];
    }
    $title = trim($title);
    if ($title === '') {
        return ['ok' => false, 'msg' => 'عنوان هزینه الزامی است.'];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'msg' => 'مبلغ هزینه باید بزرگ‌تر از صفر باشد.'];
    }
    if (!array_key_exists($type, finance_expense_types())) {
        $type = 'other';
    }
    $stmtPanel = $pdo->prepare("SELECT id FROM marzban_panel WHERE id = ? LIMIT 1");
    $stmtPanel->execute([$panelId]);
    if (!$stmtPanel->fetchColumn()) {
        return ['ok' => false, 'msg' => 'پنل انتخاب‌شده نامعتبر است.'];
    }

    $stmt = $pdo->prepare("
        INSERT INTO panel_expenses (panel_id, expense_type, title, amount, expense_date, note, created_by)
        VALUES (:pid, :et, :t, :a, :ed, :n, :cb)
    ");
    $stmt->execute([
        ':pid' => $panelId,
        ':et'  => $type,
        ':t'   => $title,
        ':a'   => $amount,
        ':ed'  => $validDate,
        ':n'   => trim($note),
        ':cb'  => $adminUser,
    ]);
    $newId = (int)$pdo->lastInsertId();

    finance_write_log($pdo, $panelId, $newId, 'create', null, [
        'id'           => $newId,
        'panel_id'     => $panelId,
        'expense_type' => $type,
        'title'        => $title,
        'amount'       => $amount,
        'expense_date' => $validDate,
        'note'         => trim($note),
    ], $adminUser);

    return ['ok' => true, 'id' => $newId, 'msg' => 'هزینه جدید با موفقیت برای این پنل ثبت شد.'];
}

function finance_update_expense(PDO $pdo, int $expenseId, int $panelId, string $type, string $title, int $amount, string $expenseDate, string $note, string $adminUser): array
{
    finance_ensure_tables($pdo);
    $validDate = finance_valid_date($expenseDate);
    if ($validDate === null) {
        return ['ok' => false, 'msg' => 'تاریخ هزینه نامعتبر است.'];
    }
    $title = trim($title);
    if ($title === '' || $amount <= 0) {
        return ['ok' => false, 'msg' => 'عنوان معتبر و مبلغ بزرگ‌تر از صفر وارد کنید.'];
    }
    if (!array_key_exists($type, finance_expense_types())) {
        $type = 'other';
    }

    // Strict panel ownership check so expenses of different panels can never be mixed
    $stmtOld = $pdo->prepare("SELECT * FROM panel_expenses WHERE id = :id AND panel_id = :pid LIMIT 1");
    $stmtOld->execute([':id' => $expenseId, ':pid' => $panelId]);
    $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
    if (!$old) {
        return ['ok' => false, 'msg' => 'هزینه موردنظر در این پنل یافت نشد.'];
    }

    $upd = $pdo->prepare("
        UPDATE panel_expenses
        SET expense_type = :et, title = :t, amount = :a, expense_date = :ed, note = :n
        WHERE id = :id AND panel_id = :pid
    ");
    $upd->execute([
        ':et'  => $type,
        ':t'   => $title,
        ':a'   => $amount,
        ':ed'  => $validDate,
        ':n'   => trim($note),
        ':id'  => $expenseId,
        ':pid' => $panelId,
    ]);

    finance_write_log($pdo, $panelId, $expenseId, 'update', $old, [
        'id'           => $expenseId,
        'panel_id'     => $panelId,
        'expense_type' => $type,
        'title'        => $title,
        'amount'       => $amount,
        'expense_date' => $validDate,
        'note'         => trim($note),
    ], $adminUser);

    return ['ok' => true, 'msg' => 'تغییرات هزینه با موفقیت ذخیره و در تاریخچه ثبت شد.'];
}

function finance_delete_expense(PDO $pdo, int $expenseId, int $panelId, string $adminUser): array
{
    finance_ensure_tables($pdo);
    $stmtOld = $pdo->prepare("SELECT * FROM panel_expenses WHERE id = :id AND panel_id = :pid LIMIT 1");
    $stmtOld->execute([':id' => $expenseId, ':pid' => $panelId]);
    $old = $stmtOld->fetch(PDO::FETCH_ASSOC);
    if (!$old) {
        return ['ok' => false, 'msg' => 'هزینه موردنظر یافت نشد.'];
    }

    $del = $pdo->prepare("DELETE FROM panel_expenses WHERE id = :id AND panel_id = :pid");
    $del->execute([':id' => $expenseId, ':pid' => $panelId]);

    finance_write_log($pdo, $panelId, $expenseId, 'delete', $old, null, $adminUser);

    return ['ok' => true, 'msg' => 'هزینه با موفقیت حذف و در تاریخچه تغییرات ثبت شد.'];
}

/**
 * Compute full independent per-panel & global financial report for the chosen date range
 * using Europe/Istanbul (00:00) day boundaries.
 *
 * Supported $range values: 'since_start', 'daily', 'weekly', 'monthly', 'custom'
 */
function finance_compute_report(
    PDO $pdo,
    string $range = 'since_start',
    ?string $customFrom = null,
    ?string $customTo = null,
    ?int $selectedPanelId = null
): array {
    finance_ensure_tables($pdo);

    $today = finance_today();
    $allowedRanges = ['since_start', 'daily', 'weekly', 'monthly', 'custom'];
    if (!in_array($range, $allowedRanges, true)) {
        $range = 'since_start';
    }

    $todayDt = DateTimeImmutable::createFromFormat('!Y-m-d', $today, finance_tz());
    $windowFrom = null;
    $windowTo   = $today;

    if ($range === 'daily') {
        $windowFrom = $today;
        $windowTo   = $today;
    } elseif ($range === 'weekly') {
        $windowFrom = $todayDt->modify('-6 days')->format('Y-m-d');
        $windowTo   = $today;
    } elseif ($range === 'monthly') {
        $windowFrom = $todayDt->modify('-29 days')->format('Y-m-d');
        $windowTo   = $today;
    } elseif ($range === 'custom') {
        $f = finance_valid_date($customFrom) ?? $todayDt->modify('-29 days')->format('Y-m-d');
        $t = finance_valid_date($customTo) ?? $today;
        if ($f > $t) {
            [$f, $t] = [$t, $f];
        }
        $windowFrom = $f;
        $windowTo   = $t;
    }

    // 1. Load all panels and their independent financial settings
    $panelsRaw = $pdo->query("SELECT id, code_panel, name_panel, type, status FROM marzban_panel ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $settingsRaw = $pdo->query("SELECT * FROM panel_finance_settings")->fetchAll(PDO::FETCH_ASSOC);
    $settingsByPanel = [];
    foreach ($settingsRaw as $sr) {
        $settingsByPanel[(int)$sr['panel_id']] = $sr;
    }

    // Find earliest paid invoice timestamp per Service_location as sensible default start_date for panels not configured yet
    $earliestByLoc = [];
    try {
        $minRows = $pdo->query("
            SELECT Service_location, MIN(CAST(time_sell AS UNSIGNED)) AS min_ts
            FROM invoice
            WHERE LOWER(COALESCE(Status, '')) IN ('active','end_of_time','end_of_volume','sendedwarn','send_on_hold','disabled')
              AND CAST(price_product AS SIGNED) > 0
              AND CAST(time_sell AS UNSIGNED) > 0
            GROUP BY Service_location
        ")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($minRows as $mr) {
            $locKey = trim((string)($mr['Service_location'] ?? ''));
            if ($locKey !== '' && !empty($mr['min_ts'])) {
                $earliestByLoc[$locKey] = finance_ts_to_istanbul_date((int)$mr['min_ts']);
            }
        }
    } catch (Throwable $e) {
    }

    $panels = [];
    $mapByName = [];
    $mapByCode = [];

    foreach ($panelsRaw as $p) {
        $pid = (int)$p['id'];
        $pName = trim((string)($p['name_panel'] ?? ''));
        $pCode = trim((string)($p['code_panel'] ?? ''));
        $cfg = $settingsByPanel[$pid] ?? null;

        $defaultStart = $earliestByLoc[$pName] ?? ($earliestByLoc[$pCode] ?? $today);
        $startDate = $cfg ? (string)$cfg['start_date'] : $defaultStart;
        $initialCost = $cfg ? (int)$cfg['initial_cost'] : 0;

        // Effective window for this panel respects panel's independent start_date!
        if ($range === 'since_start') {
            $effFrom = $startDate;
            $effTo   = $today;
        } else {
            $effFrom = ($windowFrom > $startDate) ? $windowFrom : $startDate;
            $effTo   = $windowTo;
        }
        $windowValid = ($effFrom <= $effTo);

        $panels[$pid] = [
            'id'                   => $pid,
            'code_panel'           => $pCode,
            'name_panel'           => $pName,
            'type'                 => (string)($p['type'] ?? ''),
            'status'               => (string)($p['status'] ?? ''),
            'has_saved_settings'   => $cfg !== null,
            'start_date'           => $startDate,
            'initial_cost'         => $initialCost,
            'notes'                => $cfg ? (string)($cfg['notes'] ?? '') : '',
            'eff_from'             => $effFrom,
            'eff_to'               => $effTo,
            'eff_start_ts'         => $windowValid ? finance_day_start_ts($effFrom) : PHP_INT_MAX,
            'eff_end_ts'           => $windowValid ? finance_day_end_ts($effTo) : 0,
            'window_valid'         => $windowValid,
            'sales_count'          => 0,
            'new_sales_count'      => 0,
            'renewal_sales_count'  => 0,
            'new_sales_revenue'    => 0,
            'renewal_revenue'      => 0,
            'total_revenue'        => 0,
            'initial_cost_applied' => 0,
            'renewal_expenses'     => 0,
            'other_expenses'       => 0,
            'initial_extra_exp'    => 0,
            'total_expenses'       => 0,
            'net_profit'           => 0,
        ];

        if ($pName !== '') {
            $mapByName[$pName] = $pid;
        }
        if ($pCode !== '') {
            $mapByCode[$pCode] = $pid;
        }
    }

    $resolvePanelId = static function (?string $loc) use ($mapByName, $mapByCode): ?int {
        $k = trim((string)$loc);
        if ($k === '') {
            return null;
        }
        if (isset($mapByName[$k])) {
            return $mapByName[$k];
        }
        if (isset($mapByCode[$k])) {
            return $mapByCode[$k];
        }
        return null;
    };

    $unmapped = [
        'sales_count'   => 0,
        'total_revenue' => 0,
        'items'         => [],
    ];
    $selectedSales = [];

    // 2. Aggregate paid purchases from `invoice` (deduplicated strictly by id_invoice)
    $seenInvoices = [];
    $invStmt = $pdo->query("
        SELECT id_invoice, id_user, username, Service_location, name_product, price_product, time_sell, Status
        FROM invoice
        WHERE LOWER(COALESCE(Status, '')) IN ('active','end_of_time','end_of_volume','sendedwarn','send_on_hold','disabled')
          AND CAST(price_product AS SIGNED) > 0
        ORDER BY CAST(time_sell AS UNSIGNED) DESC
    ");
    while ($row = $invStmt->fetch(PDO::FETCH_ASSOC)) {
        $invId = (string)($row['id_invoice'] ?? '');
        if ($invId !== '' && isset($seenInvoices[$invId])) {
            continue;
        }
        $seenInvoices[$invId] = true;

        $price = (int)round((float)$row['price_product']);
        $ts = is_numeric($row['time_sell']) ? (int)$row['time_sell'] : (strtotime((string)$row['time_sell']) ?: 0);
        if ($price <= 0 || $ts <= 0) {
            continue;
        }

        $pid = $resolvePanelId($row['Service_location'] ?? null);
        if ($pid === null) {
            // Never assign unknown sales randomly to a panel!
            $unmappedStartTs = ($windowFrom !== null) ? finance_day_start_ts($windowFrom) : 0;
            $unmappedEndTs   = finance_day_end_ts($windowTo);
            if ($ts >= $unmappedStartTs && $ts <= $unmappedEndTs) {
                $unmapped['sales_count']++;
                $unmapped['total_revenue'] += $price;
                if (count($unmapped['items']) < 20) {
                    $unmapped['items'][] = [
                        'ref'      => $invId,
                        'username' => $row['username'],
                        'location' => $row['Service_location'],
                        'amount'   => $price,
                        'date'     => finance_ts_to_istanbul_date($ts),
                        'kind'     => 'خرید سرویس',
                    ];
                }
            }
            continue;
        }

        if (!$panels[$pid]['window_valid']) {
            continue;
        }
        if ($ts < $panels[$pid]['eff_start_ts'] || $ts > $panels[$pid]['eff_end_ts']) {
            continue;
        }

        $panels[$pid]['new_sales_count']++;
        $panels[$pid]['sales_count']++;
        $panels[$pid]['new_sales_revenue'] += $price;
        $panels[$pid]['total_revenue'] += $price;

        if ($selectedPanelId !== null && $pid === $selectedPanelId && count($selectedSales) < 50) {
            $selectedSales[] = [
                'kind'     => 'خرید جدید',
                'ref'      => $invId,
                'username' => (string)$row['username'],
                'product'  => (string)$row['name_product'],
                'amount'   => $price,
                'date_tr'  => (new DateTimeImmutable('@' . $ts))->setTimezone(finance_tz())->format('Y-m-d H:i'),
                'ts'       => $ts,
            ];
        }
    }

    // 3. Aggregate paid renewals & extras from `service_other` (1-to-1 username->location subquery avoids duplicate joins)
    $seenOther = [];
    try {
        $soStmt = $pdo->query("
            SELECT so.id, so.id_user, so.username, so.type, so.time, so.price, inv.Service_location
            FROM service_other so
            LEFT JOIN (
                SELECT username, MAX(Service_location) AS Service_location
                FROM invoice
                GROUP BY username
            ) inv ON inv.username = so.username
            WHERE LOWER(COALESCE(so.status, '')) = 'paid'
              AND so.type IN ('extend_user', 'extra_user', 'extra_time_user')
              AND CAST(so.price AS SIGNED) > 0
            ORDER BY so.id DESC
        ");
        while ($row = $soStmt->fetch(PDO::FETCH_ASSOC)) {
            $soId = (int)$row['id'];
            if (isset($seenOther[$soId])) {
                continue;
            }
            $seenOther[$soId] = true;

            $price = (int)round((float)$row['price']);
            $ts = finance_parse_service_other_ts($row['time'] ?? null);
            if ($price <= 0 || $ts === null || $ts <= 0) {
                continue;
            }

            $pid = $resolvePanelId($row['Service_location'] ?? null);
            if ($pid === null) {
                $unmappedStartTs = ($windowFrom !== null) ? finance_day_start_ts($windowFrom) : 0;
                $unmappedEndTs   = finance_day_end_ts($windowTo);
                if ($ts >= $unmappedStartTs && $ts <= $unmappedEndTs) {
                    $unmapped['sales_count']++;
                    $unmapped['total_revenue'] += $price;
                    if (count($unmapped['items']) < 20) {
                        $unmapped['items'][] = [
                            'ref'      => 'EXT-' . $soId,
                            'username' => $row['username'],
                            'location' => $row['Service_location'] ?: 'نامشخص',
                            'amount'   => $price,
                            'date'     => finance_ts_to_istanbul_date($ts),
                            'kind'     => 'تمدید / افزودنی',
                        ];
                    }
                }
                continue;
            }

            if (!$panels[$pid]['window_valid']) {
                continue;
            }
            if ($ts < $panels[$pid]['eff_start_ts'] || $ts > $panels[$pid]['eff_end_ts']) {
                continue;
            }

            $panels[$pid]['renewal_sales_count']++;
            $panels[$pid]['sales_count']++;
            $panels[$pid]['renewal_revenue'] += $price;
            $panels[$pid]['total_revenue'] += $price;

            if ($selectedPanelId !== null && $pid === $selectedPanelId && count($selectedSales) < 50) {
                $kindLabel = match ($row['type']) {
                    'extend_user'     => 'تمدید سرویس',
                    'extra_user'      => 'حجم اضافه',
                    'extra_time_user' => 'زمان اضافه',
                    default           => 'تمدید',
                };
                $selectedSales[] = [
                    'kind'     => $kindLabel,
                    'ref'      => 'EXT-' . $soId,
                    'username' => (string)$row['username'],
                    'product'  => $kindLabel,
                    'amount'   => $price,
                    'date_tr'  => (new DateTimeImmutable('@' . $ts))->setTimezone(finance_tz())->format('Y-m-d H:i'),
                    'ts'       => $ts,
                ];
            }
        }
    } catch (Throwable $e) {
    }

    if (!empty($selectedSales)) {
        usort($selectedSales, static fn($a, $b) => $b['ts'] <=> $a['ts']);
        $selectedSales = array_slice($selectedSales, 0, 30);
    }

    // 4. Aggregate per-panel expenses (initial_cost on start_date + manual panel_expenses strictly isolated by panel_id)
    foreach ($panels as $pid => &$p) {
        if ($p['window_valid'] && $p['initial_cost'] > 0) {
            if ($p['start_date'] >= $p['eff_from'] && $p['start_date'] <= $p['eff_to']) {
                $p['initial_cost_applied'] = $p['initial_cost'];
                $p['total_expenses'] += $p['initial_cost'];
            }
        }
    }
    unset($p);

    $expStmt = $pdo->query("SELECT * FROM panel_expenses ORDER BY expense_date DESC, id DESC");
    $selectedExpenses = [];
    while ($exp = $expStmt->fetch(PDO::FETCH_ASSOC)) {
        $pid = (int)$exp['panel_id'];
        if (!isset($panels[$pid])) {
            continue;
        }
        $ed = (string)$exp['expense_date'];
        $amt = (int)$exp['amount'];

        if ($selectedPanelId !== null && $pid === $selectedPanelId) {
            $exp['in_range'] = ($panels[$pid]['window_valid'] && $ed >= $panels[$pid]['eff_from'] && $ed <= $panels[$pid]['eff_to']);
            $selectedExpenses[] = $exp;
        }

        if (!$panels[$pid]['window_valid'] || $ed < $panels[$pid]['eff_from'] || $ed > $panels[$pid]['eff_to']) {
            continue;
        }

        $etype = (string)($exp['expense_type'] ?? 'other');
        if ($etype === 'renewal') {
            $panels[$pid]['renewal_expenses'] += $amt;
        } elseif ($etype === 'initial') {
            $panels[$pid]['initial_extra_exp'] += $amt;
        } else {
            $panels[$pid]['other_expenses'] += $amt;
        }
        $panels[$pid]['total_expenses'] += $amt;
    }

    // 5. Compute Net Profit & Global Business Totals
    $totals = [
        'total_revenue'  => 0,
        'total_expenses' => 0,
        'net_profit'     => 0,
        'sales_count'    => 0,
    ];
    $chartData = [];

    foreach ($panels as $pid => &$p) {
        $p['net_profit'] = $p['total_revenue'] - $p['total_expenses'];
        $totals['total_revenue']  += $p['total_revenue'];
        $totals['total_expenses'] += $p['total_expenses'];
        $totals['net_profit']     += $p['net_profit'];
        $totals['sales_count']    += $p['sales_count'];

        $shortLabel = mb_strlen($p['name_panel'], 'UTF-8') > 22
            ? mb_substr($p['name_panel'], 0, 22, 'UTF-8') . '…'
            : $p['name_panel'];
        $chartData[] = [
            'id'       => $pid,
            'label'    => $shortLabel,
            'fullName' => $p['name_panel'],
            'revenue'  => $p['total_revenue'],
            'expenses' => $p['total_expenses'],
            'profit'   => $p['net_profit'],
            'sales'    => $p['sales_count'],
        ];
    }
    unset($p);

    // 6. Load recent audit logs for selected panel
    $selectedLogs = [];
    if ($selectedPanelId !== null && isset($panels[$selectedPanelId])) {
        $logStmt = $pdo->prepare("SELECT * FROM panel_expense_logs WHERE panel_id = ? ORDER BY id DESC LIMIT 25");
        $logStmt->execute([$selectedPanelId]);
        $selectedLogs = $logStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    return [
        'timezone'          => FINANCE_TZ,
        'today_istanbul'    => $today,
        'range'             => $range,
        'window_from'       => $windowFrom,
        'window_to'         => $windowTo,
        'totals'            => $totals,
        'panels'            => $panels,
        'chart_data'        => $chartData,
        'unmapped'          => $unmapped,
        'selected_panel_id' => $selectedPanelId,
        'selected_expenses' => $selectedExpenses,
        'selected_sales'    => $selectedSales,
        'selected_logs'     => $selectedLogs,
    ];
}
