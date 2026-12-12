<?php
/**
 * Shared data loader for Rekap Ibadah (Guru & Pegawai Yayasan).
 * Used by admin/ibadah_guru.php and admin/print_rekap_ibadah.php.
 *
 * Expects $pdo to be available and the user already authorized.
 */

if (!function_exists('ibadah_rekap_filters')) {
    function ibadah_rekap_filters(array $src): array
    {
        $start = trim((string) ($src['ibadah_start'] ?? date('Y-m-01')));
        $end = trim((string) ($src['ibadah_end'] ?? date('Y-m-t')));
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) {
            $start = date('Y-m-01');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end)) {
            $end = date('Y-m-t');
        }
        if ($start > $end) {
            [$start, $end] = [$end, $start];
        }

        $jenis = trim((string) ($src['jenis'] ?? ''));
        if (!in_array($jenis, ['', 'guru', 'yayasan'], true)) {
            $jenis = '';
        }

        $unit = trim((string) ($src['unit'] ?? ''));

        $total_days = (int) ((strtotime($end) - strtotime($start)) / 86400) + 1;
        if ($total_days < 1) {
            $total_days = 1;
        }

        return [
            'start' => $start,
            'end' => $end,
            'jenis' => $jenis,
            'unit' => $unit,
            'total_days' => $total_days,
        ];
    }

    function ibadah_jenis_label(string $jenis): string
    {
        switch ($jenis) {
            case 'guru':
                return 'Guru';
            case 'yayasan':
                return 'Pegawai Yayasan (Non Guru)';
            default:
                return 'Semua Pegawai';
        }
    }

    function ibadah_tilawah_predikat(float $percent): array
    {
        if ($percent >= 80) {
            return ['Sangat Baik', 'emerald'];
        }
        if ($percent >= 60) {
            return ['Baik', 'blue'];
        }
        if ($percent >= 40) {
            return ['Cukup', 'amber'];
        }
        return ['Kurang', 'rose'];
    }

    function ibadah_rekap_load(PDO $pdo, array $f): array
    {
        $scope = build_employee_scope_sql('e.employment_unit');

        $where = " WHERE e.status = 'Aktif'";
        $params = [$f['start'], $f['end']];

        if ($f['jenis'] === 'guru') {
            $where .= " AND e.employment_type = 'Guru'";
        } elseif ($f['jenis'] === 'yayasan') {
            $where .= " AND (e.employment_type IS NULL OR e.employment_type <> 'Guru')";
        }

        if ($f['unit'] !== '') {
            $where .= " AND e.employment_unit = ?";
            $params[] = $f['unit'];
        }

        $sql = "
            SELECT
                e.id AS employee_id,
                e.full_name,
                e.employment_unit,
                e.employment_type,
                COUNT(DISTINCT CASE WHEN ir.report_type = 'tilawah' THEN ir.report_date END) AS tilawah_days,
                COUNT(DISTINCT CASE WHEN ir.report_type = 'sholat' THEN ir.report_date END) AS sholat_count,
                COUNT(DISTINCT CASE WHEN ir.report_type = 'quyamul_lail' THEN ir.report_date END) AS qiyamul_count,
                COALESCE(SUM(CASE WHEN ir.report_type = 'tilawah' THEN COALESCE(ir.tilawah_pages, 0) ELSE 0 END), 0) AS tilawah_pages_total,
                COALESCE(SUM(CASE WHEN ir.report_type = 'quyamul_lail' THEN COALESCE(ir.qiyamul_rakaat, 0) ELSE 0 END), 0) AS qiyamul_rakaat_total
            FROM employees e
            LEFT JOIN ibadah_reports ir
                   ON ir.employee_id = e.id
                  AND ir.report_date BETWEEN ? AND ?
            {$where}
            {$scope['sql']}
            GROUP BY e.id, e.full_name, e.employment_unit, e.employment_type
            ORDER BY (e.employment_type = 'Guru') DESC, e.full_name ASC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($params, $scope['params']));
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $total_days = (int) $f['total_days'];
        $totals = [
            'employees' => count($rows),
            'tilawah' => 0,
            'sholat' => 0,
            'qiyamul' => 0,
            'tilawah_pages' => 0,
            'qiyamul_rakaat' => 0,
            'avg_percent' => 0.0,
            'predikat' => ['Sangat Baik' => 0, 'Baik' => 0, 'Cukup' => 0, 'Kurang' => 0],
        ];

        $sum_percent = 0.0;
        foreach ($rows as &$row) {
            $days = (int) $row['tilawah_days'];
            $percent = $total_days > 0 ? min(100, round($days / $total_days * 100, 1)) : 0;
            $row['tilawah_percent'] = $percent;
            $row['tilawah_avg_pages'] = $days > 0 ? round(((int) $row['tilawah_pages_total']) / $days, 1) : 0;
            [$label, $color] = ibadah_tilawah_predikat($percent);
            $row['predikat'] = $label;
            $row['predikat_color'] = $color;
            $row['is_guru'] = ($row['employment_type'] ?? '') === 'Guru';

            $totals['tilawah'] += $days;
            $totals['sholat'] += (int) $row['sholat_count'];
            $totals['qiyamul'] += (int) $row['qiyamul_count'];
            $totals['tilawah_pages'] += (int) $row['tilawah_pages_total'];
            $totals['qiyamul_rakaat'] += (int) $row['qiyamul_rakaat_total'];
            $totals['predikat'][$label]++;
            $sum_percent += $percent;
        }
        unset($row);

        $totals['avg_percent'] = count($rows) > 0 ? round($sum_percent / count($rows), 1) : 0;

        return [$rows, $totals];
    }

    function ibadah_unit_options(PDO $pdo): array
    {
        $units = array_filter(array_map('trim', explode(',', (string) get_setting('emp_units', 'KB-TK, SD, SMP, SMA, Pondok, Yayasan'))));
        try {
            $db_units = $pdo->query("SELECT DISTINCT employment_unit FROM employees WHERE employment_unit IS NOT NULL AND employment_unit <> '' ORDER BY employment_unit")->fetchAll(PDO::FETCH_COLUMN);
            $units = array_merge($units, $db_units ?: []);
        } catch (Throwable $e) {
            // ignore
        }
        $units = array_values(array_unique($units));
        sort($units);
        return $units;
    }
}
