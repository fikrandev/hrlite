// Store original schedule data for reference
let currentEditData = null;

document.addEventListener('DOMContentLoaded', function () {
    // Hide loading overlay
    const loadingEl = document.getElementById('schedule-loading');
    if (loadingEl) {
        loadingEl.style.display = 'none';
    }

    const searchInput = document.getElementById('teacherSearch');
    if (searchInput) {
        searchInput.addEventListener('input', function (e) {
            const searchTerm = e.target.value.toLowerCase().trim();
            const rows = document.querySelectorAll('tbody tr[data-teacher-name]');

            rows.forEach(row => {
                const teacherName = row.getAttribute('data-teacher-name');
                if (teacherName.includes(searchTerm)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });
        });
    }
});

function openEditSchedule(data) {
    currentEditData = data;
    document.getElementById('edit_schedule_id').value = data.id;
    document.getElementById('edit_employee_id_hidden').value = data.employee_id;
    document.getElementById('edit_teacher_name_display').value = data.teacher_name;
    document.getElementById('edit_day').value = data.day;
    document.getElementById('edit_start_time').value = data.start_time;
    document.getElementById('edit_end_time').value = data.end_time;
    document.getElementById('edit_activity').value = data.activity;
    document.getElementById('edit_class_name').value = data.class_name;
    document.getElementById('edit_unit').value = data.unit;
    document.getElementById('edit_duty_role').value = data.duty_role;

    openModal('modalEditJadwal');
}

function submitEditSchedule(e) {
    e.preventDefault();

    // Hide global loading overlay (if triggered)
    const globalLoading = document.getElementById('loading-overlay');
    if (globalLoading) globalLoading.style.display = 'none';

    const btn = document.getElementById('btnSaveEdit');
    const spinner = document.getElementById('editSpinner');
    btn.disabled = true;
    spinner.classList.remove('hidden');

    const formData = new FormData();
    formData.append('action', 'edit_schedule'); // Corrected action name to match PHP handler
    formData.append('schedule_id', document.getElementById('edit_schedule_id').value);
    formData.append('employee_id', document.getElementById('edit_employee_id_hidden').value);
    formData.append('day', document.getElementById('edit_day').value);
    formData.append('start_time', document.getElementById('edit_start_time').value);
    formData.append('end_time', document.getElementById('edit_end_time').value);
    formData.append('activity', document.getElementById('edit_activity').value);
    formData.append('class_name', document.getElementById('edit_class_name').value);
    formData.append('unit', document.getElementById('edit_unit').value);
    formData.append('duty_role', document.getElementById('edit_duty_role').value);

    // Note: The original PHP handled this via POST directly to the same page, NOT via API.
    // However, the JS code I saw in the view_file was making a fetch to 'api/teacher_schedule.php'.
    // If that API file doesn't exist (it wasn't in the file list), this fetch will fail.
    // Given the PHP code in `jurnal_guru.php` handles `if ($action == 'edit_schedule')`, 
    // we should submit the form normally or ensure the API endpoint exists.
    // BUT the original JS code in view_file (lines 718+) pointed to `api/teacher_schedule.php`.
    // Let's check if that file exists. If not, we should probably submit the form directly.
    /*
    fetch('<?= APP_URL ?>/api/teacher_schedule.php', { ... })
    */
    
    // I will assume for now we want to keep the AJAX/Fetch approach if the user wrote it that way, 
    // but the PHP I reviewed earlier handled the POST logic ON THE SAME PAGE (lines 118-166).
    // The PHP logic is: if ($_SERVER['REQUEST_METHOD'] == 'POST') { ... }
    // The JS logic tried to call an API. This is a mismatch found in screening!
    // I will refactor this to submit the form normally to the current page to ensure it works 
    // with the existing PHP logic I saw in lines 118+.
    
    // Changing approach: Submit form directly to current URL
    document.getElementById('formEditJadwal').submit();
}

// Keeping this for reference/future use if we move to API
function updateScheduleCard(data) {
    const card = document.getElementById('schedule-card-' + data.id);
    if (!card) {
        if (currentEditData && currentEditData.day !== data.day) {
            location.reload();
            return;
        }
        return;
    }

    const role = (data.duty_role || '').toLowerCase();
    const isPIC = role.includes('pic');
    const isMendampingi = role.includes('mendampingi');

    let cardBg = 'bg-white';
    let cardBorder = 'border-gray-100';
    let badgeStyle = 'bg-gray-100 text-gray-600';

    if (isPIC) {
        cardBg = 'bg-emerald-50';
        cardBorder = 'border-emerald-100';
        badgeStyle = 'bg-emerald-100 text-emerald-700 border border-emerald-200/50';
    } else if (isMendampingi) {
        cardBg = 'bg-orange-50';
        cardBorder = 'border-orange-100';
        badgeStyle = 'bg-orange-100 text-orange-700 border border-orange-200/50';
    }

    card.className = card.className.replace(/bg-\w+-50/g, cardBg);
    card.className = card.className.replace(/border-\w+-100/g, cardBorder);

    const classSpan = card.querySelector('.mb-1 span');
    if (classSpan) {
        classSpan.textContent = data.class_name;
        classSpan.className = 'inline-block px-1.5 py-0.5 rounded ' + badgeStyle + ' text-[8px] font-black mb-1';
    }

    const activityP = card.querySelector('.mb-1 p');
    if (activityP) {
        activityP.textContent = data.activity;
        activityP.title = data.activity;
    }

    const unitSpan = card.querySelector('.border-t span');
    if (unitSpan) {
        unitSpan.textContent = data.unit;
    }

    const editBtn = card.querySelector('button[onclick*="openEditSchedule"]');
    if (editBtn) {
        // Safe encode for JSON in HTML attribute
        const jsonString = JSON.stringify(data).replace(/"/g, '&quot;').replace(/'/g, "&#39;");
        editBtn.setAttribute('onclick', `openEditSchedule(${jsonString})`);
    }
}

// === ADD SCHEDULE LOGIC ===

function updateFileName(input) {
    const display = document.getElementById('fileNameDisplay');
    if (input.files && input.files[0]) {
        display.textContent = input.files[0].name;
        display.classList.remove('text-red-500');
        display.classList.add('text-emerald-600');
    } else {
        display.textContent = '';
    }
}

let tsGuru = null;
let tsKelas = [];

// Use strict logic for checking jQuery if needed, but here we assume vanilla mostly unless specified.
// However, the original code used $(document).ready. I will convert to vanilla for consistency or check if jQuery is loaded.
// The project seems to be Vanilla. $(document).ready suggests jQuery. 
// I'll stick to DOMContentLoaded which I already have at the top.

document.addEventListener('DOMContentLoaded', function () {
    initInitialTomSelects();

    // Loader logic
    const loader = document.getElementById('schedule-loading');
    if (loader) {
        requestAnimationFrame(() => {
            setTimeout(() => {
                loader.style.transition = 'opacity 0.3s ease-out';
                loader.style.opacity = '0';
                setTimeout(() => {
                    loader.remove();
                }, 300);
            }, 600);
        });
    }
});

function initInitialTomSelects() {
    // 1. Initialize Guru Dropdown (Global)
    // Check if element exists first
    const guruSelect = document.getElementById('select-guru-global');
    if (guruSelect && !tsGuru) {
        tsGuru = new TomSelect('#select-guru-global', {
            create: false,
            sortField: { field: "text", direction: "asc" },
            placeholder: "-- Cari Nama Guru --",
        });

        // Auto-unit fill logic for all rows
        tsGuru.on('change', function (value) {
            const originalOption = document.querySelector(`#select-guru-global option[value="${value}"]`);
            const unit = originalOption ? originalOption.dataset.unit : '';
            if (unit) {
                const rowUnits = document.querySelectorAll('.row-unit');
                rowUnits.forEach(el => el.value = unit);
            }
        });
    }

    // 2. Initialize Existing Kelas Dropdowns
    document.querySelectorAll('.select-kelas-row').forEach(el => {
        initSingleKelasTomSelect(el);
    });
}

function initSingleKelasTomSelect(el) {
    if (!el.tomselect) {
        new TomSelect(el, {
            create: true, // Allow manual input
            placeholder: "-- Cari Kelas --",
            sortField: { field: "text", direction: "asc" }
        });
    }
}

// Modal Functions (Global)
function openModal(id) {
    const el = document.getElementById(id);
    if(el) {
        el.classList.remove('hidden');
        document.body.classList.add('overflow-hidden');
    }
}

function closeModal(id) {
    const el = document.getElementById(id);
    if(el) {
        el.classList.add('hidden');
        el.classList.remove('flex'); // Just in case
        document.body.classList.remove('overflow-hidden');
    }
}

function addScheduleRow() {
    const container = document.getElementById('schedule-rows');
    const rows = container.querySelectorAll('.schedule-row');
    const lastRow = rows[rows.length - 1]; // Get the last row to copy data from

    // Get the class value from the last row (handling TomSelect)
    let lastClassValue = '';
    const lastSelectKelas = lastRow.querySelector('.select-kelas-row');
    if (lastSelectKelas.tomselect) {
        lastClassValue = lastSelectKelas.tomselect.getValue();
    } else {
        lastClassValue = lastSelectKelas.value;
    }

    // Clone the first row as a clean template pattern
    const firstRow = container.querySelector('.schedule-row');
    const newRow = firstRow.cloneNode(true);

    // Cleanup TomSelect artifacts from the clone
    // Remove the TomSelect UI container
    const tsWrapper = newRow.querySelector('.ts-wrapper');
    if (tsWrapper) tsWrapper.remove();

    // Reset the original select element
    const selectKelas = newRow.querySelector('.select-kelas-row');
    selectKelas.classList.remove('tomselect', 'ts-hidden-visually');
    selectKelas.removeAttribute('id'); // Remove specific ID if any
    selectKelas.style.display = 'block'; // Ensure it's visible for TomSelect to attach

    // Reset input values but keep class if available
    newRow.querySelectorAll('input').forEach(input => input.value = '');

    // Sync new row's unit with current selected Guru's unit (or last row unit)
    const currentUnit = lastRow.querySelector('.row-unit').value;
    newRow.querySelector('.row-unit').value = currentUnit;

    // Handle Class Replication
    if (lastClassValue) {
        // Check if this option exists in the cloned select (it handles custom created values)
        let optionExists = false;
        for (let i = 0; i < selectKelas.options.length; i++) {
            if (selectKelas.options[i].value === lastClassValue) {
                optionExists = true;
                break;
            }
        }

        // If the option doesn't exist (e.g. it was a custom added class in the previous row), add it
        if (!optionExists) {
            const newOption = document.createElement('option');
            newOption.value = lastClassValue;
            newOption.text = lastClassValue;
            selectKelas.add(newOption);
        }

        selectKelas.value = lastClassValue;
    }

    container.appendChild(newRow);

    // Initialize TomSelect for the new row's Kelas dropdown
    initSingleKelasTomSelect(selectKelas);

    // Scroll to bottom of container
    container.scrollTop = container.scrollHeight;
}

function removeRow(btn) {
    const rows = document.querySelectorAll('.schedule-row');
    if (rows.length > 1) {
        const row = btn.closest('.schedule-row');
        // Destroy TomSelect instance if it exists
        const selectEl = row.querySelector('.select-kelas-row');
        if (selectEl && selectEl.tomselect) {
            selectEl.tomselect.destroy();
        }
        row.remove();
    } else {
        alert('Aplikasi membutuhkan minimal satu baris jadwal.');
    }
}
