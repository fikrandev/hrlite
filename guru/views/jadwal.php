<?php
/**
 * Jadwal View - Guru
 * Teaching schedule display
 */

// Get all days schedule
$all_schedules = [];
$days = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$today = date('l');
$day_map = ['Monday' => 'Senin', 'Tuesday' => 'Selasa', 'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu', 'Sunday' => 'Minggu'];
$today_id = $day_map[$today] ?? $today;

if ($employee) {
    $stmt = $pdo->prepare("SELECT * FROM teacher_schedules 
        WHERE employee_id = ? 
        ORDER BY FIELD(day, 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'), start_time ASC");
    $stmt->execute([$employee['id']]);
    while ($row = $stmt->fetch()) {
        $all_schedules[$row['day']][] = $row;
    }
}

// Get selected day from query, default to today
$selected_day = $_GET['day'] ?? $today_id;
if (!in_array($selected_day, $days)) {
    $selected_day = $today_id;
}
?>

<!-- Material 3 Header -->
<div class="mobile-header-float animate-fade-in-up" style="margin-top: -1.5rem; position: relative; z-index: 20; padding: 0 1rem;">
    <div class="card-m3 card-m3-tonal !mb-0 overflow-hidden relative" style="background: linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); color: white; border: none; box-shadow: 0 14px 30px rgba(51,140,255,0.24);">
        <!-- Decorative subtle pattern overlay -->
        <div class="absolute inset-0 bg-[url('<?= APP_URL ?>/assets/images/pattern-dot.png')] bg-repeat bg-[length:10px_10px] opacity-20" style="background-blend-mode: overlay;"></div>
        
        <div class="flex justify-between items-center relative z-10">
            <div>
                <div class="flex items-center gap-2 mb-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse shadow-[0_0_8px_rgba(52,211,153,0.8)]"></span>
                    <span class="text-[0.6rem] font-bold uppercase tracking-[0.2em] text-blue-200">Akademik</span>
                </div>
                <h2 class="text-xl font-black tracking-tight">Jadwal <span class="font-light opacity-90">Mengajar</span></h2>
                <p class="text-[0.6rem] text-blue-100 font-bold uppercase tracking-widest mt-1">T.A. <?= date('Y') ?>/<?= date('Y')+1 ?></p>
            </div>
            <div class="w-12 h-12 rounded-2xl bg-white/10 flex items-center justify-center backdrop-blur-sm border border-white/10 shadow-inner">
                <i class="fas fa-calendar-days text-lg text-white"></i>
            </div>
        </div>
    </div>
</div>

<div class="mobile-container mt-6">
    <!-- Day Tabs (M3 Filter Chips style) -->
    <div class="flex gap-2 overflow-x-auto pb-4 no-scrollbar animate-fade-in-up stagger-1">
        <?php foreach ($days as $day): 
            $isActive = $selected_day === $day;
            $isToday = $today_id === $day;
        ?>
            <a href="<?= APP_URL ?>/guru?page=jadwal&day=<?= $day ?>" 
               class="flex-shrink-0 px-5 py-2.5 rounded-full text-[0.65rem] font-black uppercase tracking-wider transition-all duration-300 <?= $isActive ? 'text-white shadow-md' : 'bg-white/90 text-slate-400 border border-white shadow-[0_10px_24px_-20px_rgba(15,23,42,0.18)]' ?>"
               style="<?= $isActive ? 'background:linear-gradient(135deg, var(--m3-primary-strong), var(--m3-primary)); box-shadow:0 14px 26px -18px rgba(51,140,255,0.55);' : '' ?>">
                <?= $day ?>
                <?php if ($isToday): ?>
                    <span class="ml-1 text-[10px]" style="<?= $isActive ? 'color:rgba(255,255,255,0.8);' : 'color:var(--guru-accent-amber);' ?>">•</span>
                <?php endif; ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Schedule List -->
    <div class="mt-4 space-y-3 pb-24 animate-fade-in-up stagger-2">
        <div class="flex justify-between items-center px-2 mb-4">
            <h3 class="text-xs font-black text-slate-400 uppercase tracking-widest italic"><?= $selected_day ?></h3>
            <span class="badge-m3 primary text-[0.55rem]"><?= isset($all_schedules[$selected_day]) ? count($all_schedules[$selected_day]) : 0 ?> Sesi</span>
        </div>

        <?php if (!isset($all_schedules[$selected_day]) || empty($all_schedules[$selected_day])): ?>
            <div class="card-m3 text-center py-14 bg-slate-50 border border-slate-100">
                <div class="w-16 h-16 rounded-full flex items-center justify-center mx-auto mb-4" style="background:linear-gradient(135deg, var(--guru-accent-amber-soft), #ffedd5); color:var(--guru-accent-amber);">
                    <i class="fas fa-coffee text-2xl"></i>
                </div>
                <p class="text-[0.65rem] font-black text-slate-500 uppercase tracking-widest leading-none mb-1.5">Tidak ada jadwal</p>
                <p class="text-[0.55rem] font-bold text-slate-400 uppercase tracking-widest opacity-80">Waktunya istirahat sejenak, Broku!</p>
            </div>
        <?php else: ?>
            <div class="relative pl-4 border-l border-slate-100 space-y-4 ml-2">
                <?php foreach ($all_schedules[$selected_day] as $index => $s): ?>
                    <div class="relative">
                        <div class="absolute -left-[21px] top-5 w-2.5 h-2.5 rounded-full border-2 border-white shadow-sm" style="background:<?= $index % 2 === 0 ? 'var(--m3-primary-strong)' : 'var(--guru-accent-cyan)' ?>;"></div>
                        <div class="card-m3 !p-4 !mb-0 transition-all hover:border-blue-200">
                            <div class="flex items-center gap-4">
                                <div class="text-right min-w-[55px]">
                                    <p class="text-[0.75rem] font-black text-slate-800"><?= date('H:i', strtotime($s['start_time'])) ?></p>
                                    <p class="text-[0.6rem] font-bold text-slate-400"><?= date('H:i', strtotime($s['end_time'])) ?></p>
                                </div>
                                <div class="w-[1px] h-10 bg-slate-50"></div>
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-1.5">
                                        <span class="px-2 py-0.5 rounded-md text-[0.55rem] font-black uppercase tracking-tighter" style="background:<?= $index % 2 === 0 ? 'var(--m3-primary-tonal)' : 'var(--guru-accent-cyan-soft)' ?>; color:<?= $index % 2 === 0 ? 'var(--m3-primary-strong)' : 'var(--guru-accent-cyan)' ?>;"><?= htmlspecialchars($s['class_name']) ?></span>
                                        <?php if (!empty($s['duty_role'])): ?>
                                            <span class="px-2 py-0.5 rounded-md bg-slate-50 text-slate-400 text-[0.55rem] font-black uppercase tracking-tighter"><?= htmlspecialchars($s['duty_role']) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <h4 class="text-[0.85rem] font-black text-slate-800 leading-tight truncate"><?= htmlspecialchars($s['activity']) ?></h4>
                                    <p class="text-[0.6rem] text-slate-400 font-bold uppercase tracking-widest mt-1"><i class="fas fa-location-dot mr-1 opacity-40"></i> <?= htmlspecialchars($s['unit'] ?? '-') ?></p>
                                </div>
                                <a href="<?= APP_URL ?>/guru?page=jurnal&schedule_id=<?= $s['id'] ?>&class=<?= urlencode($s['class_name']) ?>" 
                                   class="w-10 h-10 rounded-xl flex items-center justify-center transition-all btn-press"
                                   style="background:linear-gradient(135deg, var(--guru-accent-violet-soft), #ede9fe); color:var(--guru-accent-violet);">
                                    <i class="fas fa-pen-to-square text-sm"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
.no-scrollbar::-webkit-scrollbar { display: none; }
.no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
.stagger-1 { animation-delay: 0.1s; }
.stagger-2 { animation-delay: 0.2s; }
</style>


<style>
.no-scrollbar::-webkit-scrollbar { display: none; }
.no-scrollbar { -ms-overflow-style: none; scrollbar-width: none; }
</style>
