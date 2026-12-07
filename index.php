<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

if (isLoggedIn()) {
    redirectByRole();
}

$pdo = getDB();
ensureUsersExtendedRoles($pdo);
ensureSeedPasswordsHashed($pdo);
$settings = getSettings();

$errorMsg = '';
$selectedRole = $_POST['role_tab'] ?? ($_GET['role'] ?? 'admin');
if (!in_array($selectedRole, ['admin', 'guru', 'siswa'], true)) {
    $selectedRole = 'admin';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = $_POST['identifier'] ?? '';
    $password   = $_POST['password'] ?? '';
    $result = authenticateUser($selectedRole, $identifier, $password);
    if ($result['success']) {
        header('Location: ' . $result['redirect']);
        exit;
    }
    $errorMsg = $result['message'];
}

$pageTitle = 'Login Portal';
include __DIR__ . '/includes/header.php';
?>

<div class="min-h-screen flex items-center justify-center p-4 sm:p-6 bg-[#F4F7FE]">
    <div class="w-full max-w-md">
        <!-- Centered Login Card -->
        <div class="bg-white rounded-3xl shadow-2xl shadow-blue-900/10 overflow-hidden border border-slate-100">
            <!-- Header Gradasi Biru (#2563EB) -->
            <div class="bg-gradient-to-br from-[#2563EB] via-blue-600 to-indigo-700 px-8 pt-8 pb-7 text-white relative overflow-hidden">
                <div class="absolute -right-8 -top-8 w-36 h-36 bg-white/10 rounded-full blur-sm"></div>
                <div class="absolute -left-6 -bottom-10 w-28 h-28 bg-amber-400/20 rounded-full blur-sm"></div>

                <?php $logoUrl = getSchoolLogoUrl($settings); ?>
                <div class="relative z-10 flex items-center gap-3.5">
                    <?php if ($logoUrl): ?>
                        <div class="w-12 h-12 rounded-2xl bg-white border border-white/40 flex items-center justify-center overflow-hidden shadow-lg p-1">
                            <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain">
                        </div>
                    <?php else: ?>
                        <div class="w-12 h-12 rounded-2xl bg-white/15 backdrop-blur-md border border-white/25 flex items-center justify-center shadow-lg">
                            <i class="fa-solid fa-fingerprint text-2xl text-amber-300"></i>
                        </div>
                    <?php endif; ?>
                    <div>
                        <h1 class="text-xl font-extrabold tracking-tight uppercase"><?= e($settings['nama_sekolah']) ?></h1>
                        <p class="text-xs text-blue-100 font-medium">Sistem Presensi Digital &amp; E-Kantin</p>
                    </div>
                </div>

                <div class="relative z-10 mt-5 flex items-center justify-between text-xs text-blue-100/90 bg-white/10 rounded-xl px-3.5 py-2 border border-white/15">
                    <span><i class="fa-regular fa-calendar mr-1.5"></i><span class="live-date-normal"><?= e(formatTanggalIndo()) ?></span></span>
                    <span class="font-mono font-bold text-white live-clock"><?= date('H.i.s') ?></span>
                </div>
            </div>

            <!-- Role Tabs -->
            <div class="px-6 pt-6">
                <div class="grid grid-cols-3 gap-1.5 bg-slate-100 p-1.5 rounded-2xl" role="tablist">
                    <button type="button" onclick="selectRoleTab('admin')" id="tab-admin"
                        class="role-tab py-2.5 px-2 rounded-xl text-xs font-bold transition-all flex flex-col items-center gap-1">
                        <i class="fa-solid fa-user-shield text-sm"></i>
                        <span>Admin / Staf</span>
                    </button>
                    <button type="button" onclick="selectRoleTab('guru')" id="tab-guru"
                        class="role-tab py-2.5 px-2 rounded-xl text-xs font-bold transition-all flex flex-col items-center gap-1">
                        <i class="fa-solid fa-chalkboard-user text-sm"></i>
                        <span>Guru</span>
                    </button>
                    <button type="button" onclick="selectRoleTab('siswa')" id="tab-siswa"
                        class="role-tab py-2.5 px-2 rounded-xl text-xs font-bold transition-all flex flex-col items-center gap-1">
                        <i class="fa-solid fa-user-graduate text-sm"></i>
                        <span>Siswa / Ortu</span>
                    </button>
                </div>
            </div>

            <!-- Form Login -->
            <form method="POST" action="index.php" class="p-6 sm:p-8 pt-5 space-y-5">
                <input type="hidden" name="role_tab" id="role_tab" value="<?= e($selectedRole) ?>">

                <?php if ($errorMsg !== ''): ?>
                    <div class="bg-rose-50 border border-rose-200 text-rose-700 px-4 py-3 rounded-2xl text-xs font-semibold flex items-center gap-2.5">
                        <i class="fa-solid fa-circle-exclamation text-rose-500 text-base"></i>
                        <span><?= e($errorMsg) ?></span>
                    </div>
                <?php endif; ?>

                <?php if (isset($_GET['auth']) && $_GET['auth'] === 'required'): ?>
                    <div class="bg-amber-50 border border-amber-200 text-amber-800 px-4 py-3 rounded-2xl text-xs font-semibold flex items-center gap-2.5">
                        <i class="fa-solid fa-lock text-amber-500 text-base"></i>
                        <span>Silakan login terlebih dahulu untuk mengakses halaman tersebut.</span>
                    </div>
                <?php endif; ?>

                <div>
                    <label for="identifier" id="identifierLabel" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                        Username
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400">
                            <i id="identifierIcon" class="fa-solid fa-user"></i>
                        </span>
                        <input type="text" name="identifier" id="identifier" required autocomplete="username"
                            value="<?= e($_POST['identifier'] ?? '') ?>"
                            placeholder="Masukkan Username"
                            class="w-full pl-11 pr-4 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-600 focus:bg-white transition">
                    </div>
                </div>

                <div>
                    <label for="password" class="block text-xs font-bold uppercase tracking-wider text-slate-500 mb-2">
                        Password
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-4 flex items-center text-slate-400">
                            <i class="fa-solid fa-key"></i>
                        </span>
                        <input type="password" name="password" id="password" required autocomplete="current-password"
                            placeholder="••••••••"
                            class="w-full pl-11 pr-11 py-3 bg-slate-50 border border-slate-200 rounded-2xl text-sm font-medium text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500/30 focus:border-blue-600 focus:bg-white transition">
                        <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-0 pr-4 flex items-center text-slate-400 hover:text-slate-600">
                            <i id="eyeIcon" class="fa-regular fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit"
                    class="w-full py-3.5 px-6 rounded-2xl bg-gradient-to-r from-[#2563EB] to-indigo-600 hover:from-blue-700 hover:to-indigo-700 text-white font-bold text-sm shadow-lg shadow-blue-600/30 transition-all transform active:scale-[0.99] flex items-center justify-center gap-2">
                    <span>Masuk ke Dashboard</span>
                    <i class="fa-solid fa-arrow-right"></i>
                </button>

                <!-- Info Akun Uji Coba -->
                <div class="pt-3 border-t border-slate-100">
                    <button type="button" onclick="document.getElementById('demoBox').classList.toggle('hidden')"
                        class="w-full text-center text-xs font-semibold text-blue-600 hover:text-blue-700">
                        <i class="fa-solid fa-circle-info mr-1"></i>Lihat Akun Demo (Klik untuk isi cepat)
                    </button>
                    <div id="demoBox" class="hidden mt-3 grid grid-cols-1 gap-2 text-[11px] bg-slate-50 p-3 rounded-2xl border border-slate-200/70">
                        <button type="button" onclick="fillDemo('admin','admin','admin123')" class="text-left px-2.5 py-1.5 rounded-xl hover:bg-white transition flex justify-between items-center">
                            <span><strong class="text-blue-700">Admin:</strong> admin / admin123</span>
                            <span class="text-blue-500 font-semibold">Isi</span>
                        </button>
                        <button type="button" onclick="fillDemo('admin','kantin','kantin123')" class="text-left px-2.5 py-1.5 rounded-xl hover:bg-white transition flex justify-between items-center">
                            <span><strong class="text-teal-700">Petugas Kantin:</strong> kantin / kantin123</span>
                            <span class="text-teal-500 font-semibold">Isi</span>
                        </button>
                        <button type="button" onclick="fillDemo('admin','bendahara','bendahara123')" class="text-left px-2.5 py-1.5 rounded-xl hover:bg-white transition flex justify-between items-center">
                            <span><strong class="text-amber-700">Bendahara Sekolah:</strong> bendahara / bendahara123</span>
                            <span class="text-amber-500 font-semibold">Isi</span>
                        </button>
                        <button type="button" onclick="fillDemo('guru','TB-2026-0001','guru123')" class="text-left px-2.5 py-1.5 rounded-xl hover:bg-white transition flex justify-between items-center">
                            <span><strong class="text-emerald-700">Guru:</strong> TB-2026-0001 / guru123</span>
                            <span class="text-emerald-500 font-semibold">Isi</span>
                        </button>
                        <button type="button" onclick="fillDemo('siswa','0081234501','siswa123')" class="text-left px-2.5 py-1.5 rounded-xl hover:bg-white transition flex justify-between items-center">
                            <span><strong class="text-purple-700">Siswa/Ortu:</strong> 0081234501 / siswa123</span>
                            <span class="text-purple-500 font-semibold">Isi</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <p class="text-center text-xs text-slate-400 mt-5">
            &copy; <?= date('Y') ?> <?= e($settings['nama_sekolah']) ?> &bull; RFID, QR Code &amp; Face Recognition
        </p>
    </div>
</div>

<script>
const roleConfig = {
    admin: {
        label: 'Username',
        placeholder: 'Masukkan Username Admin / Operator',
        icon: 'fa-user-shield'
    },
    guru: {
        label: 'NIP (Nomor Induk Pegawai)',
        placeholder: 'Contoh: TB-2026-0001',
        icon: 'fa-id-badge'
    },
    siswa: {
        label: 'NISN (Nomor Induk Siswa Nasional)',
        placeholder: 'Contoh: 0081234501',
        icon: 'fa-graduation-cap'
    }
};

function selectRoleTab(role) {
    document.getElementById('role_tab').value = role;
    const cfg = roleConfig[role] || roleConfig.admin;

    document.getElementById('identifierLabel').textContent = cfg.label;
    document.getElementById('identifier').placeholder = cfg.placeholder;
    document.getElementById('identifierIcon').className = 'fa-solid ' + cfg.icon;

    document.querySelectorAll('.role-tab').forEach(btn => {
        btn.classList.remove('bg-white', 'text-blue-600', 'shadow-sm');
        btn.classList.add('text-slate-500', 'hover:text-slate-700');
    });

    const activeBtn = document.getElementById('tab-' + role);
    if (activeBtn) {
        activeBtn.classList.add('bg-white', 'text-blue-600', 'shadow-sm');
        activeBtn.classList.remove('text-slate-500', 'hover:text-slate-700');
    }
}

function togglePassword() {
    const inp = document.getElementById('password');
    const icon = document.getElementById('eyeIcon');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'fa-regular fa-eye-slash';
    } else {
        inp.type = 'password';
        icon.className = 'fa-regular fa-eye';
    }
}

function fillDemo(role, idVal, passVal) {
    selectRoleTab(role);
    document.getElementById('identifier').value = idVal;
    document.getElementById('password').value = passVal;
}

selectRoleTab(<?= json_encode($selectedRole) ?>);
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

