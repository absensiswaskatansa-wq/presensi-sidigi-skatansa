<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'petugas_kantin']);
$pdo = getDB();
ensureEkantinGuruSupport($pdo);
if (session_status() === PHP_SESSION_ACTIVE) {
    $_SESSION['_ekantin_schema_v2'] = 1;
}
$settings = getSettings();

$isAdmin = ($user['role'] ?? '') === 'admin';
$isPetugasKantin = ($user['role'] ?? '') === 'petugas_kantin';

$tab = $_GET['tab'] ?? 'pos';
$allowedTabs = $isAdmin ? ['pos', 'topup', 'riwayat'] : ['pos', 'riwayat'];
if (!in_array($tab, $allowedTabs, true)) {
    $tab = 'pos';
}

$totalSaldoSiswa = (float)$pdo->query("SELECT COALESCE(SUM(saldo_ekantin),0) FROM siswa WHERE is_active = 1")->fetchColumn();
$totalSaldoGuru  = (float)$pdo->query("SELECT COALESCE(SUM(saldo_ekantin),0) FROM guru WHERE is_active = 1")->fetchColumn();
$totalSaldoBeredar = $totalSaldoSiswa + $totalSaldoGuru;
$stTrxHariIni = $pdo->prepare("SELECT COUNT(*) FROM ekantin_transaksi WHERE created_at >= ? AND created_at < ?");
$stTrxHariIni->execute([date('Y-m-d') . ' 00:00:00', date('Y-m-d', strtotime('+1 day')) . ' 00:00:00']);
$transaksiHariIni = (int)$stTrxHariIni->fetchColumn();

$riwayat = $pdo->query(
    "SELECT t.*,
            COALESCE(t.tipe, 'siswa') AS ref_tipe,
            COALESCE(s.nama_siswa, g.nama_guru, 'Pengguna') AS nama_pemilik,
            COALESCE(s.nisn, g.nip, '-') AS kode_pemilik,
            COALESCE(k.nama_kelas, g.jabatan, '-') AS sub_pemilik
     FROM ekantin_transaksi t
     LEFT JOIN siswa s ON COALESCE(t.tipe, 'siswa') = 'siswa' AND s.id = COALESCE(t.ref_id, t.siswa_id)
     LEFT JOIN kelas k ON k.id = s.kelas_id
     LEFT JOIN guru g ON t.tipe = 'guru' AND g.id = t.ref_id
     ORDER BY t.id DESC LIMIT 50"
)->fetchAll();

$siswaList = $pdo->query(
    "SELECT s.id, s.nisn, s.uid_rfid, s.nama_siswa, s.saldo_ekantin, k.nama_kelas
     FROM siswa s LEFT JOIN kelas k ON k.id = s.kelas_id
     WHERE s.is_active = 1 ORDER BY s.nama_siswa ASC"
)->fetchAll();
$guruList = $pdo->query(
    "SELECT id, nip, uid_rfid, nama_guru, jabatan, saldo_ekantin
     FROM guru WHERE is_active = 1 ORDER BY nama_guru ASC"
)->fetchAll();

$pageTitle = 'E-Kantin & Saldo Siswa';
$activeMenu = 'ekantin';
include __DIR__ . '/includes/header.php';
if ($isPetugasKantin): ?>
<nav class="bg-white border-b border-slate-200/80 sticky top-0 z-40 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
        <?php $logoUrl = getSchoolLogoUrl($settings); ?>
        <div class="flex items-center gap-3">
            <?php if ($logoUrl): ?>
                <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center overflow-hidden shadow-sm">
                    <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain p-0.5">
                </div>
            <?php else: ?>
                <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-emerald-600 to-teal-700 text-white flex items-center justify-center shadow-md">
                    <i class="fa-solid fa-store text-lg"></i>
                </div>
            <?php endif; ?>
            <div>
                <div class="text-base font-extrabold text-slate-800 uppercase"><?= e($settings['nama_sekolah']) ?></div>
                <div class="text-[11px] font-semibold text-emerald-600">Portal Petugas E-Kantin</div>
            </div>
        </div>
        <div class="flex items-center gap-3">
            <div class="hidden sm:block text-right">
                <div class="text-xs font-bold text-slate-700"><?= e($user['nama_lengkap']) ?></div>
                <div class="text-[11px] text-slate-400">Petugas Kantin</div>
            </div>
            <a href="logout.php" onclick="return confirm('Keluar dari portal E-Kantin?')"
                class="px-3.5 py-2 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 transition">
                <i class="fa-solid fa-right-from-bracket mr-1"></i>Keluar
            </a>
        </div>
    </div>
</nav>
<?php else:
    include __DIR__ . '/includes/navbar_admin.php';
endif;
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">

    <!-- Header -->
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col md:flex-row md:items-center md:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">E-Kantin Cashless &amp; Saldo Siswa</h1>
            <p class="text-xs text-slate-500 font-medium mt-1">Transaksi kantin menggunakan Tap Kartu RFID / NISN dengan notifikasi WhatsApp otomatis ke Orang Tua.</p>
        </div>
        <div class="flex flex-wrap gap-3">
            <div class="px-4 py-2 rounded-2xl bg-emerald-50 border border-emerald-200 text-xs">
                <div class="text-emerald-600 font-bold">Total Saldo Siswa</div>
                <div class="text-base font-extrabold text-emerald-700"><?= formatRupiah($totalSaldoBeredar) ?></div>
            </div>
            <div class="px-4 py-2 rounded-2xl bg-blue-50 border border-blue-200 text-xs">
                <div class="text-blue-600 font-bold">Transaksi Hari Ini</div>
                <div class="text-base font-extrabold text-blue-700"><?= $transaksiHariIni ?>x</div>
            </div>
        </div>
    </section>

    <!-- Tabs -->
    <div class="flex flex-wrap gap-2">
        <a href="?tab=pos" class="px-5 py-2.5 rounded-xl text-xs font-extrabold transition <?= $tab === 'pos' ? 'bg-blue-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
            <i class="fa-solid fa-cash-register mr-1.5"></i>POS Kasir Kantin
        </a>
        <?php if ($isAdmin): ?>
            <a href="?tab=topup" class="px-5 py-2.5 rounded-xl text-xs font-extrabold transition <?= $tab === 'topup' ? 'bg-emerald-600 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
                <i class="fa-solid fa-wallet mr-1.5"></i>Top-Up Saldo (Admin)
            </a>
        <?php endif; ?>
        <a href="?tab=riwayat" class="px-5 py-2.5 rounded-xl text-xs font-extrabold transition <?= $tab === 'riwayat' ? 'bg-amber-500 text-white shadow-md' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50' ?>">
            <i class="fa-solid fa-clock-rotate-left mr-1.5"></i>Riwayat Transaksi
        </a>
    </div>

    <?php if ($tab === 'pos' || $tab === 'topup'): ?>
        <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Panel Scan / Pilih Siswa -->
            <div class="lg:col-span-5 bg-white rounded-2xl card-shadow p-6 border border-slate-100 space-y-4">
                <h2 class="text-base font-extrabold text-slate-800">
                    <?= $tab === 'pos' ? '1. Tap Kartu RFID / Cari Murid &amp; Guru' : '1. Pilih Murid / Guru untuk Top-Up' ?>
                </h2>

                <div class="flex gap-2">
                    <input type="text" id="kantinLookupInput" placeholder="Tap RFID, ketik NISN (Murid) atau NIP (Guru)..." autofocus
                        class="flex-1 px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-mono focus:outline-none focus:border-blue-500">
                    <button type="button" onclick="lookupSiswa()" class="px-4 py-2.5 rounded-xl bg-blue-600 text-white text-xs font-bold hover:bg-blue-700">
                        Cek
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-500 mb-1">Atau Pilih Cepat dari Daftar:</label>
                    <select onchange="if(this.value){ document.getElementById('kantinLookupInput').value=this.value; lookupSiswa(); }"
                        class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-xs font-semibold">
                        <option value="">-- Pilih Murid / Guru --</option>
                        <optgroup label="Murid (Siswa)">
                            <?php foreach ($siswaList as $sl): ?>
                                <option value="<?= e($sl['nisn']) ?>">[<?= e($sl['nama_kelas']) ?>] <?= e($sl['nama_siswa']) ?> (<?= formatRupiah($sl['saldo_ekantin']) ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                        <optgroup label="Guru">
                            <?php foreach ($guruList as $gl): ?>
                                <option value="<?= e($gl['nip']) ?>">[<?= e($gl['jabatan']) ?>] <?= e($gl['nama_guru']) ?> (<?= formatRupiah($gl['saldo_ekantin']) ?>)</option>
                            <?php endforeach; ?>
                        </optgroup>
                    </select>
                </div>

                <div id="siswaPreviewCard" class="hidden p-4 rounded-2xl bg-gradient-to-br from-slate-800 to-slate-900 text-white space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-blue-300" id="prevKelas"></span>
                        <span class="text-[11px] font-mono text-slate-300" id="prevNisn"></span>
                    </div>
                    <div class="text-lg font-extrabold" id="prevNama"></div>
                    <div class="pt-2 border-t border-white/10 flex items-center justify-between">
                        <span class="text-xs text-slate-300">Saldo Tersedia</span>
                        <span class="text-xl font-extrabold text-emerald-400" id="prevSaldo"></span>
                    </div>
                </div>
            </div>

            <!-- Panel Nominal Transaksi -->
            <div class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
                <h2 class="text-base font-extrabold text-slate-800 mb-4">
                    <?= $tab === 'pos' ? '2. Input Pembelian Kantin' : '2. Nominal Top-Up Saldo' ?>
                </h2>

                <form id="formEkantin" class="space-y-4">
                    <input type="hidden" name="action" value="transaksi">
                    <input type="hidden" name="tipe" id="trxTipe" value="siswa">
                    <input type="hidden" name="ref_id" id="trxSiswaId" required>
                    <input type="hidden" name="jenis" value="<?= $tab === 'pos' ? 'BELANJA' : 'TOPUP' ?>">

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Nominal (Rp)</label>
                        <input type="number" name="nominal" id="trxNominal" min="500" step="500" required placeholder="Contoh: 10000"
                            class="w-full px-4 py-3 rounded-xl border border-slate-200 bg-slate-50 text-xl font-extrabold text-slate-800 focus:outline-none focus:border-blue-500">
                        <div class="flex flex-wrap gap-2 mt-2.5">
                            <?php foreach ([2000, 5000, 10000, 15000, 20000, 50000] as $nom): ?>
                                <button type="button" onclick="document.getElementById('trxNominal').value=<?= $nom ?>"
                                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-blue-100 hover:text-blue-700 text-xs font-bold text-slate-700 transition">
                                    Rp <?= number_format($nom, 0, ',', '.') ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1.5">Keterangan Item / Catatan</label>
                        <input type="text" name="keterangan" id="trxKet"
                            value="<?= $tab === 'pos' ? 'Jajan Kantin Sekolah' : 'Top-up Tunai di Loket Admin' ?>"
                            class="w-full px-4 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>

                    <button type="submit"
                        class="w-full py-3.5 rounded-xl font-extrabold text-sm text-white shadow-lg transition <?= $tab === 'pos' ? 'bg-blue-600 hover:bg-blue-700 shadow-blue-600/20' : 'bg-emerald-600 hover:bg-emerald-700 shadow-emerald-600/20' ?>">
                        <i class="fa-solid fa-check-circle mr-1.5"></i>
                        <?= $tab === 'pos' ? 'Proses Pembayaran Cashless' : 'Tambahkan Saldo Sekarang' ?>
                    </button>
                </form>
            </div>
        </section>
    <?php endif; ?>

    <!-- Tabel Riwayat Transaksi -->
    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex items-center justify-between">
            <h2 class="text-base font-extrabold text-slate-800">Riwayat Mutasi E-Kantin Terbaru</h2>
            <span class="text-xs font-bold text-slate-400">50 transaksi terakhir</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold">
                    <tr>
                        <th class="px-5 py-3">Waktu</th>
                        <th class="px-5 py-3">Pemilik Saldo</th>
                        <th class="px-5 py-3">Jenis</th>
                        <th class="px-5 py-3">Nominal</th>
                        <th class="px-5 py-3">Saldo Akhir</th>
                        <th class="px-5 py-3">Keterangan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php if (empty($riwayat)): ?>
                        <tr><td colspan="6" class="px-5 py-8 text-center text-slate-400">Belum ada transaksi E-Kantin.</td></tr>
                    <?php else: foreach ($riwayat as $r): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3 text-xs text-slate-500"><?= e(date('d/m/Y H:i', strtotime($r['created_at']))) ?></td>
                            <td class="px-5 py-3">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-extrabold uppercase <?= $r['ref_tipe'] === 'guru' ? 'bg-indigo-100 text-indigo-700' : 'bg-sky-100 text-sky-700' ?>">
                                        <?= $r['ref_tipe'] === 'guru' ? 'GURU' : 'MURID' ?>
                                    </span>
                                    <span class="font-bold text-slate-800"><?= e($r['nama_pemilik']) ?></span>
                                </div>
                                <div class="text-xs text-slate-400"><?= e($r['sub_pemilik']) ?> &bull; <?= e($r['kode_pemilik']) ?></div>
                            </td>
                            <td class="px-5 py-3">
                                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold <?= $r['jenis'] === 'TOPUP' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' ?>">
                                    <?= e($r['jenis']) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3 font-extrabold <?= $r['jenis'] === 'TOPUP' ? 'text-emerald-600' : 'text-rose-600' ?>">
                                <?= $r['jenis'] === 'TOPUP' ? '+' : '-' ?><?= formatRupiah($r['nominal']) ?>
                            </td>
                            <td class="px-5 py-3 font-bold text-slate-700"><?= formatRupiah($r['saldo_sesudah']) ?></td>
                            <td class="px-5 py-3 text-xs text-slate-500"><?= e($r['keterangan']) ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<script>
const lookupEl = document.getElementById('kantinLookupInput');
if (lookupEl) {
    lookupEl.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            e.preventDefault();
            lookupSiswa();
        }
    });
}

async function lookupSiswa() {
    const kode = document.getElementById('kantinLookupInput').value.trim();
    if (!kode) return;
    const res = await fetch(`api/ekantin_action.php?action=lookup&kode=${encodeURIComponent(kode)}`);
    const data = await res.json();
    if (!data.success) {
        showToast(data.message, 'error');
        return;
    }
    const s = data.person || data.siswa;
    document.getElementById('trxTipe').value = s.tipe || 'siswa';
    document.getElementById('trxSiswaId').value = s.id;
    document.getElementById('prevKelas').textContent = (s.tipe === 'guru' ? 'GURU • ' : 'MURID • ') + (s.sub_info || '-');
    document.getElementById('prevNisn').textContent = (s.tipe === 'guru' ? 'NIP: ' : 'NISN: ') + s.kode;
    document.getElementById('prevNama').textContent = s.nama;
    document.getElementById('prevSaldo').textContent = 'Rp ' + Number(s.saldo_ekantin).toLocaleString('id-ID');
    document.getElementById('siswaPreviewCard').classList.remove('hidden');
}

const formEk = document.getElementById('formEkantin');
if (formEk) {
    formEk.addEventListener('submit', async e => {
        e.preventDefault();
        if (!document.getElementById('trxSiswaId').value) {
            return showToast('Silakan tap kartu atau pilih siswa terlebih dahulu.', 'warning');
        }
        const res = await fetch('api/ekantin_action.php', { method: 'POST', body: new FormData(e.target) });
        const data = await res.json();
        if (data.success) {
            showToast(data.message, 'success');
            setTimeout(() => location.reload(), 800);
        } else {
            showToast(data.message, 'error');
        }
    });
}
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

