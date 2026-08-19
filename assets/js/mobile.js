/**
 * SIMS Mobile JavaScript
 * Utilities for Guru & Staff mobile interface
 */

// ============================================
// GEOLOCATION
// ============================================
const GeoLocation = {
    /**
     * Get current position with promise
     */
    getCurrentPosition: function(options = {}) {
        return new Promise((resolve, reject) => {
            if (!navigator.geolocation) {
                reject(new Error('Geolocation tidak didukung browser ini.'));
                return;
            }

            const defaultOptions = {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 60000
            };

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    resolve({
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        accuracy: position.coords.accuracy
                    });
                },
                (error) => {
                    let message = 'Gagal mendapatkan lokasi.';
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            message = 'Akses lokasi ditolak. Silakan aktifkan GPS.';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            message = 'Lokasi tidak tersedia.';
                            break;
                        case error.TIMEOUT:
                            message = 'Waktu mendapatkan lokasi habis.';
                            break;
                    }
                    reject(new Error(message));
                },
                { ...defaultOptions, ...options }
            );
        });
    },

    /**
     * Calculate distance between two points in meters (Haversine formula)
     */
    calculateDistance: function(lat1, lon1, lat2, lon2) {
        const R = 6371000; // Earth radius in meters
        const dLat = (lat2 - lat1) * Math.PI / 180;
        const dLon = (lon2 - lon1) * Math.PI / 180;
        const a = 
            Math.sin(dLat/2) * Math.sin(dLat/2) +
            Math.cos(lat1 * Math.PI / 180) * Math.cos(lat2 * Math.PI / 180) * 
            Math.sin(dLon/2) * Math.sin(dLon/2);
        const c = 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
        return R * c;
    }
};

// ============================================
// CLOCK UTILITY
// ============================================
const Clock = {
    element: null,
    dateElement: null,
    interval: null,

    init: function(clockId, dateId) {
        this.element = document.getElementById(clockId);
        this.dateElement = document.getElementById(dateId);
        if (this.element) {
            this.update();
            this.interval = setInterval(() => this.update(), 1000);
        }
    },

    update: function() {
        const now = new Date();
        
        if (this.element) {
            this.element.textContent = now.toLocaleTimeString('id-ID', {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
        }

        if (this.dateElement) {
            this.dateElement.textContent = now.toLocaleDateString('id-ID', {
                weekday: 'long',
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
        }
    },

    destroy: function() {
        if (this.interval) {
            clearInterval(this.interval);
        }
    }
};

// ============================================
// PREMIUM TOAST NOTIFICATION (top bar style)
// ============================================
const Toast = {
    _timer: null,

    show: function(message, type = 'info', duration = 3500) {
        // Remove any existing toast
        const old = document.getElementById('sims-toast');
        if (old) { clearTimeout(this._timer); old.remove(); }

        const cfg = {
            success : { icon: '✓', bg: '#0d9e6e', bar: '#05c48a', label: 'Berhasil' },
            error   : { icon: '✕', bg: '#dc2626', bar: '#ef4444', label: 'Gagal'    },
            warning : { icon: '!', bg: '#d97706', bar: '#f59e0b', label: 'Perhatian'},
            info    : { icon: 'i', bg: '#0055dd', bar: '#3b82f6', label: 'Info'     },
        };
        const c = cfg[type] || cfg.info;

        const el = document.createElement('div');
        el.id = 'sims-toast';
        el.innerHTML = `
            <div style="
                width:34px;height:34px;border-radius:50%;
                background:rgba(255,255,255,0.2);
                display:flex;align-items:center;justify-content:center;
                font-size:1rem;font-weight:900;color:#fff;flex-shrink:0;
            ">${c.icon}</div>
            <div style="flex:1;min-width:0;">
                <p style="font-size:0.72rem;font-weight:700;color:#fff;margin:0;opacity:.7;text-transform:uppercase;letter-spacing:.05em;">${c.label}</p>
                <p style="font-size:0.82rem;font-weight:600;color:#fff;margin:0;line-height:1.35;">${message}</p>
            </div>
            <button onclick="Toast._dismiss()" style="
                background:none;border:none;color:rgba(255,255,255,0.6);
                font-size:1.1rem;cursor:pointer;padding:0 0 0 6px;flex-shrink:0;
                line-height:1;
            ">×</button>
        `;
        el.style.cssText = `
            position:fixed; top:12px; left:50%; transform:translateX(-50%) translateY(-80px);
            width:calc(100% - 2rem); max-width:420px;
            background:${c.bg};
            padding:.75rem 1rem; border-radius:1rem;
            display:flex; align-items:center; gap:.75rem;
            box-shadow:0 8px 30px rgba(0,0,0,0.25);
            z-index:999999; opacity:0;
            transition:transform .35s cubic-bezier(0.34,1.2,0.64,1), opacity .3s ease;
            font-family:'Poppins',sans-serif;
        `;
        document.body.appendChild(el);

        // Slide down
        requestAnimationFrame(() => requestAnimationFrame(() => {
            el.style.transform = 'translateX(-50%) translateY(0)';
            el.style.opacity   = '1';
        }));

        this._timer = setTimeout(() => this._dismiss(), duration);
    },

    _dismiss() {
        const el = document.getElementById('sims-toast');
        if (!el) return;
        el.style.transform = 'translateX(-50%) translateY(-80px)';
        el.style.opacity   = '0';
        setTimeout(() => el && el.remove(), 350);
    }
};

// ============================================
// NOTIFY — centred animated modal for key actions
// ============================================
const Notify = {
    show: function({ type = 'success', title = 'Berhasil!', message = '', autoDismiss = 2200 } = {}) {
        const old = document.getElementById('sims-notify');
        if (old) old.remove();

        const map = {
            success: {
                color: '#0d9e6e', bg: '#ecfdf5',
                anim: `<svg viewBox="0 0 52 52" style="width:52px;height:52px;">
                    <circle cx="26" cy="26" r="25" fill="none" stroke="#0d9e6e" stroke-width="2"
                        stroke-dasharray="157" stroke-dashoffset="157"
                        style="animation:notifyCircle .5s ease forwards;"/>
                    <path fill="none" stroke="#0d9e6e" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                        d="M14 27 l8 8 l16-16"
                        stroke-dasharray="40" stroke-dashoffset="40"
                        style="animation:notifyCheck .4s .4s ease forwards;"/>
                </svg>`
            },
            error: {
                color: '#dc2626', bg: '#fef2f2',
                anim: `<svg viewBox="0 0 52 52" style="width:52px;height:52px;">
                    <circle cx="26" cy="26" r="25" fill="none" stroke="#dc2626" stroke-width="2"
                        stroke-dasharray="157" stroke-dashoffset="157"
                        style="animation:notifyCircle .5s ease forwards;"/>
                    <line x1="17" y1="17" x2="35" y2="35" stroke="#dc2626" stroke-width="3" stroke-linecap="round"
                        stroke-dasharray="25" stroke-dashoffset="25"
                        style="animation:notifyCheck .4s .4s ease forwards;"/>
                    <line x1="35" y1="17" x2="17" y2="35" stroke="#dc2626" stroke-width="3" stroke-linecap="round"
                        stroke-dasharray="25" stroke-dashoffset="25"
                        style="animation:notifyCheck .4s .55s ease forwards;"/>
                </svg>`
            },
            deleted: {
                color: '#dc2626', bg: '#fef2f2',
                anim: `<svg viewBox="0 0 52 52" style="width:52px;height:52px;">
                    <circle cx="26" cy="26" r="25" fill="none" stroke="#dc2626" stroke-width="2"
                        stroke-dasharray="157" stroke-dashoffset="157"
                        style="animation:notifyCircle .5s ease forwards;"/>
                    <path fill="none" stroke="#dc2626" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"
                        d="M18 20 h16 M22 20 v-3 h8 v3 M19 20 v14 a2 2 0 0 0 2 2 h10 a2 2 0 0 0 2 -2 v-14 M24 24 v8 M28 24 v8"
                        stroke-dasharray="90" stroke-dashoffset="90"
                        style="animation:notifyCheck .6s .4s ease forwards;"/>
                </svg>`
            },
        };
        const m = map[type] || map.success;

        const el = document.createElement('div');
        el.id = 'sims-notify';
        el.innerHTML = `
            <style>
                @keyframes notifyCircle { to { stroke-dashoffset: 0; } }
                @keyframes notifyCheck  { to { stroke-dashoffset: 0; } }
                @keyframes notifyIn     {
                    from { opacity:0; transform:translateX(-50%) scale(.85); }
                    to   { opacity:1; transform:translateX(-50%) scale(1);   }
                }
            </style>
            <div style="
                position:fixed; top:50%; left:50%;
                transform:translateX(-50%) translateY(-50%) scale(.85);
                background:#fff; border-radius:1.5rem;
                padding:2rem 1.75rem 1.6rem;
                text-align:center; width:calc(100% - 3rem); max-width:320px;
                box-shadow:0 20px 60px rgba(0,0,0,0.18);
                font-family:'Poppins',sans-serif;
                animation:notifyIn .3s cubic-bezier(0.34,1.4,0.64,1) forwards;
                z-index:1000000;
            ">
                <div style="width:72px;height:72px;border-radius:50%;background:${m.bg};
                    display:flex;align-items:center;justify-content:center;margin:0 auto 1rem;">
                    ${m.anim}
                </div>
                <h3 style="font-size:.95rem;font-weight:700;color:#0f172a;margin:0 0 .3rem;">${title}</h3>
                ${message ? `<p style="font-size:.75rem;color:#64748b;font-weight:500;margin:0;line-height:1.5;">${message}</p>` : ''}
            </div>
        `;
        el.style.cssText = `
            position:fixed; inset:0; z-index:999998;
            background:rgba(15,23,42,.45); backdrop-filter:blur(3px);
            display:flex; align-items:center; justify-content:center;
        `;
        el.onclick = () => el.remove();
        document.body.appendChild(el);

        if (autoDismiss > 0) {
            setTimeout(() => { if (el.parentNode) el.remove(); }, autoDismiss);
        }
    }
};

// ============================================
// CONFIRM MODAL
// ============================================
const ConfirmModal = {
    show: function({ title = 'Konfirmasi', message = 'Lanjutkan aksi ini?', confirmText = 'Lanjutkan', cancelText = 'Batal', callback = null } = {}) {
        return new Promise((resolve) => {
            const overlay = document.createElement('div');
            overlay.id = 'sims-confirm-modal';
            overlay.style.cssText = `
                position: fixed; inset: 0; z-index: 1000001;
                background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px);
                display: flex; align-items: center; justify-content: center;
                font-family: 'Poppins', sans-serif;
            `;

            const modal = document.createElement('div');
            modal.style.cssText = `
                background: #fff; width: calc(100% - 3rem); max-width: 320px;
                border-radius: 1.5rem; padding: 1.75rem; text-align: center;
                box-shadow: 0 20px 60px rgba(0,0,0,0.18);
                animation: notifyIn 0.3s cubic-bezier(0.34, 1.4, 0.64, 1) forwards;
            `;

            modal.innerHTML = `
                <h3 style="font-size: 1rem; font-weight: 700; color: #0f172a; margin: 0 0 0.5rem;">${title}</h3>
                <p style="font-size: 0.8rem; color: #64748b; font-weight: 500; margin: 0 0 1.5rem; line-height: 1.5;">${message}</p>
                <div style="display: flex; gap: 0.75rem;">
                    <button id="confirm-cancel" style="flex: 1; padding: 0.75rem; border-radius: 0.75rem; border: 1.5px solid #e2e8f0; background: #fff; color: #64748b; font-size: 0.75rem; font-weight: 700; cursor: pointer;">${cancelText}</button>
                    <button id="confirm-ok" style="flex: 1; padding: 0.75rem; border-radius: 0.75rem; border: none; background: #2f72cf; color: #fff; font-size: 0.75rem; font-weight: 700; cursor: pointer; box-shadow: 0 4px 12px rgba(47, 114, 207, 0.25);">${confirmText}</button>
                </div>
            `;

            overlay.appendChild(modal);
            document.body.appendChild(overlay);

            const handleResponse = (val) => {
                overlay.style.opacity = '0';
                modal.style.transform = 'scale(0.9)';
                setTimeout(() => {
                    overlay.remove();
                    if (callback) callback(val);
                    resolve(val);
                }, 200);
            };

            document.getElementById('confirm-ok').onclick = () => handleResponse(true);
            document.getElementById('confirm-cancel').onclick = () => handleResponse(false);
            overlay.onclick = (e) => { if (e.target === overlay) handleResponse(false); };
        });
    }
};

// ============================================
// LOADING OVERLAY
// ============================================
const Loading = {
    show: function(message = 'Memproses...') {
        // Remove existing
        this.hide();

        const overlay = document.createElement('div');
        overlay.id = 'mobile-loading-overlay';
        overlay.innerHTML = `
            <div class="loading-content">
                <div class="loading-spinner"></div>
                <p>${message}</p>
            </div>
        `;

        overlay.style.cssText = `
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.5);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10000;
        `;

        const style = document.createElement('style');
        style.textContent = `
            .loading-content {
                background: white;
                padding: 2rem;
                border-radius: 1.5rem;
                text-align: center;
                box-shadow: 0 20px 50px rgba(0,0,0,0.2);
            }
            .loading-spinner {
                width: 40px;
                height: 40px;
                border: 3px solid #E5E7EB;
                border-top-color: #3B82F6;
                border-radius: 50%;
                animation: spin 0.8s linear infinite;
                margin: 0 auto 1rem;
            }
            .loading-content p {
                font-size: 0.875rem;
                color: #6B7280;
                font-weight: 600;
            }
            @keyframes spin {
                to { transform: rotate(360deg); }
            }
        `;

        overlay.appendChild(style);
        document.body.appendChild(overlay);
    },

    hide: function() {
        const overlay = document.getElementById('mobile-loading-overlay');
        if (overlay) {
            overlay.remove();
        }
    }
};

// ============================================
// ATTENDANCE API
// ============================================
const AttendanceAPI = {
    baseUrl: '',
    csrfToken: '',

    init: function(baseUrl, csrfToken = '') {
        this.baseUrl = baseUrl;
        this.csrfToken = csrfToken;
    },

    checkIn: async function(latitude, longitude, isRetry = false) {
        if (!isRetry) Loading.show('Mencatat absen masuk...');
        try {
            const bodyParams = new URLSearchParams({
                action: 'check_in',
                latitude: latitude,
                longitude: longitude
            });
            if (this.csrfToken) {
                bodyParams.append('csrf_token', this.csrfToken);
            }

            const response = await fetch(this.baseUrl + '/api/attendance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: bodyParams
            });

            const result = await response.json();
            
            if (result.success) {
                Loading.hide();
                Notify.show({ type: 'success', title: 'Check In Berhasil!', message: result.message, autoDismiss: 2200 });
                return result;
            } else {
                const msg = result.message ? result.message.toLowerCase() : '';
                if (!isRetry && (msg.includes('token keamanan') || msg.includes('sesi') || msg.includes('token tidak valid'))) {
                    // Transparent retry
                    const refreshRes = await fetch(this.baseUrl + '/api/refresh_csrf.php');
                    if (refreshRes.ok) {
                        const refreshData = await refreshRes.json();
                        if (refreshData.success && refreshData.csrf_token) {
                            this.csrfToken = refreshData.csrf_token;
                            window.csrfToken = refreshData.csrf_token;
                            return await this.checkIn(latitude, longitude, true);
                        }
                    }
                }
                
                Loading.hide();
                if (msg.includes('token keamanan') || msg.includes('token tidak valid')) {
                    Toast.show('Sesi halaman telah usang. Memuat ulang...', 'warning');
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    Toast.show(result.message, 'error');
                }
                throw new Error(result.message);
            }
        } catch (error) {
            Loading.hide();
            Toast.show(error.message || 'Gagal mencatat absen', 'error');
            throw error;
        }
    },

    checkOut: async function(latitude, longitude, isRetry = false) {
        if (!isRetry) Loading.show('Mencatat absen pulang...');
        try {
            const bodyParams = new URLSearchParams({
                action: 'check_out',
                latitude: latitude,
                longitude: longitude
            });
            if (this.csrfToken) {
                bodyParams.append('csrf_token', this.csrfToken);
            }

            const response = await fetch(this.baseUrl + '/api/attendance.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: bodyParams
            });

            const result = await response.json();
            
            if (result.success) {
                Loading.hide();
                Notify.show({ type: 'success', title: 'Check Out Berhasil!', message: result.message, autoDismiss: 2200 });
                return result;
            } else {
                const msg = result.message ? result.message.toLowerCase() : '';
                if (!isRetry && (msg.includes('token keamanan') || msg.includes('sesi') || msg.includes('token tidak valid'))) {
                    // Transparent retry
                    const refreshRes = await fetch(this.baseUrl + '/api/refresh_csrf.php');
                    if (refreshRes.ok) {
                        const refreshData = await refreshRes.json();
                        if (refreshData.success && refreshData.csrf_token) {
                            this.csrfToken = refreshData.csrf_token;
                            window.csrfToken = refreshData.csrf_token;
                            return await this.checkOut(latitude, longitude, true);
                        }
                    }
                }
                
                Loading.hide();
                if (msg.includes('token keamanan') || msg.includes('token tidak valid')) {
                    Toast.show('Sesi halaman telah usang. Memuat ulang...', 'warning');
                    setTimeout(() => window.location.reload(), 1500);
                } else {
                    Toast.show(result.message, 'error');
                }
                throw new Error(result.message);
            }
        } catch (error) {
            Loading.hide();
            Toast.show(error.message || 'Gagal mencatat absen', 'error');
            throw error;
        }
    }
};

// ============================================
// JOURNAL API
// ============================================
const JournalAPI = {
    baseUrl: '',
    type: 'teacher', // or 'staff'
    csrfToken: '',

    init: function(baseUrl, type, csrfToken = '') {
        this.baseUrl = baseUrl;
        this.type = type;
        this.csrfToken = csrfToken;
    },

    submit: async function(formData, isRetry = false) {
        if (!isRetry) Loading.show('Menyimpan jurnal...');
        try {
            if (this.csrfToken) {
                // Remove existing if any, so we can append fresh one
                if (formData.has('csrf_token')) formData.delete('csrf_token');
                formData.append('csrf_token', this.csrfToken);
            }
            const endpoint = this.type === 'teacher' 
                ? '/api/teacher_journal.php' 
                : '/api/staff_journal.php';

            const response = await fetch(this.baseUrl + endpoint, {
                method: 'POST',
                body: formData
            });

            const result = await response.json();
            
            if (result.success) {
                Loading.hide();
                Toast.show(result.message, 'success');
                return result;
            } else {
                const msg = result.message ? result.message.toLowerCase() : '';
                if (!isRetry && (msg.includes('token keamanan') || msg.includes('sesi') || msg.includes('token tidak valid'))) {
                    // Transparent retry
                    const refreshRes = await fetch(this.baseUrl + '/api/refresh_csrf.php');
                    if (refreshRes.ok) {
                        const refreshData = await refreshRes.json();
                        if (refreshData.success && refreshData.csrf_token) {
                            this.csrfToken = refreshData.csrf_token;
                            window.csrfToken = refreshData.csrf_token;
                            return await this.submit(formData, true);
                        }
                    }
                }
                
                Loading.hide();
                Toast.show(result.message, 'error');
                throw new Error(result.message);
            }
        } catch (error) {
            Loading.hide();
            Toast.show(error.message || 'Gagal menyimpan jurnal', 'error');
            throw error;
        }
    }
};

// ============================================
// SWIPE GESTURE
// ============================================
const SwipeHandler = {
    init: function(element, callbacks) {
        let touchStartX = 0;
        let touchStartY = 0;
        let touchEndX = 0;
        let touchEndY = 0;

        element.addEventListener('touchstart', (e) => {
            touchStartX = e.changedTouches[0].screenX;
            touchStartY = e.changedTouches[0].screenY;
        }, { passive: true });

        element.addEventListener('touchend', (e) => {
            touchEndX = e.changedTouches[0].screenX;
            touchEndY = e.changedTouches[0].screenY;
            this.handleSwipe(touchStartX, touchStartY, touchEndX, touchEndY, callbacks);
        }, { passive: true });
    },

    handleSwipe: function(startX, startY, endX, endY, callbacks) {
        const diffX = startX - endX;
        const diffY = startY - endY;
        const threshold = 50;

        if (Math.abs(diffX) > Math.abs(diffY)) {
            // Horizontal swipe
            if (Math.abs(diffX) > threshold) {
                if (diffX > 0 && callbacks.onSwipeLeft) {
                    callbacks.onSwipeLeft();
                } else if (diffX < 0 && callbacks.onSwipeRight) {
                    callbacks.onSwipeRight();
                }
            }
        }
    }
};

// ============================================
// HAPTIC FEEDBACK (BETA)
// ============================================
const Haptic = {
    vibrate: function(pattern = 10) {
        if ("vibrate" in navigator) {
            navigator.vibrate(pattern);
        }
    },
    light: function() { this.vibrate(10); },
    medium: function() { this.vibrate(20); },
    error: function() { this.vibrate([50, 100, 50]); },
    success: function() { this.vibrate([30, 50, 30]); }
};

// ============================================
// PAGE TRANSITIONS
// ============================================
const PageTransition = {
    animateIn: function() {
        const content = document.querySelector('.mobile-content');
        if (content) {
            const clearTransitionStyles = () => {
                content.style.transition = '';
                content.style.opacity = '';
                content.style.transform = '';
                content.style.filter = '';
            };

            content.style.opacity = '0';
            content.style.transform = 'translateY(15px)';
            content.style.filter = 'blur(4px)';
            
            requestAnimationFrame(() => {
                content.style.transition = 'all 0.5s cubic-bezier(0.23, 1, 0.32, 1)';
                content.style.opacity = '1';
                content.style.transform = 'translateY(0)';
                content.style.filter = 'blur(0)';
            });

            window.setTimeout(clearTransitionStyles, 550);
        }
    }
};

// Handle interactive elements
function initInteractions() {
    // Add touch feedback to all actionable items
    const touchable = document.querySelectorAll('.nav-item, .fab-item, .header-btn, .mobile-btn, .action-card, .btn-press');
    touchable.forEach(el => {
        el.addEventListener('touchstart', () => {
            Haptic.light();
            el.style.transform = 'scale(0.95)';
            el.style.transition = 'transform 0.1s ease';
        });
        
        el.addEventListener('touchend', () => {
            el.style.transform = 'scale(1)';
        });
        
        el.addEventListener('touchcancel', () => {
            el.style.transform = 'scale(1)';
        });
    });

    // Ripple effect simulation (Simplified)
    document.addEventListener('click', function(e) {
        if (e.target.closest('.mobile-btn, .btn-press')) {
            const btn = e.target.closest('.mobile-btn, .btn-press');
            btn.style.opacity = '0.7';
            setTimeout(() => btn.style.opacity = '1', 150);
        }
    });
}

// ============================================
// INITIALIZE ON LOAD
// ============================================
document.addEventListener('DOMContentLoaded', function() {
    // Animate page in
    PageTransition.animateIn();
    
    // Init interactions
    initInteractions();

    // Initialize clock if present
    Clock.init('clock-time', 'clock-date');
    
    // Add active class to bottom nav based on URL if not set
    const urlParams = new URLSearchParams(window.location.search);
    const currentPage = urlParams.get('page') || 'dashboard';
    const navItems = document.querySelectorAll('.nav-item');
    navItems.forEach(item => {
        if (item.getAttribute('data-menu') === currentPage) {
            item.classList.add('active');
        } else {
            item.classList.remove('active');
        }
    });
    
    // FAB active state
    const fab = document.querySelector('.fab-item');
    if (fab && currentPage === 'absen') {
        fab.classList.add('active');
        fab.style.background = 'linear-gradient(135deg, var(--accent) 0%, #d97706 100%)';
        fab.style.boxShadow = '0 8px 30px rgba(245, 158, 11, 0.5)';
    }
});