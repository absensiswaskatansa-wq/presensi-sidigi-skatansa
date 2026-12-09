<?php
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/functions.php';

$user = requireRole('admin');
$pdo = getDB();
ensureUsersExtendedRoles($pdo);
$settings = getSettings();
$flash = '';
$flashType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'create') {
        $uname = trim($_POST['username'] ?? '');
        $nama  = trim($_POST['nama_lengkap'] ?? '');
        $gelar = trim($_POST['gelar'] ?? '');
        $allowedRoles = ['admin', 'operator', 'petugas_kantin', 'bendahara', 'piket'];
        $role  = in_array($_POST['role'] ?? '', $allowedRoles, true) ? $_POST['role'] : 'operator';
        $pass  = trim($_POST['password'] ?? '');
        if ($uname !== '' && $nama !== '' && $pass !== '') {
            try {
                $pdo->prepare("INSERT INTO users (username, password_hash, nama_lengkap, gelar, role) VALUES (?, ?, ?, ?, ?)")
                    ->execute([$uname, password_hash($pass, PASSWORD_DEFAULT), $nama, $gelar, $role]);
                $flash = "User $uname berhasil ditambahkan.";
            } catch (PDOException $e) {
                $flash = "Username sudah digunakan.";
                $flashType = 'error';
            }
        }
    } elseif ($act === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id !== (int)$user['id']) {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            $flash = "User berhasil dihapus.";
        } else {
            $flash = "Tidak dapat menghapus akun yang sedang login.";
            $flashType = 'error';
        }
    }
}

$users = $pdo->query("SELECT id, username, nama_lengkap, gelar, role, is_active, last_login, created_at FROM users ORDER BY id ASC")->fetchAll();

$pageTitle = 'Manajemen User';
$activeMenu = 'pengaturan';
include __DIR__ . '/includes/header.php';
include __DIR__ . '/includes/navbar_admin.php';
?>

<main class="flex-1 max-w-7xl w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 space-y-6">
    <section class="bg-white rounded-2xl card-shadow p-6 border border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-extrabold text-[#2563EB]">Manajemen Akun Staf &amp; Pengelola</h1>
            <p class="text-xs text-slate-500 mt-1">Kelola hak akses Admin, Operator, Petugas Piket, Petugas Kantin, dan Bendahara Sekolah.</p>
        </div>
        <button type="button" onclick="openModal('modalAddUser')" class="px-5 py-2.5 rounded-full bg-blue-600 text-white text-sm font-bold hover:bg-blue-700 shadow-md">
            <i class="fa-solid fa-user-plus mr-1.5"></i>Tambah User
        </button>
    </section>

    <?php if ($flash): ?>
        <div class="px-4 py-3 rounded-2xl text-sm font-semibold <?= $flashType === 'success' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' ?>">
            <?= e($flash) ?>
        </div>
    <?php endif; ?>

    <section class="bg-white rounded-2xl card-shadow border border-slate-100 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-sm text-left">
                <thead class="bg-slate-50 text-[11px] uppercase text-slate-500 font-extrabold">
                    <tr>
                        <th class="px-5 py-3.5">Username</th>
                        <th class="px-5 py-3.5">Nama Lengkap &amp; Gelar</th>
                        <th class="px-5 py-3.5">Peran</th>
                        <th class="px-5 py-3.5">Login Terakhir</th>
                        <th class="px-5 py-3.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <?php foreach ($users as $u): ?>
                        <tr class="hover:bg-slate-50">
                            <td class="px-5 py-3.5 font-mono font-bold text-slate-700"><?= e($u['username']) ?></td>
                            <td class="px-5 py-3.5">
                                <div class="font-bold text-slate-800"><?= e($u['nama_lengkap']) ?></div>
                                <div class="text-xs text-slate-400"><?= e($u['gelar']) ?></div>
                            </td>
                            <td class="px-5 py-3.5">
                                <?php
                                $roleBadge = match ($u['role']) {
                                    'admin'          => 'bg-blue-100 text-blue-700',
                                    'petugas_kantin' => 'bg-emerald-100 text-emerald-700',
                                    'bendahara'      => 'bg-teal-100 text-teal-700',
                                    'piket'          => 'bg-amber-100 text-amber-700',
                                    default          => 'bg-purple-100 text-purple-700',
                                };
                                $roleLabel = match ($u['role']) {
                                    'admin'          => 'Admin',
                                    'petugas_kantin' => 'Petugas Kantin',
                                    'bendahara'      => 'Bendahara Sekolah',
                                    'piket'          => 'Petugas Piket',
                                    default          => 'Operator',
                                };
                                ?>
                                <span class="px-3 py-1 rounded-full text-xs font-extrabold uppercase <?= $roleBadge ?>">
                                    <?= e($roleLabel) ?>
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-slate-500"><?= $u['last_login'] ? e(date('d M Y H:i', strtotime($u['last_login']))) : 'Belum pernah' ?></td>
                            <td class="px-5 py-3.5 text-center">
                                <?php if ((int)$u['id'] !== (int)$user['id']): ?>
                                    <form method="POST" onsubmit="return confirm('Hapus user <?= e($u['username']) ?>?')" class="inline">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                                        <button type="submit" class="px-3 py-1.5 rounded-xl bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white text-xs font-bold transition">Hapus</button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-xs font-bold text-emerald-600">Sedang Aktif</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
</main>

<!-- Modal Add User -->
<div id="modalAddUser" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-md w-full overflow-hidden">
        <div class="px-6 py-4 bg-blue-600 text-white flex items-center justify-between">
            <h3 class="font-extrabold">Tambah User Admin / Operator</h3>
            <button type="button" onclick="closeModal('modalAddUser')"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form method="POST" class="p-6 space-y-4">
            <input type="hidden" name="action" value="create">
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Username *</label>
                <input type="text" name="username" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Nama Lengkap *</label>
                <input type="text" name="nama_lengkap" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Gelar</label>
                    <input type="text" name="gelar" placeholder="S.Pd., M.Pd." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-600 mb-1">Peran</label>
                    <select name="role" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm font-bold">
                        <option value="operator">Operator</option>
                        <option value="piket">Petugas Piket</option>
                        <option value="admin">Admin</option>
                        <option value="petugas_kantin">Petugas Kantin</option>
                        <option value="bendahara">Bendahara Sekolah</option>
                    </select>
                </div>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-600 mb-1">Password *</label>
                <input type="password" name="password" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 bg-slate-50 text-sm">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="closeModal('modalAddUser')" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-100">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold bg-blue-600 text-white">Simpan</button>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/includes/footer.php'; ?>

