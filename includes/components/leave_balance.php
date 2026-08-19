<?php
/**
 * Shared Leave Balance Card Component (Multi-Type)
 * 
 * Required variables:
 * - $year: Current year
 * - $leave_balances: Array of leave balances per type (from DB)
 * - $leave_types_list: Array of active leave types (from DB)
 * - $theme: 'guru' (blue) or 'pegawai' (green)
 * 
 * Backward compatible: also supports $remaining / $annual for legacy
 */

// Calculate totals from multi-type balances
$total_remaining = 0;
$total_annual = 0;
$balance_map = [];

if (!empty($leave_balances)) {
    foreach ($leave_balances as $lb) {
        $balance_map[$lb['leave_type_id']] = $lb;
        $total_remaining += $lb['remaining_leave'];
        $total_annual += $lb['annual_leave'];
    }
} else {
    // Fallback for legacy
    $total_remaining = $remaining ?? 12;
    $total_annual = $annual ?? 12;
}
?>
<!-- Material 3 Leave Balance (Multi-Type) -->
<div class="card-m3 card-m3-tonal text-center animate-fade-in-up shadow-sm">
    <div class="flex items-center justify-center gap-2 mb-3">
        <div class="w-1.5 h-1.5 rounded-full bg-blue-400"></div>
        <p class="text-[0.6rem] font-black text-slate-400 uppercase tracking-[0.2em]">Kuota Cuti <?= $year ?></p>
    </div>
    
    <div class="relative py-2">
        <div class="text-5xl font-black text-blue-600 tracking-tighter">
            <?= $total_remaining ?>
        </div>
        <div class="text-[0.6rem] font-black text-blue-300 uppercase tracking-widest mt-1">
            Total Hari Tersisa
        </div>
    </div>

    <div class="mt-6 flex items-center justify-between px-2 mb-2">
        <span class="text-[0.55rem] font-black text-slate-400 uppercase">Progres Penggunaan</span>
        <span class="text-[0.6rem] font-black text-blue-600"><?= $total_annual - $total_remaining ?> / <?= $total_annual ?> <span class="opacity-30">Hari</span></span>
    </div>
    
    <div class="h-2 bg-white rounded-full overflow-hidden mb-4">
        <?php $percent = ($total_remaining / max($total_annual, 1)) * 100; ?>
        <div class="h-full bg-blue-600 rounded-full transition-all duration-1000" style="width: <?= 100 - $percent ?>%"></div>
    </div>

    <!-- Per-Type Breakdown (Scrollable) -->
    <?php if (!empty($leave_types_list)): ?>
        <div class="mt-2 -mx-4 px-4 overflow-x-auto pb-2">
            <div class="flex gap-2" style="min-width: max-content;">
                <?php foreach ($leave_types_list as $lt):
                    $bal = $balance_map[$lt['id']] ?? null;
                    $rem = $bal ? $bal['remaining_leave'] : 0;
                    $tot = $bal ? $bal['annual_leave'] : $lt['default_days'];
                    if ($tot == 0 && $rem == 0) continue; // Skip types with no allocation
                    
                    $color_class = $rem > 0 ? 'bg-blue-50 text-blue-600 border-blue-100' : 'bg-slate-50 text-slate-400 border-slate-100';
                ?>
                    <div class="flex-shrink-0 px-3 py-2 rounded-xl border <?= $color_class ?> text-center" style="min-width: 90px;">
                        <div class="text-lg font-black"><?= $rem ?></div>
                        <div class="text-[0.5rem] font-bold uppercase leading-tight whitespace-nowrap" style="max-width: 80px; overflow: hidden; text-overflow: ellipsis;">
                            <?= mb_substr($lt['name'], 0, 12) ?><?= mb_strlen($lt['name']) > 12 ? '…' : '' ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
    
    <p class="text-[0.5rem] font-bold text-slate-300 italic mt-2">"Gunakan hak cutimu dengan bijak, Broku!"</p>
</div>