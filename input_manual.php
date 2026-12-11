<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole(['admin', 'piket']);
$pdo = getDB();
$settings = getSettings();
$today = date('Y-m-d');
$flash = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'manual_presensi') {
        $tipe   = ($_POST['tipe'] ?? 'siswa') === 'guru' ? 'guru' : 'siswa';
        $refId  = (int)($_POST['ref_id'] ?? 0);
        $tgl    = $_POST['tanggal'] ?? $today;
        $status = in_array($_POST['status'] ?? '', ['HADIR', 'TELAT', 'IZIN', 'SAKIT', 'ALPHA'], true) ? $_POST['status'] : 'HADIR';

        $rawMasuk  = trim((string)($_POST['jam_masuk'] ?? ''));
        $rawPulang = trim((string)($_POST['jam_pulang'] ?? ''));
        $jamMasuk  = $rawMasuk !== '' ? (strlen($rawMasuk) === 5 ? $rawMasuk . ':00' : $rawMasuk) : null;
        $jamPulang = $rawPulang !== '' ? (strlen($rawPulang) === 5 ? $rawPulang . ':00' : $rawPulang) : null;
        $ket       = trim((string)($_POST['keterangan'] ?? '')) ?: 'Input manual oleh ' . ($user['nama_lengkap'] ?? 'Admin');

        if ($refId <= 0) {
            $flash = 'Silakan pilih siswa atau guru terlebih dahulu sebelum menyimpan.';
            $flashType = 'error';
        } else {
            $chk = $pdo->prepare("SELECT id, jam_masuk, jam_pulang FROM presensi WHERE tipe=? AND ref_id=? AND tanggal=? LIMIT 1");
            $chk->execute([$tipe, $refId, $tgl]);
            $ex = $chk->fetch();
            if ($ex) {
                $pdo->prepare("UPDATE presensi SET jam_masuk=?, jam_pulang=?, status=?, keterangan=?, metode_masuk='MANUAL' WHERE id=?")
                    ->execute([$jamMasuk, $jamPulang, $status, $ket, $ex['id']]);
            } else {
                $pdo->prepare("INSERT INTO presensi (tipe, ref_id, tanggal, jam_masuk, jam_pulang, metode_masuk, status, keterangan) VALUES (?, ?, ?, ?, ?, 'MANUAL', ?, ?)")
                    ->execute([$tipe, $refId, $tgl, $jamMasuk, $jamPulang, $status, $ket]);
            }

            $flash = "Presensi manual berhasil disimpan ($status).";

            // Kirim notifikasi WhatsApp otomatis seperti RFID khusus status HADIR & TELAT
            if (in_array($status, ['HADIR', 'TELAT'], true)) {
                $ctx = getAttendancePersonContext($pdo, $tipe, $refId);
                if ($ctx) {
                    $isPulang = ($ex && !empty($ex['jam_masuk']) && empty($ex['jam_pulang']) && $jamPulang !== null);
                    $jamNotif = $isPulang ? $jamPulang : ($jamMasuk ?: date('H:i:s'));
                    $notif = sendAttendanceWhatsAppNotification(
                        $settings,
                        $tipe,
                        $ctx['nama'],
                        $ctx['sub_info'],
                        $ctx['wa_phone'],
                        $ctx['wa_recipient'],
                        $status,
                        $tgl,
                        $jamNotif,
                        'MANUAL',
                        $isPulang
                    );
                    $wa = $notif['wa'] ?? [];
                    $waStatus = $wa['status'] ?? 'UNKNOWN';
                    if ($waStatus === 'SENT') {
                        $flash .= " Notifikasi WhatsApp terkirim ke {$ctx['wa_recipient']}.";
                    } elseif ($waStatus === 'PENDING') {
                        $flash .= " Notifikasi WhatsApp masuk antrean (" . ($wa['log'] ?? 'PENDING') . ").";
                        $flashType = 'warning';
                    } elseif ($waStatus === 'SKIPPED') {
                        $flash .= " Notifikasi WhatsApp dilewati (" . ($wa['reason'] ?? 'Nomor WA kosong') . ").";
                        $flashType = 'warning';
                    } else {
                        $flash .= " Pengiriman WhatsApp gagal (" . ($wa['log'] ?? $waStatus) . ").";
                        $flashType = 'warning';
                    }
                }
            }
        }
    } elseif ($act === 'approve_izin') {
        $izinId = (int)($_POST['izin_id'] ?? 0);
        $decision = ($_POST['decision'] ?? '') === 'DISETUJUI' ? 'DISETUJUI' : 'DITOLAK';
        $res = processIzinApproval($izinId, $decision, $user['nama_lengkap']);
        $flash = $res['message'];
        if (empty($res['success'])) {
            $flashType = 'error';
        }
    }
}

$siswaList = $pdo->query("SELECT s.id, s.nama_siswa, s.nisn, k.nama_kelas FROM siswa s LEFT JOIN kelas k ON k.id=s.kelas_id WHERE s.is_active=1 ORDER BY k.nama_kelas, s.nama_siswa")->fetchAll();
$guruList = $pdo->query("SELECT id, nama_guru, nip, jabatan FROM guru WHERE is_active=1 ORDER BY nama_guru")->fetchAll();

$izinPending = $pdo->query(
    "SELECT i.*, s.nama_siswa, s.nisn, k.nama_kelas
     FROM izin_online i
     LEFT JOIN siswa s ON i.tipe='siswa' AND s.id=i.ref_id
     LEFT JOIN kelas k ON k.id=s.kelas_id
     ORDER BY CASE i.status_approval WHEN 'PENDING' THEN 1 WHEN 'DISETUJUI' THEN 2 WHEN 'DITOLAK' THEN 3 ELSE 4 END, i.id DESC LIMIT 20"
)->fetchAll();

$pageTitle = 'Input Manual & Persetujuan Izin';
$activeMenu = ($user['role'] ?? '') === 'piket' ? 'input_manual' : 'dashboard';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100">
        <h1 class="text-2xl font-extrabold text-[#2563EB]">Input Presensi Manual &amp; Persetujuan Izin</h1>
        <p class="text-xs text-slate-500 mt-1">Catat kehadiran manual atau setujui pengajuan izin/sakit online dari siswa.</p>
    </section>

    <?php if ($flash):
        $flashCls = $flashType === 'error'
            ? 'bg-rose-50 text-rose-700 border-rose-200'
            : ($flashType === 'warning' ? 'bg-amber-50 text-amber-800 border-amber-200' : 'bg-emerald-50 text-emerald-700 border-emerald-200');
        $flashIcon = $flashType === 'error'
            ? 'fa-circle-xmark'
            : ($flashType === 'warning' ? 'fa-triangle-exclamation' : 'fa-circle-check');
    ?>
        <div class="px-4 py-3 rounded-2xl border text-sm font-semibold <?= $flashCls ?>">
            <i class="fa-solid <?= $flashIcon ?> mr-1.5"></i><?= e($flash) ?>
        </div>
    <?php endif; ?>

    <section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Form Input Manual -->
        <div class="lg:col-span-5 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Form Input Presensi Manual</h2>
            <form method="POST" id="manualPresensiForm" onsubmit="return validateManualForm()" class="space-y-4">
                <input type="hidden" name="action" value="manual_presensi">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Tipe Pengguna</label>
                    <select name="tipe" id="manualTipe" onchange="switchManualList()" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                        <option value="siswa">Siswa</option>
                        <option value="guru">Guru</option>
                    </select>
                </div>

                <div id="wrapSelectSiswa" class="relative">
                    <label for="searchSiswaInput" class="block text-xs font-bold text-slate-600 mb-1">Cari &amp; Pilih Siswa</label>
                    <input type="hidden" id="siswaRefId" name="ref_id" value="">
                    <div class="relative">
                        <i class="fa-solid fa-magnifying-glass text-slate-400 text-xs absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
                        <input type="text" id="searchSiswaInput" autocomplete="off"
                            placeholder="Ketik nama siswa, kelas, atau NISN..."
                            class="w-full pl-9 pr-9 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm focus:outline-none focus:bg-white focus:border-blue-500 transition">
                        <button type="button" id="clearSiswaBtn" onclick="clearSiswaSelection()" title="Hapus pilihan"
                            class="hidden absolute right-2.5 top-1/2 -translate-y-1/2 w-6 h-6 rounded-full text-slate-400 hover:text-slate-700 hover:bg-slate-200/70 flex items-center justify-center text-xs">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                    <div id="siswaSuggestions"
                        class="hidden absolute left-0 right-0 mt-1.5 bg-white rounded-xl border border-slate-200 shadow-xl max-h-64 overflow-y-auto custom-scrollbar z-30 divide-y divide-slate-100">
                    </div>
                    <p id="selectedSiswaBadge" class="hidden mt-1.5 text-[11px] font-semibold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-2.5 py-1">
                        <i class="fa-solid fa-user-check mr-1"></i><span id="selectedSiswaText"></span>
                    </p>
                    <p id="siswaSearchError" class="hidden mt-1.5 text-[11px] font-semibold text-rose-600">
                        <i class="fa-solid fa-circle-exclamation mr-1"></i>Silakan pilih siswa dari daftar rekomendasi yang muncul.
                    </p>
                </div>

                <div id="wrapSelectGuru" class="hidden">
                    <label class="block text-xs font-bold text-slate-600 mb-1">Pilih Guru</label>
                    <select id="selectGuruRef" disabled class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                        <?php foreach ($guruList as $g): ?>
                            <option value="<?= (int)$g['id'] ?>"><?= e($g['nama_guru']) ?> (<?= e($g['nip']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Tanggal</label>
                        <input type="date" name="tanggal" value="<?= e($today) ?>" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Status</label>
                        <select name="status" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                            <option value="HADIR">HADIR</option>
                            <option value="TELAT">TELAT</option>
                            <option value="IZIN">IZIN</option>
                            <option value="SAKIT">SAKIT</option>
                            <option value="ALPHA">ALPHA</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jam Masuk (Opsional)</label>
                        <input type="time" name="jam_masuk" value="06:55" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-600 mb-1">Jam Pulang (Opsional)</label>
                        <input type="time" name="jam_pulang" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Keterangan</label>
                    <input type="text" name="keterangan" placeholder="Catatan presensi..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>

                <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200/70 text-[11px] text-emerald-800 font-semibold flex items-start gap-2">
                    <i class="fa-brands fa-whatsapp text-emerald-600 text-sm mt-0.5 shrink-0"></i>
                    <span>Notifikasi WhatsApp otomatis dikirim seperti presensi RFID khusus untuk status <strong>HADIR</strong> dan <strong>TELAT</strong>.</span>
                </div>

                <button type="submit" class="w-full py-3 rounded-xl bg-blue-600 hover:bg-blue-700 text-white font-bold text-sm shadow-md">
                    Simpan Presensi Manual
                </button>
            </form>
        </div>

        <!-- Daftar Pengajuan Izin Online -->
        <div id="approval-izin" class="lg:col-span-7 bg-white rounded-2xl card-shadow p-6 border border-slate-100">
            <h2 class="text-base font-extrabold text-slate-800 mb-4">Daftar Pengajuan Izin / Sakit Online (Approval Admin)</h2>
            <div class="space-y-3 max-h-[520px] overflow-y-auto custom-scrollbar">
                <?php if (empty($izinPending)): ?>
                    <p class="text-xs text-slate-400 text-center py-8">Belum ada pengajuan izin online.</p>
                <?php else: foreach ($izinPending as $iz):
                    $stB = $iz['status_approval'] === 'DISETUJUI' ? 'bg-emerald-100 text-emerald-700' : ($iz['status_approval'] === 'DITOLAK' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-700');
                ?>
                    <div class="p-4 rounded-2xl bg-slate-50 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex items-center gap-2 flex-wrap">
                                <span class="font-bold text-slate-800 text-sm"><?= e($iz['nama_siswa'] ?? 'User') ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-700"><?= e($iz['nama_kelas'] ?? '-') ?></span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $stB ?>"><?= e($iz['status_approval']) ?></span>
                            </div>
                            <div class="text-xs font-semibold text-slate-600">
                                <?= e($iz['jenis']) ?> &bull; <?= e($iz['tanggal_mulai']) ?> s/d <?= e($iz['tanggal_selesai']) ?>
                            </div>
                            <p class="text-xs text-slate-500"><?= e($iz['alasan']) ?></p>
                            <?= renderIzinLampiranButton($iz['lampiran'] ?? null, ($iz['nama_siswa'] ?? 'Siswa') . ' - ' . $iz['jenis']) ?>
                        </div>

                        <?php if ($iz['status_approval'] === 'PENDING'): ?>
                            <div class="flex items-center gap-2 shrink-0">
                                <form method="POST">
                                    <input type="hidden" name="action" value="approve_izin">
                                    <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                    <input type="hidden" name="decision" value="DISETUJUI">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-emerald-600 text-white text-xs font-bold hover:bg-emerald-700">Setujui</button>
                                </form>
                                <form method="POST">
                                    <input type="hidden" name="action" value="approve_izin">
                                    <input type="hidden" name="izin_id" value="<?= (int)$iz['id'] ?>">
                                    <input type="hidden" name="decision" value="DITOLAK">
                                    <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-600 text-white text-xs font-bold hover:bg-rose-700">Tolak</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; endif; ?>
            </div>
        </div>
    </section>
</main>

<script>
const siswaData = <?= json_encode(array_map(static fn($s) => [
    'id'    => (int)$s['id'],
    'nama'  => (string)$s['nama_siswa'],
    'kelas' => (string)($s['nama_kelas'] ?? '-'),
    'nisn'  => (string)($s['nisn'] ?? ''),
], $siswaList), JSON_UNESCAPED_UNICODE) ?>;

let filteredSiswa = [];
let activeSiswaIdx = -1;

function escHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

function highlightMatch(text, tokens) {
    let safe = escHtml(text);
    const cleanTokens = tokens.filter(t => t.length > 0);
    if (!cleanTokens.length) return safe;
    const escaped = cleanTokens.map(t => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'));
    const re = new RegExp('(' + escaped.join('|') + ')', 'gi');
    return safe.replace(re, '<mark class="bg-amber-200/80 text-slate-900 rounded px-0.5 font-extrabold">$1</mark>');
}

function renderSiswaSuggestions(query) {
    const box = document.getElementById('siswaSuggestions');
    const q = (query || '').trim().toLowerCase();
    const tokens = q === '' ? [] : q.split(/\s+/).filter(Boolean);

    filteredSiswa = siswaData.filter(s => {
        if (!tokens.length) return true;
        const hay = `${s.nama} ${s.kelas} ${s.nisn}`.toLowerCase();
        return tokens.every(tok => hay.includes(tok));
    });

    const maxItems = 15;
    const shown = filteredSiswa.slice(0, maxItems);
    if (activeSiswaIdx >= shown.length) activeSiswaIdx = shown.length > 0 ? 0 : -1;

    if (shown.length === 0) {
        box.innerHTML = `<div class="px-3.5 py-3 text-xs text-slate-400 text-center">Tidak ada siswa yang cocok dengan "${escHtml(query)}".</div>`;
        box.classList.remove('hidden');
        return;
    }

    let html = shown.map((s, idx) => {
        const isActive = idx === activeSiswaIdx;
        return `
            <button type="button" data-idx="${idx}"
                onmousedown="event.preventDefault(); selectSiswaItem(${s.id})"
                class="w-full text-left px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs transition ${isActive ? 'bg-blue-50 text-blue-800' : 'hover:bg-slate-50 text-slate-700'}">
                <div class="min-w-0">
                    <div class="font-bold truncate">${highlightMatch(s.nama, tokens)}</div>
                    <div class="text-[11px] text-slate-500">NISN: ${highlightMatch(s.nisn, tokens)}</div>
                </div>
                <span class="px-2 py-0.5 rounded-md bg-blue-100 text-blue-700 font-bold text-[10px] shrink-0">${highlightMatch(s.kelas, tokens)}</span>
            </button>
        `;
    }).join('');

    if (filteredSiswa.length > maxItems) {
        html += `<div class="px-3.5 py-2 text-[11px] text-slate-400 bg-slate-50 text-center">Menampilkan ${maxItems} dari ${filteredSiswa.length} siswa — ketik lebih spesifik</div>`;
    }

    box.innerHTML = html;
    box.classList.remove('hidden');
}

function selectSiswaItem(id) {
    const item = siswaData.find(s => s.id === Number(id));
    if (!item) return;

    document.getElementById('siswaRefId').value = String(item.id);
    document.getElementById('searchSiswaInput').value = `[${item.kelas}] ${item.nama} (${item.nisn})`;
    document.getElementById('selectedSiswaText').textContent = `Terpilih: ${item.nama} • ${item.kelas} • ${item.nisn}`;
    document.getElementById('selectedSiswaBadge').classList.remove('hidden');
    document.getElementById('clearSiswaBtn').classList.remove('hidden');
    document.getElementById('siswaSearchError').classList.add('hidden');
    document.getElementById('siswaSuggestions').classList.add('hidden');
    activeSiswaIdx = -1;
}

function clearSiswaSelection() {
    document.getElementById('siswaRefId').value = '';
    const inp = document.getElementById('searchSiswaInput');
    inp.value = '';
    document.getElementById('selectedSiswaBadge').classList.add('hidden');
    document.getElementById('clearSiswaBtn').classList.add('hidden');
    activeSiswaIdx = -1;
    inp.focus();
    renderSiswaSuggestions('');
}

function switchManualList() {
    const t = document.getElementById('manualTipe').value;
    const ws = document.getElementById('wrapSelectSiswa');
    const wg = document.getElementById('wrapSelectGuru');
    const ss = document.getElementById('siswaRefId');
    const sg = document.getElementById('selectGuruRef');

    if (t === 'guru') {
        ws.classList.add('hidden');
        wg.classList.remove('hidden');
        ss.disabled = true; ss.removeAttribute('name');
        sg.disabled = false; sg.setAttribute('name', 'ref_id');
    } else {
        wg.classList.add('hidden');
        ws.classList.remove('hidden');
        sg.disabled = true; sg.removeAttribute('name');
        ss.disabled = false; ss.setAttribute('name', 'ref_id');
    }
}

function validateManualForm() {
    if (document.getElementById('manualTipe').value === 'siswa') {
        const refId = document.getElementById('siswaRefId').value;
        if (!refId) {
            document.getElementById('siswaSearchError').classList.remove('hidden');
            const inp = document.getElementById('searchSiswaInput');
            inp.focus();
            renderSiswaSuggestions(inp.value);
            return false;
        }
    }
    return true;
}

document.addEventListener('DOMContentLoaded', function() {
    const inp = document.getElementById('searchSiswaInput');
    const box = document.getElementById('siswaSuggestions');
    const wrap = document.getElementById('wrapSelectSiswa');
    if (!inp || !box || !wrap) return;

    inp.addEventListener('focus', function() {
        if (!document.getElementById('siswaRefId').value) {
            renderSiswaSuggestions(inp.value);
        } else {
            renderSiswaSuggestions('');
        }
    });

    inp.addEventListener('input', function() {
        document.getElementById('siswaRefId').value = '';
        document.getElementById('selectedSiswaBadge').classList.add('hidden');
        document.getElementById('siswaSearchError').classList.add('hidden');
        document.getElementById('clearSiswaBtn').classList.toggle('hidden', inp.value.length === 0);
        activeSiswaIdx = 0;
        renderSiswaSuggestions(inp.value);
    });

    inp.addEventListener('keydown', function(e) {
        const maxShown = Math.min(filteredSiswa.length, 15);
        if (box.classList.contains('hidden') && (e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
            renderSiswaSuggestions(inp.value);
            return;
        }
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (maxShown > 0) {
                activeSiswaIdx = (activeSiswaIdx + 1) % maxShown;
                renderSiswaSuggestions(inp.value);
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (maxShown > 0) {
                activeSiswaIdx = (activeSiswaIdx - 1 + maxShown) % maxShown;
                renderSiswaSuggestions(inp.value);
            }
        } else if (e.key === 'Enter' && !box.classList.contains('hidden')) {
            if (activeSiswaIdx >= 0 && filteredSiswa[activeSiswaIdx]) {
                e.preventDefault();
                selectSiswaItem(filteredSiswa[activeSiswaIdx].id);
            }
        } else if (e.key === 'Escape') {
            box.classList.add('hidden');
        }
    });

    document.addEventListener('click', function(e) {
        if (!wrap.contains(e.target)) {
            box.classList.add('hidden');
        }
    });
});
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

