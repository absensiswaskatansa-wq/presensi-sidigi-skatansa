<?php
$activeMenu = $activeMenu ?? 'dashboard';
$settings = $settings ?? getSettings();

function navClass(string $key, string $activeMenu): string
{
    if ($key === $activeMenu) {
        return 'inline-flex items-center gap-2 px-3 py-4 text-sm font-bold text-blue-600 border-b-4 border-amber-400 transition-colors';
    }
    return 'inline-flex items-center gap-2 px-3 py-4 text-sm font-semibold text-slate-600 hover:text-blue-600 border-b-4 border-transparent hover:border-amber-300/60 transition-colors';
}
?>
<nav class="no-print bg-white border-b border-slate-200/80 sticky top-0 z-40 shadow-sm">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16">
            <!-- Kiri: Logo & Nama Sekolah -->
            <?php $logoUrl = getSchoolLogoUrl($settings); ?>
            <a href="dashboard_admin.php" class="flex items-center gap-3 group">
                <?php if ($logoUrl): ?>
                    <div class="w-10 h-10 rounded-xl bg-white border border-slate-200 flex items-center justify-center overflow-hidden shadow-sm group-hover:scale-105 transition-transform">
                        <img src="<?= e($logoUrl) ?>" alt="Logo" class="w-full h-full object-contain p-0.5">
                    </div>
                <?php else: ?>
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-600 to-indigo-700 text-white flex items-center justify-center shadow-md shadow-blue-500/25 group-hover:scale-105 transition-transform">
                        <i class="fa-solid fa-graduation-cap text-lg"></i>
                    </div>
                <?php endif; ?>
                <div>
                    <div class="text-base font-extrabold tracking-tight text-slate-800 leading-tight uppercase">
                        <?= e($settings['nama_sekolah']) ?>
                    </div>
                    <div class="text-[11px] font-medium text-blue-600 tracking-wide">
                        Smart Attendance System
                    </div>
                </div>
            </a>

            <!-- Kanan: Menu Navigasi Horizontal -->
            <div class="hidden lg:flex items-center gap-1">
                <a href="dashboard_admin.php" class="<?= navClass('dashboard', $activeMenu) ?>">
                    <i class="fa-solid fa-house-chimney text-xs"></i>
                    <span>Dashboard</span>
                </a>

                <a href="siswa.php" class="<?= navClass('siswa', $activeMenu) ?>">
                    <i class="fa-solid fa-user-graduate text-xs"></i>
                    <span>Siswa</span>
                </a>

                <a href="guru.php" class="<?= navClass('guru', $activeMenu) ?>">
                    <i class="fa-solid fa-chalkboard-user text-xs"></i>
                    <span>Guru</span>
                </a>

                <!-- E-Kantin Dropdown -->
                <div class="relative group" id="ekantinDropdownWrapper">
                    <button type="button" onclick="toggleEkantinMenu()"
                        class="<?= navClass('ekantin', $activeMenu) ?> focus:outline-none">
                        <i class="fa-solid fa-store text-xs"></i>
                        <span>E-Kantin</span>
                        <i class="fa-solid fa-chevron-down text-[10px] ml-0.5"></i>
                    </button>
                    <div id="ekantinDropdownMenu"
                        class="hidden group-hover:block absolute right-0 top-full mt-0 w-56 bg-white rounded-2xl shadow-xl border border-slate-100 py-2 z-50">
                        <a href="ekantin.php?tab=pos" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition">
                            <span class="w-8 h-8 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center">
                                <i class="fa-solid fa-cash-register text-xs"></i>
                            </span>
                            <div>
                                <div class="font-semibold">POS Kasir Kantin</div>
                                <div class="text-[11px] text-slate-400">Bayar tap RFID / NISN</div>
                            </div>
                        </a>
                        <?php if (($user['role'] ?? '') === 'admin'): ?>
                            <a href="ekantin.php?tab=topup" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition">
                                <span class="w-8 h-8 rounded-lg bg-blue-100 text-blue-600 flex items-center justify-center">
                                    <i class="fa-solid fa-wallet text-xs"></i>
                                </span>
                                <div>
                                    <div class="font-semibold">Top-Up Saldo</div>
                                    <div class="text-[11px] text-slate-400">Isi saldo E-Kantin siswa</div>
                                </div>
                            </a>
                        <?php endif; ?>
                        <a href="ekantin.php?tab=riwayat" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition">
                            <span class="w-8 h-8 rounded-lg bg-amber-100 text-amber-600 flex items-center justify-center">
                                <i class="fa-solid fa-clock-rotate-left text-xs"></i>
                            </span>
                            <div>
                                <div class="font-semibold">Riwayat Transaksi</div>
                                <div class="text-[11px] text-slate-400">Mutasi saldo kantin</div>
                            </div>
                        </a>
                        <a href="dashboard_bendahara.php" class="flex items-center gap-3 px-4 py-2.5 text-sm text-slate-700 hover:bg-blue-50 hover:text-blue-600 transition border-t border-slate-100">
                            <span class="w-8 h-8 rounded-lg bg-teal-100 text-teal-600 flex items-center justify-center">
                                <i class="fa-solid fa-coins text-xs"></i>
                            </span>
                            <div>
                                <div class="font-semibold">Keuangan Bendahara</div>
                                <div class="text-[11px] text-slate-400">Rekap arus kas kantin</div>
                            </div>
                        </a>
                    </div>
                </div>

                <a href="laporan.php" class="<?= navClass('laporan', $activeMenu) ?>">
                    <i class="fa-solid fa-file-lines text-xs"></i>
                    <span>Laporan</span>
                </a>

                <a href="pengaturan.php" class="<?= navClass('pengaturan', $activeMenu) ?>">
                    <i class="fa-solid fa-gear text-xs"></i>
                    <span>Pengaturan</span>
                </a>

                <a href="logout.php" onclick="return confirm('Yakin ingin keluar dari sesi ini?')"
                    class="inline-flex items-center gap-2 ml-2 px-3.5 py-2 rounded-xl text-sm font-semibold text-rose-600 bg-rose-50 hover:bg-rose-100 transition-colors">
                    <i class="fa-solid fa-right-from-bracket text-xs"></i>
                    <span>Keluar</span>
                </a>
            </div>

            <!-- Mobile Hamburger -->
            <button type="button" onclick="document.getElementById('mobileAdminNav').classList.toggle('hidden')"
                class="lg:hidden p-2 rounded-xl text-slate-600 hover:bg-slate-100">
                <i class="fa-solid fa-bars text-lg"></i>
            </button>
        </div>

        <!-- Mobile Menu -->
        <div id="mobileAdminNav" class="hidden lg:hidden pb-4 border-t border-slate-100 pt-2 space-y-1">
            <a href="dashboard_admin.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'dashboard' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">Dashboard</a>
            <a href="siswa.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'siswa' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">Siswa</a>
            <a href="guru.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'guru' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">Guru</a>
            <a href="ekantin.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'ekantin' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">E-Kantin</a>
            <a href="laporan.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'laporan' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">Laporan</a>
            <a href="pengaturan.php" class="block px-3 py-2 rounded-xl text-sm font-semibold <?= $activeMenu === 'pengaturan' ? 'bg-blue-50 text-blue-600' : 'text-slate-600' ?>">Pengaturan</a>
            <a href="logout.php" class="block px-3 py-2 rounded-xl text-sm font-semibold text-rose-600 bg-rose-50">Keluar</a>
        </div>
    </div>
</nav>
<script>
function toggleEkantinMenu() {
    const m = document.getElementById('ekantinDropdownMenu');
    if (m) m.classList.toggle('hidden');
}
</script>

