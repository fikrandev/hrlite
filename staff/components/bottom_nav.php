<?php
/**
 * Bottom Navigation Component - Guru
 * Refined floating mobile nav with center FAB for Absen
 */
$current_page = $page ?? 'dashboard';
?>

<nav class="bnav-shell">
    <div class="bnav">
        <a href="<?= APP_URL ?>/staff?page=dashboard" class="bnav-item <?= $current_page === 'dashboard' ? 'bnav-active' : '' ?>">
            <span class="bnav-icon-wrap">
                <i class="fas fa-house-chimney"></i>
            </span>
            <span>Home</span>
        </a>

        <a href="<?= APP_URL ?>/staff?page=jurnal" class="bnav-item <?= in_array($current_page, ['jurnal', 'data_jurnal']) ? 'bnav-active' : '' ?>">
            <span class="bnav-icon-wrap">
                <i class="fas fa-book-bookmark"></i>
            </span>
            <span>Jurnal</span>
        </a>

        <a href="<?= APP_URL ?>/staff?page=absen" class="bnav-fab">
            <div class="bnav-fab-ring <?= $current_page === 'absen' ? 'bnav-fab-ring-active' : '' ?>">
                <div class="bnav-fab-btn <?= $current_page === 'absen' ? 'bnav-fab-active' : '' ?>">
                    <i class="fas fa-fingerprint"></i>
                </div>
            </div>
            <span class="bnav-fab-lbl">Absen</span>
        </a>

        <a href="<?= APP_URL ?>/staff?page=cuti" class="bnav-item <?= $current_page === 'cuti' ? 'bnav-active' : '' ?>">
            <span class="bnav-icon-wrap">
                <i class="fas fa-plane-departure"></i>
            </span>
            <span>Cuti</span>
        </a>

        <a href="<?= APP_URL ?>/staff?page=akun" class="bnav-item <?= $current_page === 'akun' ? 'bnav-active' : '' ?>">
            <span class="bnav-icon-wrap">
                <i class="fas fa-circle-user"></i>
            </span>
            <span>Akun</span>
        </a>
    </div>
</nav>

<style>
.bnav-shell {
    position: fixed;
    left: 0;
    right: 0;
    bottom: 0;
    inset: auto 0 0 0;
    z-index: 9999;
    padding: 0 0.9rem calc(env(safe-area-inset-bottom) + 0.7rem);
    pointer-events: none;
    -webkit-transform: translate3d(0, 0, 0);
    transform: translate3d(0, 0, 0);
    backface-visibility: hidden;
    -webkit-backface-visibility: hidden;
}

.bnav {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: space-between;
    max-width: 480px;
    margin: 0 auto;
    min-height: 76px;
    padding: 0.8rem 0.5rem 0.65rem;
    background:
        radial-gradient(circle at top, rgba(255,255,255,0.24), transparent 40%),
        linear-gradient(135deg, rgba(67, 143, 245, 0.97), rgba(41, 106, 226, 0.98));
    box-shadow: 0 20px 45px -22px rgba(35, 98, 196, 0.5);
    border: 1px solid rgba(255, 255, 255, 0.28);
    border-radius: 1.8rem;
    overflow: visible;
    pointer-events: auto;
}

.bnav-item {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex: 1;
    min-height: 60px;
    gap: 0.28rem;
    border-radius: 1.1rem;
    text-decoration: none !important;
    color: rgba(255, 255, 255, 0.72) !important;
    transition: transform 0.2s ease, color 0.2s ease, background 0.2s ease;
    position: relative;
}

.bnav-icon-wrap {
    width: 2.35rem;
    height: 2.35rem;
    border-radius: 0.95rem;
    display: flex;
    align-items: center;
    justify-content: center;
    background: transparent;
    transition: transform 0.2s ease, background 0.2s ease, box-shadow 0.2s ease;
}

.bnav-item i {
    font-size: 1.15rem;
    line-height: 1;
    transition: transform 0.2s ease, filter 0.2s ease;
}

.bnav-item span {
    font-size: 0.58rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    line-height: 1;
    font-family: 'Poppins', sans-serif;
}

.bnav-item.bnav-active {
    color: #ffffff !important;
}

.bnav-item.bnav-active .bnav-icon-wrap {
    background: rgba(255, 255, 255, 0.17);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.18), 0 12px 20px -18px rgba(15, 23, 42, 0.35);
}

.bnav-item.bnav-active i {
    transform: translateY(-1px);
    filter: drop-shadow(0 0 8px rgba(255, 255, 255, 0.32));
}

.bnav-item.bnav-active::before {
    content: "";
    position: absolute;
    top: -0.18rem;
    left: 50%;
    transform: translateX(-50%);
    width: 22px;
    height: 4px;
    background: rgba(255,255,255,0.96);
    border-radius: 999px;
    box-shadow: 0 0 10px rgba(255, 255, 255, 0.46);
}

.bnav-fab {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    flex: 1;
    text-decoration: none !important;
    position: relative;
    margin-top: -1.9rem;
    z-index: 10;
    gap: 0.35rem;
}

.bnav-fab-ring {
    width: 4.55rem;
    height: 4.55rem;
    border-radius: 1.6rem;
    padding: 0.32rem;
    background: rgba(255,255,255,0.16);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.16);
    transition: transform 0.25s ease, box-shadow 0.25s ease, background 0.25s ease;
}

.bnav-fab-ring-active {
    background: rgba(255,255,255,0.22);
    box-shadow: inset 0 1px 0 rgba(255,255,255,0.22), 0 14px 24px -20px rgba(15, 23, 42, 0.4);
}

.bnav-fab-btn {
    width: 100%;
    height: 100%;
    border-radius: 1.35rem;
    background: linear-gradient(180deg, #ffffff, #eef5ff);
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.75rem;
    color: var(--m3-primary-strong);
    box-shadow: 0 16px 30px -18px rgba(51, 140, 255, 0.52), 0 12px 18px -20px rgba(15,23,42,0.35);
    transition: all 0.25s cubic-bezier(0.34, 1.56, 0.64, 1);
    border: 1px solid rgba(255,255,255,0.72);
}

.bnav-fab-btn.bnav-fab-active {
    background: linear-gradient(180deg, #ffffff, #f4f8ff);
    color: var(--m3-primary-strong);
    box-shadow: 0 20px 34px -18px rgba(51, 140, 255, 0.56), 0 0 0 4px rgba(255,255,255,0.24);
    transform: scale(1.05);
}

.bnav-fab:active .bnav-fab-ring,
.bnav-item:active .bnav-icon-wrap {
    transform: scale(0.95);
}

.bnav-fab-lbl {
    font-size: 0.58rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.07em;
    color: rgba(255,255,255,0.82);
    font-family: 'Poppins', sans-serif;
    line-height: 1;
    text-shadow: 0 1px 6px rgba(30, 64, 175, 0.18);
}

@media (max-width: 360px) {
    .bnav-shell {
        padding-left: 0.65rem;
        padding-right: 0.65rem;
    }

    .bnav {
        min-height: 72px;
        padding-left: 0.35rem;
        padding-right: 0.35rem;
    }

    .bnav-item span,
    .bnav-fab-lbl {
        font-size: 0.54rem;
    }
}

/* iOS Safari: keep floating nav pinned to visual viewport bottom while scrolling */
@supports (-webkit-touch-callout: none) {
    html,
    body {
        height: -webkit-fill-available;
    }

    body.mobile-app {
        min-height: -webkit-fill-available;
    }

    .bnav-shell {
        position: fixed !important;
        bottom: max(0px, var(--bnav-ios-offset, 0px)) !important;
        padding-bottom: calc(env(safe-area-inset-bottom) + 0.7rem);
    }
}
</style>

<script>
(() => {
    const shell = document.querySelector('.bnav-shell');
    const vv = window.visualViewport;
    if (!shell || !vv) {
        return;
    }

    let rafId = 0;

    const syncBottomOffset = () => {
        rafId = 0;
        const layoutHeight = document.documentElement ? document.documentElement.clientHeight : window.innerHeight;
        const visualBottom = vv.height + vv.offsetTop;
        const hiddenBottomInset = Math.max(0, layoutHeight - visualBottom);
        shell.style.setProperty('--bnav-ios-offset', hiddenBottomInset.toFixed(2) + 'px');
    };

    const queueSync = () => {
        if (rafId) {
            return;
        }
        rafId = window.requestAnimationFrame(syncBottomOffset);
    };

    vv.addEventListener('resize', queueSync);
    vv.addEventListener('scroll', queueSync);
    window.addEventListener('orientationchange', queueSync);
    window.addEventListener('pageshow', queueSync);

    queueSync();
})();
</script>
