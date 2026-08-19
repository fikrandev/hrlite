<?php
require_once __DIR__ . '/config/config.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset PWA Guru</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: Arial, sans-serif;
            background: #f3f8ff;
            color: #1f2937;
        }
        .box {
            width: min(90vw, 420px);
            background: #fff;
            border-radius: 14px;
            border: 1px solid #dbeafe;
            box-shadow: 0 12px 28px rgba(59, 130, 246, 0.16);
            padding: 20px 18px;
        }
        .title {
            margin: 0 0 8px;
            font-size: 18px;
            font-weight: 700;
            color: #1d4ed8;
        }
        .desc {
            margin: 0;
            font-size: 13px;
            line-height: 1.55;
            color: #4b5563;
        }
        .status {
            margin-top: 12px;
            font-size: 12px;
            color: #374151;
            background: #eff6ff;
            border-radius: 10px;
            padding: 10px 12px;
            border: 1px solid #bfdbfe;
        }
    </style>
</head>
<body>
    <div class="box">
        <h1 class="title">Reset PWA Guru</h1>
        <p class="desc">Sedang membersihkan cache dan service worker lama supaya dashboard guru memuat versi terbaru.</p>
        <div id="status" class="status">Memproses...</div>
    </div>

    <script>
        (async function () {
            const statusEl = document.getElementById('status');
            const nextUrl = '<?= APP_URL ?>/guru/?page=dashboard&pwa_reset=1&ts=' + Date.now();

            try {
                let unregisteredCount = 0;
                let deletedCacheCount = 0;

                if ('serviceWorker' in navigator) {
                    const registrations = await navigator.serviceWorker.getRegistrations();
                    for (const registration of registrations) {
                        let scopePath = '';
                        try {
                            scopePath = new URL(registration.scope).pathname || '';
                        } catch (e) {}

                        if (scopePath.indexOf('/guru/') !== -1) {
                            const removed = await registration.unregister();
                            if (removed) {
                                unregisteredCount++;
                            }
                        }
                    }
                }

                if ('caches' in window) {
                    const keys = await caches.keys();
                    for (const key of keys) {
                        if (key.indexOf('sims-guru-pwa-') === 0) {
                            const removed = await caches.delete(key);
                            if (removed) {
                                deletedCacheCount++;
                            }
                        }
                    }
                }

                statusEl.textContent = 'Berhasil reset (' + unregisteredCount + ' SW, ' + deletedCacheCount + ' cache). Mengarahkan ke dashboard...';
            } catch (err) {
                statusEl.textContent = 'Reset otomatis tidak penuh. Tetap diarahkan ke dashboard...';
            }

            setTimeout(function () {
                window.location.replace(nextUrl);
            }, 900);
        })();
    </script>
</body>
</html>
