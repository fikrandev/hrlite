<?php
/**
 * Cron Job: Pengingat Jurnal Belum Diisi
 * Jadwal yang disarankan (Cron format): 0 7,9,12,16,19 * * *
 */

// Agar bisa dijalankan dari CLI dengan baik
chdir(__DIR__);
require_once 'config/database.php';
require_once 'config/config.php';
require_once 'vendor/autoload.php';

use Minishlink\WebPush\WebPush;
use Minishlink\WebPush\Subscription;

$push_keys = @include 'config/push_keys.php';
if (!$push_keys) {
    die("Error: config/push_keys.php tidak ditemukan.\n");
}

$auth = [
    'VAPID' => [
        'subject' => 'mailto:admin@' . (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost'),
        'publicKey' => $push_keys['publicKey'],
        'privateKey' => $push_keys['privateKey'],
    ],
];

$webPush = new WebPush($auth);

// Set zona waktu agar fungsi waktu sesuai
date_default_timezone_set('Asia/Makassar'); // Sesuaikan zona waktu (WITA)
$current_time = date('H:i:s');
$today_day = date('l');
$day_map = ['Monday'=>'Senin','Tuesday'=>'Selasa','Wednesday'=>'Rabu','Thursday'=>'Kamis','Friday'=>'Jumat','Saturday'=>'Sabtu','Sunday'=>'Minggu'];
$today_id = $day_map[$today_day] ?? $today_day;

try {
    // Cari semua user yang mengaktifkan pengingat dan punya subscription
    $stmt = $pdo->query("
        SELECT u.id as user_id, u.role, u.employee_id, e.name, ps.endpoint, ps.p256dh, ps.auth as p_auth
        FROM users u
        JOIN push_subscriptions ps ON ps.user_id = u.id
        JOIN employees e ON e.id = u.employee_id
        WHERE u.enable_journal_reminder = 1 
          AND u.role IN ('Guru', 'Staff')
    ");
    $users = $stmt->fetchAll();

    $notificationsSent = 0;

    foreach ($users as $u) {
        $user_id = $u['user_id'];
        $emp_id = $u['employee_id'];
        $role = $u['role'];
        $missing_schedules = [];

        if ($role === 'Guru') {
            // Cek jadwal guru hari ini yang belum ada di teacher_journals (bukan PIC/Off/dsb)
            $stmtSched = $pdo->prepare("
                SELECT class_name, start_time, end_time 
                FROM teacher_schedules 
                WHERE employee_id = ? 
                  AND day = ? 
                  AND end_time <= ?
                  AND id NOT IN (
                      SELECT schedule_id FROM teacher_journals 
                      WHERE employee_id = ? AND journal_date = CURDATE()
                  )
                ORDER BY start_time ASC
            ");
            $stmtSched->execute([$emp_id, $today_id, $current_time, $emp_id]);
            $missing_schedules = $stmtSched->fetchAll();

            // Cek juga jadwal Mengganti dari delegasi
            $stmtDeleg = $pdo->prepare("
                SELECT ts.class_name, ts.start_time, ts.end_time 
                FROM teacher_schedule_delegations d
                JOIN teacher_schedules ts ON ts.id = d.schedule_id
                WHERE d.replacement_employee_id = ? 
                  AND d.delegation_date = CURDATE()
                  AND d.delegation_status = 'Active'
                  AND ts.end_time <= ?
                  AND ts.id NOT IN (
                      SELECT schedule_id FROM teacher_journals 
                      WHERE employee_id = ? AND journal_date = CURDATE()
                  )
            ");
            $stmtDeleg->execute([$emp_id, $current_time, $emp_id]);
            $missing_schedules = array_merge($missing_schedules, $stmtDeleg->fetchAll());

        } elseif ($role === 'Staff') {
            // Cek jadwal staff hari ini yang belum ada di staff_journals
            $stmtSched = $pdo->prepare("
                SELECT unit as class_name, start_time, end_time 
                FROM staff_schedules 
                WHERE employee_id = ? 
                  AND day = ? 
                  AND status = 'Approved'
                  AND (start_date IS NULL OR CURDATE() BETWEEN start_date AND end_date)
                  AND end_time <= ?
                  AND id NOT IN (
                      SELECT schedule_id FROM staff_journals 
                      WHERE employee_id = ? AND journal_date = CURDATE()
                  )
                ORDER BY start_time ASC
            ");
            $stmtSched->execute([$emp_id, $today_id, $current_time, $emp_id]);
            $missing_schedules = $stmtSched->fetchAll();
            
            // Cek jadwal mengganti staff
            $stmtDeleg = $pdo->prepare("
                SELECT ts.unit as class_name, ts.start_time, ts.end_time 
                FROM teacher_schedule_delegations d
                JOIN staff_schedules ts ON ts.id = d.schedule_id
                WHERE d.replacement_employee_id = ? 
                  AND d.delegation_date = CURDATE()
                  AND d.delegation_status = 'Active'
                  AND ts.end_time <= ?
                  AND ts.id NOT IN (
                      SELECT schedule_id FROM staff_journals 
                      WHERE employee_id = ? AND journal_date = CURDATE()
                  )
            ");
            $stmtDeleg->execute([$emp_id, $current_time, $emp_id]);
            $missing_schedules = array_merge($missing_schedules, $stmtDeleg->fetchAll());
        }

        if (count($missing_schedules) > 0) {
            // Bangun teks notifikasi
            $texts = [];
            foreach ($missing_schedules as $ms) {
                $time_str = date('H:i', strtotime($ms['start_time'])) . '-' . date('H:i', strtotime($ms['end_time']));
                $texts[] = "Kelas {$ms['class_name']} ({$time_str})";
            }
            $bodyText = "Anda belum mengisi jurnal untuk " . count($missing_schedules) . " jadwal:\n" . implode(", ", $texts);

            // Kirim notifikasi
            $subscription = Subscription::create([
                'endpoint' => $u['endpoint'],
                'keys' => [
                    'p256dh' => $u['p256dh'],
                    'auth' => $u['p_auth'],
                ],
            ]);

            $payload = json_encode([
                'title' => 'Peringatan Jurnal!',
                'body' => $bodyText,
                'url' => './?page=jurnal',
                'icon' => './tmp_icon192.png',
                'badge' => './tmp_icon192.png'
            ]);

            $webPush->queueNotification($subscription, $payload);
            $notificationsSent++;
        }
    }

    // Flush antrean notifikasi
    foreach ($webPush->flush() as $report) {
        $endpoint = $report->getRequest()->getUri()->__toString();

        if ($report->isSuccess()) {
            // echo "[v] Message sent successfully for {$endpoint}.\n";
        } else {
            // echo "[x] Message failed to sent for {$endpoint}: {$report->getReason()}\n";
            // Jika subscription kadaluarsa (404/410), hapus dari database
            if ($report->getResponse() && in_array($report->getResponse()->getStatusCode(), [404, 410])) {
                $stmtDel = $pdo->prepare("DELETE FROM push_subscriptions WHERE endpoint = ?");
                $stmtDel->execute([$endpoint]);
            }
        }
    }
    
    echo "Cron Job Selesai. Total antrean notifikasi dikirim: $notificationsSent.\n";

} catch (Exception $e) {
    if (function_exists('sims_log')) {
        sims_log('CRON_PUSH_ERROR', $e->getMessage());
    }
    echo "Error: " . $e->getMessage() . "\n";
}
