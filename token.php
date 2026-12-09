<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$pdo = getDB();
$settings = getSettings();
$flash = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'generate') {
        $jenis = in_array($_POST['jenis'] ?? '', ['MASUK', 'PULANG', 'UMUM'], true) ? $_POST['jenis'] : 'UMUM';
        $durasiMenit = max(5, (int)($_POST['durasi'] ?? 120));
        $tokenStr = 'TB-QR-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $mulai = date('Y-m-d H:i:s');
        $sampai = date('Y-m-d H:i:s', time() + ($durasiMenit * 60));

        $pdo->prepare("INSERT INTO qr_tokens (token, jenis, berlaku_mulai, berlaku_sampai, dibuat_oleh, is_active) VALUES (?, ?, ?, ?, ?, 1)")
            ->execute([$tokenStr, $jenis, $mulai, $sampai, $user['nama_lengkap']]);
        $flash = "Token QR baru ($tokenStr) berhasil dibuat.";
    } elseif ($act === 'deactivate') {
        $id = (int)($_POST['id'] ?? 0);
        $pdo->prepare("UPDATE qr_tokens SET is_active = 0 WHERE id = ?")->execute([$id]);
        $flash = "Token dinonaktifkan.";
    }
}

$tokens = $pdo->query("SELECT * FROM qr_tokens ORDER BY id DESC LIMIT 15")->fetchAll();
$activeToken = $pdo->query("SELECT * FROM qr_tokens WHERE is_active = 1 AND berlaku_sampai >= CURRENT_TIMESTAMP ORDER BY id DESC LIMIT 1")->fetch();

$pageTitle = 'Token QR Dinamis';
$activeMenu = ($user['role'] ?? '') === 'piket' ? 'token' : 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">Token QR Presensi Dinamis</h1>
            <p class="text-xs text-slate-500 mt-1">Buat token QR berkala untuk ditampilkan di layar lobi atau divalidasi di Terminal Scan QR.</p>
        </div>
        <a href="scan_qr.php" class="px-5 py-2.5 rounded-full bg-blue-600 text-white text-xs font-bold hover:bg-blue-700 shadow-md">
            <i class="fa-solid fa-qrcode mr-1.5"></i>Buka Terminal Scan QR
        </a>
    </section>

    <?php if ($flash): ?>
        <div class="px-4 py-3 rounded-2xl bg-emerald-50 text-emerald-700 border border-emerald-200 text-sm font-semibold"><?= e($flash) ?></div>
    <?php endif; ?>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-5 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-5">
            <h2 class="text-base font-extrabold text-slate-800">QR Token Aktif Saat Ini</h2>
            <?php if ($activeToken): ?>
                <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 flex flex-col items-center text-center">
                    <div id="activeQrBox" class="p-4 bg-white rounded-2xl shadow-sm border border-slate-100"></div>
                    <div class="mt-4 font-mono text-sm font-extrabold text-blue-700 bg-blue-50 px-3 py-1 rounded-lg border border-blue-200">
                        <?= e($activeToken['token']) ?>
                    </div>
                    <p class="text-xs text-slate-500 mt-2">Berlaku sampai: <strong><?= e(date('d M Y H:i', strtotime($activeToken['berlaku_sampai']))) ?> WIB</strong></p>
                </div>
                <script>
                new QRCode(document.getElementById('activeQrBox'), {
                    text: <?= json_encode($activeToken['token']) ?>,
                    width: 190,
                    height: 190
                });
                </script>
            <?php else: ?>
                <div class="p-8 text-center text-slate-400 bg-slate-50 rounded-2xl">Belum ada token QR aktif. Silakan buat baru.</div>
            <?php endif; ?>

            <form method="POST" class="space-y-3 pt-2 border-t border-slate-100">
                <input type="hidden" name="action" value="generate">
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jenis Sesi</label>
                        <select name="jenis" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                            <option value="UMUM">UMUM (Masuk/Pulang)</option>
                            <option value="MASUK">MASUK</option>
                            <option value="PULANG">PULANG</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Masa Berlaku (Menit)</label>
                        <input type="number" name="durasi" value="180" min="5" max="1440" class="w-full px-3 py-2 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                    </div>
                </div>
                <button type="submit" class="w-full py-3 rounded-xl bg-purple-600 hover:bg-purple-700 text-white font-bold text-sm shadow-md">
                    <i class="fa-solid fa-wand-magic-sparkles mr-1.5"></i>Generate Token QR Baru
                </button>
            </form>
        </div>

        <div class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Riwayat Token QR</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-sm text-left">
                    <thead class="bg-slate-50 text-xs uppercase text-slate-500 font-bold">
                        <tr>
                            <th class="px-4 py-2.5">Token</th>
                            <th class="px-4 py-2.5">Jenis</th>
                            <th class="px-4 py-2.5">Berlaku Sampai</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <?php foreach ($tokens as $tk):
                            $valid = ((int)$tk['is_active'] === 1 && strtotime($tk['berlaku_sampai']) >= time());
                        ?>
                            <tr>
                                <td class="px-4 py-2.5 font-mono text-xs font-bold text-slate-700"><?= e($tk['token']) ?></td>
                                <td class="px-4 py-2.5 text-xs font-bold"><?= e($tk['jenis']) ?></td>
                                <td class="px-4 py-2.5 text-xs text-slate-500"><?= e(date('d/m H:i', strtotime($tk['berlaku_sampai']))) ?></td>
                                <td class="px-4 py-2.5">
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold <?= $valid ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-500' ?>">
                                        <?= $valid ? 'AKTIF' : 'NONAKTIF' ?>
                                    </span>
                                </td>
                                <td class="px-4 py-2.5">
                                    <?php if ($valid): ?>
                                        <form method="POST">
                                            <input type="hidden" name="action" value="deactivate">
                                            <input type="hidden" name="id" value="<?= (int)$tk['id'] ?>">
                                            <button type="submit" class="text-xs font-bold text-rose-600 hover:underline">Matikan</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-xs text-slate-400">-</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</main>

<?php include __DIR__ . '/includes/footer.php'; ?>

