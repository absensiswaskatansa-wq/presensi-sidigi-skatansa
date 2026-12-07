<!-- Global Image Lightbox Modal (untuk melihat lampiran foto izin/surat dokter) -->
<div id="globalImageLightbox" onclick="if(event.target===this) closeModal('globalImageLightbox')"
    class="no-print hidden fixed inset-0 z-50 bg-slate-900/75 backdrop-blur-sm items-center justify-center p-4">
    <div class="bg-white rounded-3xl shadow-2xl max-w-xl w-full overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-800 text-white flex items-center justify-between">
            <h3 id="lightboxCaption" class="font-bold text-sm truncate">Lampiran Foto</h3>
            <button type="button" onclick="closeModal('globalImageLightbox')" class="text-white/80 hover:text-white"><i class="fa-solid fa-xmark text-lg"></i></button>
        </div>
        <div class="p-4 bg-slate-100 flex items-center justify-center max-h-[75vh] overflow-auto">
            <img id="lightboxImg" src="" alt="Lampiran" class="max-h-[68vh] rounded-xl shadow object-contain">
        </div>
    </div>
</div>

<!-- Toast Container -->
<div id="toastContainer" class="no-print fixed bottom-5 right-5 z-50 flex flex-col gap-2 max-w-sm w-full pointer-events-none"></div>

<script>
function openImageLightbox(src, caption = 'Lampiran Foto') {
    const img = document.getElementById('lightboxImg');
    const cap = document.getElementById('lightboxCaption');
    if (img) img.src = src;
    if (cap) cap.textContent = caption;
    openModal('globalImageLightbox');
}
// Jam Digital Real-Time Indonesia (Format HH.MM.SS)
(function initLiveClock() {
    const hari = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    const bulan = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    function pad(n) {
        return n < 10 ? '0' + n : '' + n;
    }

    function updateClocks() {
        const now = new Date();
        const timeDot = `${pad(now.getHours())}.${pad(now.getMinutes())}.${pad(now.getSeconds())}`;
        const dateUpper = `${hari[now.getDay()].toUpperCase()}, ${pad(now.getDate())} ${bulan[now.getMonth()].toUpperCase()} ${now.getFullYear()}`;
        const dateNormal = `${hari[now.getDay()]}, ${pad(now.getDate())} ${bulan[now.getMonth()]} ${now.getFullYear()}`;

        document.querySelectorAll('.live-clock').forEach(el => { el.textContent = timeDot; });
        document.querySelectorAll('.live-date-upper').forEach(el => { el.textContent = dateUpper; });
        document.querySelectorAll('.live-date-normal').forEach(el => { el.textContent = dateNormal; });
    }

    updateClocks();
    setInterval(updateClocks, 1000);
})();

function showToast(message, type = 'success') {
    const container = document.getElementById('toastContainer');
    if (!container) return;

    const palette = {
        success: 'bg-emerald-600 text-white',
        error:   'bg-rose-600 text-white',
        warning: 'bg-amber-500 text-white',
        info:    'bg-blue-600 text-white'
    };
    const icons = {
        success: 'fa-circle-check',
        error:   'fa-circle-xmark',
        warning: 'fa-triangle-exclamation',
        info:    'fa-circle-info'
    };

    const toast = document.createElement('div');
    toast.className = `pointer-events-auto flex items-center gap-3 px-4 py-3 rounded-2xl shadow-xl text-sm font-semibold transform transition-all duration-300 translate-y-2 opacity-0 ${palette[type] || palette.info}`;
    toast.innerHTML = `<i class="fa-solid ${icons[type] || icons.info} text-base"></i><span class="flex-1">${escapeHtml(message)}</span>`;
    container.appendChild(toast);

    requestAnimationFrame(() => {
        toast.classList.remove('translate-y-2', 'opacity-0');
    });

    setTimeout(() => {
        toast.classList.add('opacity-0', 'translate-y-2');
        setTimeout(() => toast.remove(), 300);
    }, 3500);
}

function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, s => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[s]));
}

function openModal(id) {
    const el = document.getElementById(id);
    if (el) {
        el.classList.remove('hidden');
        el.classList.add('flex');
    }
}

function closeModal(id) {
    const el = document.getElementById(id);
    if (el) {
        el.classList.add('hidden');
        el.classList.remove('flex');
    }
}

let activeCustomAudio = null;
function playCustomAttendanceSound(sound, ok = true) {
    // Mainkan nada beep singkat sebagai fallback / mode beep
    const playTone = (freq, dur, type = 'sine') => {
        try {
            const ctx = new (window.AudioContext || window.webkitAudioContext)();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = type;
            osc.frequency.setValueAtTime(freq, ctx.currentTime);
            gain.gain.setValueAtTime(0.08, ctx.currentTime);
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.start();
            osc.stop(ctx.currentTime + dur);
        } catch (e) {}
    };

    if (!sound) {
        playTone(ok ? 920 : 240, ok ? 0.14 : 0.3, ok ? 'sine' : 'sawtooth');
        return;
    }

    const isWarn = !ok || sound.event === 'TELAT' || sound.event === 'SUDAH_ABSEN';
    const toneFreq = sound.event === 'SUDAH_ABSEN' ? 240 : (sound.event === 'TELAT' ? 420 : 920);
    if (sound.mode === 'upload' && sound.audio_url) {
        try {
            if (activeCustomAudio) {
                activeCustomAudio.pause();
                activeCustomAudio.currentTime = 0;
            }
            activeCustomAudio = new Audio(sound.audio_url);
            activeCustomAudio.play().catch(() => {
                playTone(toneFreq, isWarn ? 0.32 : 0.15, isWarn ? 'sawtooth' : 'sine');
            });
            return;
        } catch (e) {}
    }

    playTone(toneFreq, isWarn ? 0.28 : 0.14, isWarn ? 'sawtooth' : 'sine');

    if (sound.mode !== 'beep' && sound.speech && 'speechSynthesis' in window) {
        try {
            window.speechSynthesis.cancel();
            const utter = new SpeechSynthesisUtterance(sound.speech);
            utter.lang = 'id-ID';
            utter.rate = 1.03;
            window.speechSynthesis.speak(utter);
        } catch (e) {}
    }
}
</script>
</body>
</html>

