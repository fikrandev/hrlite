<?php
/**
 * Shared Leave History Component
 * 
 * Required variables:
 * - $leave_history: Array of leave request records
 * - $theme: 'guru' or 'pegawai' for delete button styling
 */

$delete_btn_style = ($theme ?? 'guru') === 'pegawai'
    ? 'bg-red-500 hover:bg-red-600'
    : 'bg-red-500 hover:bg-red-600';
?>
<!-- Material 3 Leave History -->
<div class="flex items-center gap-2 mb-4 mt-8 animate-fade-in-up stagger-2">
    <div class="w-1.5 h-6 bg-blue-600 rounded-full"></div>
    <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Riwayat Pengajuan</h3>
</div>

<div class="space-y-3 animate-fade-in-up stagger-2">
    <?php if (empty($leave_history)): ?>
        <div class="card-m3 card-m3-tonal text-center py-10">
            <div class="w-16 h-16 bg-slate-100 text-slate-300 rounded-full flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-calendar-xmark text-2xl"></i>
            </div>
            <p class="text-[0.65rem] font-black text-slate-400 uppercase tracking-widest">Belum Ada Riwayat</p>
            <p class="text-[0.55rem] font-bold text-slate-300 uppercase mt-1">Daftar pengajuan Anda akan muncul di sini</p>
        </div>
    <?php else: ?>
        <?php foreach ($leave_history as $l):
            $status = $l['status'] ?? 'Pending';
            $status_config = match ($status) {
                'Disetujui' => ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-600', 'icon' => 'fa-check-circle'],
                'Ditolak' => ['bg' => 'bg-red-50', 'text' => 'text-red-600', 'icon' => 'fa-times-circle'],
                default => ['bg' => 'bg-amber-50', 'text' => 'text-amber-600', 'icon' => 'fa-clock']
            };
            $can_delete = ($status === 'Pending');
            ?>
            <div class="card-m3 p-4 flex items-center gap-4 transition-all hover:bg-slate-50" id="leave-item-<?= $l['id'] ?>">
                <div class="w-12 h-12 <?= $status_config['bg'] ?> <?= $status_config['text'] ?> rounded-2xl flex items-center justify-center text-xl shrink-0">
                    <i class="fas <?= $status_config['icon'] ?>"></i>
                </div>
                
                <div class="flex-1 min-w-0">
                    <div class="flex items-center justify-between mb-0.5">
                        <h4 class="text-xs font-black text-slate-800 truncate uppercase tracking-tight">
                            <?= htmlspecialchars($l['leave_type']) ?>
                        </h4>
                        <span class="text-[0.5rem] font-black <?= $status_config['text'] ?> <?= $status_config['bg'] ?> px-2 py-0.5 rounded-full uppercase">
                            <?= $status ?>
                        </span>
                    </div>
                    <p class="text-[0.6rem] font-bold text-slate-400 uppercase tracking-tighter">
                        <?= date('d M', strtotime($l['start_date'])) ?> - <?= date('d M Y', strtotime($l['end_date'])) ?>
                        <span class="mx-1 opacity-20">•</span>
                        <?= $l['days_count'] ?> HARI
                    </p>
                    
                    <?php 
                    $details = json_decode($l['deduction_details'] ?? '[]', true);
                    if (!empty($details)): 
                    ?>
                        <div class="mt-2 flex flex-wrap gap-2">
                            <?php foreach ($details as $d): ?>
                                <span class="px-1.5 py-0.5 bg-slate-50 border border-slate-100 rounded text-[0.55rem] font-bold text-slate-400 lowercase">
                                    <?= $d['type'] ?>: <span class="text-blue-500"><?= $d['days'] ?> hari</span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="flex gap-1">
                    <?php if (!empty($l['note_kepsek']) || !empty($l['note_sekretaris']) || !empty($l['note_hrd'])): ?>
                        <button onclick='viewNotes(<?= htmlspecialchars(@json_encode(["kepsek" => $l["note_kepsek"], "sekretaris" => $l["note_sekretaris"], "hrd" => $l["note_hrd"]], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | (defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0)), ENT_QUOTES, "UTF-8") ?>)'
                            class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center hover:bg-blue-100 transition-all">
                            <i class="fas fa-comment-dots text-[0.6rem]"></i>
                        </button>
                    <?php endif; ?>

                    <?php if ($can_delete): ?>
                        <button onclick="confirmDeleteLeave(<?= $l['id'] ?>, '<?= htmlspecialchars($l['leave_type']) ?>')"
                            class="w-8 h-8 rounded-lg bg-red-50 text-red-500 flex items-center justify-center hover:bg-red-100 transition-all">
                            <i class="fas fa-trash-can text-[0.6rem]"></i>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- M3 Notes Modal -->
<div id="viewNotesModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/45 backdrop-blur-md" onclick="closeNotesModal()"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-xs bg-white rounded-[28px] p-6 shadow-[0_24px_80px_rgba(15,23,42,0.24)] animate-modal-in">
        <div class="text-center mb-6">
            <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-2xl flex items-center justify-center mx-auto mb-4">
                <i class="fas fa-clipboard-list text-xl"></i>
            </div>
            <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest">Catatan Review</h3>
        </div>
        
        <div class="space-y-3 mb-6" id="notesContent"></div>

        <button onclick="closeNotesModal()" class="w-full py-3 bg-slate-100 text-slate-600 rounded-xl text-[0.6rem] font-black uppercase">Tutup</button>
        </div>
    </div>
</div>

<!-- M3 Delete Modal -->
<div id="deleteLeaveModal" class="fixed inset-0 z-[9999] hidden overflow-y-auto p-4 sm:p-6" style="min-height: 100dvh; padding-top: max(1rem, env(safe-area-inset-top)); padding-bottom: max(1rem, env(safe-area-inset-bottom));">
    <div class="absolute inset-0 bg-slate-950/55 backdrop-blur-md" onclick="closeDeleteModal()"></div>
    <div class="relative flex min-h-full items-center justify-center">
        <div class="relative w-full max-w-xs bg-white rounded-[28px] p-8 text-center shadow-[0_24px_80px_rgba(15,23,42,0.24)] scale-in">
        <div class="w-16 h-16 bg-red-50 text-red-500 rounded-full flex items-center justify-center mx-auto mb-4">
            <i class="fas fa-trash-can text-2xl"></i>
        </div>
        <h3 class="text-sm font-black text-slate-800 uppercase tracking-widest mb-1">Hapus Pengajuan?</h3>
        <p class="text-[0.6rem] font-bold text-slate-400 uppercase leading-relaxed mb-6" id="deleteLeaveMessage">Data yang dihapus tidak dapat dikembalikan.</p>
        
        <div class="flex gap-2">
            <button onclick="closeDeleteModal()" class="flex-1 py-3 bg-slate-100 text-slate-500 rounded-xl text-[0.6rem] font-black uppercase">Batal</button>
            <button onclick="executeDeleteLeave()" class="flex-1 py-3 bg-red-600 text-white rounded-xl text-[0.6rem] font-black uppercase shadow-lg shadow-red-100">Ya, Hapus</button>
        </div>
        </div>
    </div>
</div>

<script>
    let deleteLeaveId = null;
    const csrfToken = '<?= $_SESSION['csrf_token'] ?? '' ?>';

    function portalizeModal(id) {
        const modal = document.getElementById(id);
        if (modal && modal.parentElement !== document.body) {
            document.body.appendChild(modal);
        }
    }

    function setModalBodyLock(isLocked) {
        document.body.style.overflow = isLocked ? 'hidden' : '';
    }

    document.addEventListener('DOMContentLoaded', () => {
        portalizeModal('viewNotesModal');
        portalizeModal('deleteLeaveModal');
    });

    function viewNotes(notes) {
        const container = document.getElementById('notesContent');
        let html = '';
        const roles = {
            kepsek: { label: 'Kepala Sekolah', color: 'blue' },
            sekretaris: { label: 'Sekretaris Yayasan', color: 'purple' },
            hrd: { label: 'HRD', color: 'emerald' }
        };
        const currentTheme = '<?= ($theme ?? 'guru') === 'pegawai' ? 'pegawai' : 'guru' ?>';
        const roleOrders = {
            guru: ['hrd', 'kepsek', 'sekretaris'],
            pegawai: ['hrd', 'sekretaris', 'kepsek']
        };
        const preferredOrder = roleOrders[currentTheme] || ['hrd', 'kepsek', 'sekretaris'];
        const orderedRoles = preferredOrder.concat(Object.keys(roles).filter(role => !preferredOrder.includes(role)));

        orderedRoles.forEach(role => {
            if (notes[role]) {
                const cfg = roles[role];
                html += `<div class="bg-${cfg.color}-50 p-3 rounded-2xl border border-${cfg.color}-100">
                    <span class="block text-[0.55rem] font-black text-${cfg.color}-600 uppercase mb-1">${cfg.label}</span>
                    <p class="text-[0.65rem] font-bold text-slate-700">${notes[role]}</p>
                </div>`;
            }
        });

        container.innerHTML = html || '<p class="text-center text-[0.6rem] font-bold text-slate-300 uppercase py-4">Tidak ada catatan review.</p>';
        document.getElementById('viewNotesModal').classList.remove('hidden');
        setModalBodyLock(true);
    }

    function closeNotesModal() {
        document.getElementById('viewNotesModal').classList.add('hidden');
        setModalBodyLock(false);
    }

    function confirmDeleteLeave(id, leaveType) {
        if (typeof ConfirmModal !== 'undefined') {
            ConfirmModal.show({
                title: 'Hapus Pengajuan?',
                message: `Yakin menghapus pengajuan "${leaveType.toUpperCase()}"? Data yang dihapus tidak dapat dikembalikan.`,
                type: 'danger',
                confirmText: 'Ya, Hapus',
                callback(ok) {
                    if (ok) {
                        deleteLeaveId = id;
                        executeDeleteLeave();
                    }
                }
            });
        } else {
            deleteLeaveId = id;
            document.getElementById('deleteLeaveMessage').textContent = `Yakin menghapus pengajuan "${leaveType.toUpperCase()}"?`;
            document.getElementById('deleteLeaveModal').classList.remove('hidden');
        }
    }

    function closeDeleteModal() {
        document.getElementById('deleteLeaveModal').classList.add('hidden');
        deleteLeaveId = null;
        setModalBodyLock(false);
    }

    async function executeDeleteLeave() {
        if (!deleteLeaveId) return;
        const id = deleteLeaveId;
        const btn = document.querySelector('#deleteLeaveModal button:last-child');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-circle-notch fa-spin"></i>';

        const formData = new FormData();
        formData.append('delete_leave', '1');
        formData.append('leave_id', id);
        formData.append('csrf_token', csrfToken);

        try {
            const res = await fetch(window.location.href, { method: 'POST', body: formData });
            const data = await res.json();
            if (data.success) {
                const item = document.getElementById('leave-item-' + id);
                if (item) {
                    item.classList.add('opacity-0', '-translate-x-full');
                    setTimeout(() => {
                        item.remove();
                        if (!document.querySelector('.card-m3:not(.card-m3-tonal)')) window.location.reload();
                    }, 300);
                }
                closeDeleteModal();
                Toast.show('Terhapus!', 'success');
            } else {
                Toast.show(data.message, 'error');
                btn.disabled = false;
                btn.textContent = 'Ya, Hapus';
            }
        } catch (e) {
            Toast.show('Koneksi Gagal', 'error');
            btn.disabled = false;
            btn.textContent = 'Ya, Hapus';
        }
    }
</script>
