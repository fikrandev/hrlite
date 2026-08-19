<?php
$page_title = 'Data Pengajuan Cuti';
$active_menu = 'data_cuti';

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/includes/functions.php';

check_login();
check_role(admin_panel_roles()); // Dynamic role access is validated by permission + scope
check_permission('leave_approval', 'view');

$can_approve = get_user_approval_roles();
$can_approve_action = user_can('leave_approval', 'approve', true) || !empty($can_approve);

// 1. Fetch All Requests
// Optional: Add filters for status, date range, etc.
$status_filter = $_GET['status'] ?? 'all';
$sql = "SELECT lr.*, e.full_name, e.niy, e.employment_unit, e.position, e.employment_type, e.employment_status
        FROM leave_requests lr 
        JOIN employees e ON lr.employee_id = e.id 
        WHERE 1=1";
$binds = [];

// Dynamic scope by role profile (unit/jenjang)
$scopeFilter = build_employee_scope_sql('e.employment_unit');
if (!empty($scopeFilter['sql'])) {
    $sql .= $scopeFilter['sql'];
    foreach ($scopeFilter['params'] as $val) {
        $binds[] = $val;
    }
}

if ($status_filter != 'all') {
    $sql .= " AND lr.status = ?";
    $binds[] = $status_filter;
}

$sql .= " ORDER BY lr.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($binds);
$requests = $stmt->fetchAll();

require_once dirname(__DIR__) . '/layouts/header.php';
?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4">
        <div>
            <h1 class="text-2xl font-black text-gray-800">Data Pengajuan Cuti</h1>
            <p class="text-gray-500 font-medium mt-1">Monitor semua pengajuan cuti pegawai.</p>
        </div>
        <div class="flex gap-2">
            <a href="?status=all"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-colors <?= $status_filter == 'all' ? 'bg-blue-600 text-white' : 'bg-white text-gray-500 hover:bg-gray-50' ?>">Semua</a>
            <a href="?status=Pending"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-colors <?= $status_filter == 'Pending' ? 'bg-yellow-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-50' ?>">Pending</a>
            <a href="?status=Disetujui"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-colors <?= $status_filter == 'Disetujui' ? 'bg-emerald-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-50' ?>">Disetujui</a>
            <a href="?status=Ditolak"
                class="px-4 py-2 rounded-xl text-sm font-bold transition-colors <?= $status_filter == 'Ditolak' ? 'bg-rose-500 text-white' : 'bg-white text-gray-500 hover:bg-gray-50' ?>">Ditolak</a>
        </div>
    </div>

    <div class="bg-white rounded-[2.5rem] shadow-xl shadow-gray-200/50 border border-gray-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead>
                    <tr class="bg-gray-50/50 border-b border-gray-100">
                        <th class="px-6 py-4 text-xs font-medium text-gray-500">Tanggal</th>
                        <th class="px-6 py-4 text-xs font-medium text-gray-500">Pegawai</th>
                        <th class="px-6 py-4 text-xs font-medium text-gray-500">Info Cuti</th>
                        <th class="px-6 py-4 text-xs font-medium text-gray-500">Status Keseluruhan</th>
                        <th class="px-6 py-4 text-xs font-medium text-gray-500">Posisi Saat Ini</th>
                        <th class="px-6 py-4 text-xs font-medium text-gray-500 text-center">Detail</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php if (empty($requests)): ?>
                        <tr>
                            <td colspan="6" class="px-8 py-12 text-center text-gray-400 italic">Belum ada data pengajuan.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($requests as $r): ?>
                            <tr class="hover:bg-gray-50/50 transition-colors">
                                <td class="px-6 py-4 text-sm text-gray-500">
                                    <?= date('d M Y', strtotime($r['created_at'])) ?>
                                </td>
                                <td class="px-6 py-4">
                                    <p class="font-bold text-gray-800">
                                        <?= htmlspecialchars($r['full_name']) ?>
                                    </p>
                                    <p class="text-xs text-gray-500">
                                        <?= htmlspecialchars($r['employment_unit'] ?? '') ?> -
                                        <?= htmlspecialchars($r['position'] ?? '') ?>
                                    </p>
                                </td>
                                <td class="px-6 py-4">
                                    <span class="text-xs font-bold text-blue-600 bg-blue-50 px-2 py-1 rounded">
                                        <?= htmlspecialchars($r['leave_type'] ?? '') ?>
                                    </span>
                                    <div class="text-xs text-gray-500 mt-1">
                                        <?= date('d/m', strtotime($r['start_date'])) ?> -
                                        <?= date('d/m', strtotime($r['end_date'])) ?>
                                        (
                                        <?= $r['days_count'] ?> hari)
                                    </div>
                                </td>
                                <td class="px-6 py-4">
                                    <?php
                                    $statusClass = match ($r['status']) {
                                        'Disetujui' => 'bg-emerald-100 text-emerald-600',
                                        'Ditolak' => 'bg-rose-100 text-rose-600',
                                        default => 'bg-yellow-100 text-yellow-600'
                                    };
                                    ?>
                                    <span class="px-3 py-1 rounded-full text-xs font-bold <?= $statusClass ?>">
                                        <?= $r['status'] ?>
                                    </span>
                                </td>
                                <td class="px-6 py-4">
                                    <?php if ($r['status'] == 'Pending'): ?>
                                        <div class="flex items-center gap-2">
                                            <span class="w-2 h-2 rounded-full bg-orange-500 animate-pulse"></span>
                                            <span class="text-xs font-bold text-gray-600">Menunggu:
                                                <?= $r['current_approver_role'] ?>
                                            </span>
                                        </div>
                                    <?php elseif ($r['status'] == 'Disetujui'): ?>
                                        <span class="text-xs font-bold text-emerald-500">Selesai</span>
                                    <?php else: ?>
                                        <span class="text-xs font-bold text-rose-500">Ditolak</span>
                                    <?php endif; ?>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <?php
                                    $is_actionable = $r['status'] === 'Pending'
                                        && in_array($r['current_approver_role'], $can_approve, true)
                                        && $can_approve_action;
                                    ?>
                                    <div class="flex items-center justify-center gap-2">
                                        <?php if ($is_actionable): ?>
                                            <a href="<?= APP_URL ?>/admin/approval_cuti.php?tab=pending"
                                                class="px-3 py-1.5 bg-blue-600 text-white rounded-lg text-[11px] font-bold hover:bg-blue-700 transition-colors">
                                                Approve
                                            </a>
                                        <?php endif; ?>
                                        <button onclick='viewDetails(<?= json_encode($r) ?>)'
                                            class="text-gray-400 hover:text-blue-600 transition-colors">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Detail -->
<div id="modalDetail" class="fixed inset-0 z-[60] hidden overflow-y-auto">
    <div class="flex min-h-screen items-center justify-center p-4">
        <div class="fixed inset-0 bg-gray-900/60 backdrop-blur-sm" onclick="closeModalDetail()"></div>
        <div class="relative bg-white rounded-[2rem] w-full max-w-2xl p-8 shadow-2xl">
            <div class="flex justify-between items-center mb-6">
                <h3 class="text-xl font-bold text-gray-800">Detail Pengajuan</h3>
                <button onclick="closeModalDetail()" class="text-gray-400 hover:text-gray-600"><i
                        class="fas fa-times text-xl"></i></button>
            </div>

            <div id="detailContent" class="space-y-6">
                <!-- Populated by JS -->
            </div>
        </div>
    </div>
</div>

<script>
    const ROLE_CONFIGS = {
        hrd: {
            label: 'HRD',
            color: 'pink',
            statusField: 'status_hrd',
            noteField: 'note_hrd',
            approverRole: 'HRD'
        },
        kepsek: {
            label: 'Kepala Sekolah',
            color: 'blue',
            statusField: 'status_kepsek',
            noteField: 'note_kepsek',
            approverRole: 'Kepala Sekolah'
        },
        sekretaris: {
            label: 'Sekretaris Yayasan',
            color: 'purple',
            statusField: 'status_sekretaris',
            noteField: 'note_sekretaris',
            approverRole: 'Sekretaris Yayasan'
        }
    };

    function escapeHtml(value) {
        return String(value ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function getRequestSignature(r) {
        return `${r.position ?? ''} ${r.employment_type ?? ''} ${r.employment_status ?? ''}`.toUpperCase();
    }

    function isTeacherRequest(r) {
        return getRequestSignature(r).includes('GURU');
    }

    function getPrimaryFlow(r) {
        return isTeacherRequest(r) ? ['hrd', 'kepsek'] : ['hrd', 'sekretaris'];
    }

    function getOrderedRolesForDisplay(r) {
        const primaryFlow = getPrimaryFlow(r);
        const extras = Object.keys(ROLE_CONFIGS).filter(roleKey => !primaryFlow.includes(roleKey));
        return primaryFlow.concat(extras);
    }

    function getStatusBadge(status, note = '') {
        const noteText = String(note || '').toLowerCase();
        const isSkipped = status === 'Approved' && noteText.includes('dilewati otomatis');
        if (isSkipped) {
            return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-slate-100 text-slate-500">Dilewati</span>';
        }
        if (status === 'Approved') return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-emerald-100 text-emerald-600">Disetujui</span>';
        if (status === 'Rejected') return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-rose-100 text-rose-600">Ditolak</span>';
        return '<span class="px-2 py-0.5 rounded text-xs font-bold bg-gray-100 text-gray-400">Menunggu</span>';
    }

    function buildTrackingTimeline(r) {
        const primaryFlow = getPrimaryFlow(r);
        const orderedRoles = getOrderedRolesForDisplay(r);
        const items = [];

        orderedRoles.forEach((roleKey, index) => {
            const roleCfg = ROLE_CONFIGS[roleKey];
            const status = r[roleCfg.statusField] || 'Pending';
            const note = r[roleCfg.noteField] || '';
            const isPrimaryStage = index < primaryFlow.length;
            const isCurrentStage = (r.current_approver_role || '') === roleCfg.approverRole;
            const hasActivity = status !== 'Pending' || note !== '' || isCurrentStage;

            if (isPrimaryStage || hasActivity) {
                items.push({
                    label: roleCfg.label,
                    color: roleCfg.color,
                    statusHtml: getStatusBadge(status, note),
                    noteHtml: note ? `<div class="mt-1 text-sm text-gray-600 bg-gray-50 p-2 rounded italic">"${escapeHtml(note)}"</div>` : ''
                });
            }
        });

        return items
            .map(item => `
                <div class="relative">
                    <div class="absolute -left-[1.65rem] top-1 w-4 h-4 rounded-full bg-${item.color}-500 border-4 border-white shadow-sm"></div>
                    <p class="text-xs font-bold text-${item.color}-500 mb-1">${item.label}</p>
                    ${item.statusHtml}
                    ${item.noteHtml}
                </div>
            `)
            .join('');
    }

    function viewDetails(r) {
        const container = document.getElementById('detailContent');
        const trackingHtml = buildTrackingTimeline(r);

        const html = `
        <div class="grid grid-cols-2 gap-4 mb-4">
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Nama</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.full_name)}</p>
            </div>
             <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Unit/Posisi</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.employment_unit)} - ${escapeHtml(r.position)}</p>
            </div>
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Jenis Cuti</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.leave_type)}</p>
            </div>
            <div>
                <span class="text-xs text-gray-400 uppercase tracking-wider">Durasi</span>
                <p class="font-bold text-gray-800">${escapeHtml(r.days_count)} Hari</p>
            </div>
        </div>
        
        <div class="mb-6">
             <span class="text-xs text-gray-400 uppercase tracking-wider">Alasan</span>
             <p class="text-gray-700 bg-gray-50 p-3 rounded-xl mt-1">${escapeHtml(r.reason)}</p>
        </div>

        <div class="border-t border-gray-100 pt-6">
            <h4 class="font-bold text-gray-800 mb-4">Tracking Approval</h4>
            <div class="relative pl-6 border-l-2 border-gray-200 space-y-6">
                ${trackingHtml}
            </div>
        </div>
    `;

        container.innerHTML = html;
        document.getElementById('modalDetail').classList.remove('hidden');
    }

    function submitProcess(action) {
        const title = action === 'approve' ? 'Setujui Pengajuan?' : 'Tolak Pengajuan?';
        const text = action === 'approve' ? 'Pastikan data sudah benar.' : 'Pengajuan akan ditolak permanen.';
        const icon = action === 'approve' ? 'question' : 'warning';
        const confirmBtnColor = action === 'approve' ? '#3085d6' : '#d33';

        Swal.fire({
            title: title,
            text: text,
            icon: icon,
            showCancelButton: true,
            confirmButtonColor: confirmBtnColor,
            cancelButtonColor: '#d33',
            confirmButtonText: 'Ya, Lanjutkan!',
            cancelButtonText: 'Batal'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('process_action').value = action;
                document.getElementById('formProcess').submit();
            }
        });
    }

    function closeModalDetail() {
        document.getElementById('modalDetail').classList.add('hidden');
    }
</script>

<?php require_once dirname(__DIR__) . '/layouts/footer.php'; ?>
