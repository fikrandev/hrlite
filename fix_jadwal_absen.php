<?php
$content = file_get_contents('e:\xampp\htdocs\sims\admin\jadwal_absen.php');

$startMarker = '<span class="text-xs font-bold text-gray-700"><?= $indo_day ?></span>';
$endMarker = '            SELECT ';

$posStart = strpos($content, $startMarker);
$posEnd = strpos($content, $endMarker, $posStart);

if ($posStart !== false && $posEnd !== false) {
    $posStart += strlen($startMarker);
    
    $newBlock = <<<PHP

                                            <span class="text-[10px] text-gray-400"><?= date('d M Y', strtotime(\$log['attendance_date'])) ?></span>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if (\$log['check_in_time']): ?>
                                            <span class="font-mono text-sm font-bold text-gray-700"><?= date('H:i', strtotime(\$log['check_in_time'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-gray-300">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if (\$log['check_out_time']): ?>
                                            <span class="font-mono text-sm font-bold text-gray-700"><?= date('H:i', strtotime(\$log['check_out_time'])) ?></span>
                                        <?php else: ?>
                                            <span class="text-gray-300">-</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <span class="inline-flex px-3 py-1 rounded-lg text-[10px] font-black uppercase tracking-wide <?= \$status_color ?>">
                                            <?= \$log['status'] ?>
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 text-center">
                                        <?php if (\$log['check_in_latitude'] && \$log['check_in_longitude']): ?>
                                            <a href="https://www.google.com/maps?q=<?= \$log['check_in_latitude'] ?>,<?= \$log['check_in_longitude'] ?>"
                                                target="_blank"
                                                class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border transition-all text-[11px] font-bold
                                               <?= \$is_far ? 'bg-rose-50 border-rose-100 text-rose-600 hover:bg-rose-100' : 'bg-emerald-50 border-emerald-100 text-emerald-600 hover:bg-emerald-100' ?>">
                                                <i class="fas fa-map-marker-alt <?= \$is_far ? 'animate-bounce' : '' ?>"></i>
                                                <span><?= number_format(\$distance, 0) ?>m<?= \$is_far ? ' (Jauh)' : '' ?></span>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-xs text-gray-300 italic">No Loc</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (\$can_absen_update || \$can_absen_delete): ?>
                                    <td class="px-6 py-4 text-center">
                                        <div class="flex items-center justify-center gap-2">
                                            <?php if (\$can_absen_update): ?>
                                                <button onclick="editAbsen(<?= \$log['id'] ?>, '<?= \$log['check_in_time'] ?>', '<?= \$log['check_out_time'] ?>', '<?= \$log['status'] ?>')"
                                                    class="p-2 text-blue-600 bg-blue-50 rounded-xl hover:bg-blue-100 transition-colors" title="Edit">
                                                    <i class="fas fa-edit"></i>
                                                </button>
                                            <?php endif; ?>
                                            <?php if (\$can_absen_delete): ?>
                                                <form action="" method="POST" class="inline" onsubmit="return confirm('Apakah Anda yakin ingin menghapus data absen ini?');">
                                                    <input type="hidden" name="action" value="delete_absen">
                                                    <input type="hidden" name="id" value="<?= \$log['id'] ?>">
                                                    <button type="submit" class="p-2 text-rose-600 bg-rose-50 rounded-xl hover:bg-rose-100 transition-colors" title="Hapus">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <?php if (\$tab == 'rekap'): ?>
        <?php
        // Get Default Date Range from Settings (same as Journal)
        \$default_start = get_setting('journal_start_date', date('Y-m-01'));
        \$default_end = get_setting('journal_end_date', date('Y-m-t'));

        // Get filter parameters 
        \$start_date = isset(\$_GET['start_date']) ? \$_GET['start_date'] : \$default_start;
        \$end_date = isset(\$_GET['end_date']) ? \$_GET['end_date'] : \$default_end;
        \$unit_filter = isset(\$_GET['unit']) ? \$_GET['unit'] : '';

        // Fetch all units for dropdown
        \$units_stmt = \$pdo->query("SELECT DISTINCT employment_unit FROM employees WHERE employment_unit IS NOT NULL AND employment_unit != '' ORDER BY employment_unit");
        \$all_units = \$units_stmt->fetchAll(PDO::FETCH_COLUMN);

        // Build query with optional unit filter
        \$params = ['start_date' => \$start_date, 'end_date' => \$end_date];
        \$recap_sql = "
PHP;

    $newContent = substr($content, 0, $posStart) . "\r\n" . $newBlock . substr($content, $posEnd);
    file_put_contents('e:\xampp\htdocs\sims\admin\jadwal_absen.php', $newContent);
    echo "Fixed successfully.";
} else {
    echo "Markers not found. Start: " . ($posStart !== false ? 'Found' : 'Missing') . ", End: " . ($posEnd !== false ? 'Found' : 'Missing');
}
