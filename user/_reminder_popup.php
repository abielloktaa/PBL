<?php

if (!isset($koneksi)) {
    require_once __DIR__ . '/../koneksi.php'; // s
}
if (!isset($id_user)) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $id_user = $_SESSION['id_user'] ?? '';
}

$today_wib = date('Y-m-d');
$jadwal_hari_ini = [];

if ($id_user !== '' && isset($koneksi)) {
    $q_rem_popup = mysqli_query(
        $koneksi,
        "SELECT id_reminder, date, time FROM reminder WHERE id_user = '$id_user' AND date = '$today_wib' ORDER BY time ASC"
    );

    if ($q_rem_popup) {
        while ($rem_row = mysqli_fetch_assoc($q_rem_popup)) {
            if (empty($rem_row['date']) || empty($rem_row['time'])) {
                continue;
            }

            $waktu_pendek = substr($rem_row['time'], 0, 5);
            $jadwal_hari_ini[] = [
                'id'       => (int) $rem_row['id_reminder'],
                'tanggal'  => date('d M Y', strtotime($rem_row['date'])),
                'jam'      => $waktu_pendek,
                'datetime' => $rem_row['date'] . 'T' . substr($rem_row['time'], 0, 8) . '+07:00',
            ];
        }
    }
}
?>

<div id="reminderModal" role="dialog" aria-modal="true" aria-labelledby="reminderModalTitle"
     class="fixed inset-0 z-[100] hidden items-center justify-center bg-black/60 backdrop-blur-sm p-4 transition-opacity duration-300">
    <div class="bg-white rounded-[2rem] p-8 max-w-sm w-full text-center relative overflow-hidden shadow-2xl">
        <div class="absolute top-0 left-0 w-full h-32 bg-gradient-to-br from-[#EBF4FF] to-[#D9E8FF]"></div>

        <div class="relative z-10 pt-4">
            <div class="w-24 h-24 mx-auto bg-white rounded-full shadow-lg flex items-center justify-center mb-5 border-4 border-white">
                <i class="fa-solid fa-bell text-5xl text-secondary"></i>
            </div>

            <h2 id="reminderModalTitle" class="text-2xl font-extrabold text-primary mb-2">Waktunya Belanja</h2>
            <p class="text-sm text-gray-600 mb-8 leading-relaxed">
                Jadwal pengingat Anda pada <span id="reminderScheduleText" class="font-bold text-primary"></span> sudah tiba. Pesan galon atau gas sekarang agar kebutuhan tetap terpenuhi.
            </p>

            <div class="flex flex-col gap-3">
                <a href="katalog.php" onclick="dismissReminderModal()"
                   class="w-full bg-primary text-white py-3.5 rounded-2xl font-bold hover:bg-secondary transition-all shadow-md hover:shadow-lg focus:outline-none focus:ring-2 focus:ring-secondary">
                    <i class="fa-solid fa-cart-shopping mr-2"></i> Pesan Sekarang
                </a>
                <button type="button" onclick="dismissReminderModal()"
                        class="w-full bg-gray-100 text-gray-600 py-3.5 rounded-2xl font-semibold hover:bg-gray-200 transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-gray-400">
                    Nanti Saja
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const scheduledReminders = <?= json_encode($jadwal_hari_ini ?: []) ?>;
        const modal = document.getElementById('reminderModal');
        const scheduleText = document.getElementById('reminderScheduleText');
        let activeReminderId = null;

        function isBlockedByOtherModal() {
            const blockingIds = ['loginModal', 'suksesModal', 'modalTambah', 'hapusModal'];
            return blockingIds.some(id => {
                const el = document.getElementById(id);
                if (!el) return false;
                const style = window.getComputedStyle(el);
                return style.display !== 'none' && style.visibility !== 'hidden';
            });
        }

        function isDismissed(id) {
            try {
                return localStorage.getItem('galonku_reminder_dismissed_' + id) === '1';
            } catch (e) {
                return false;
            }
        }

        function checkDueReminder() {
            if (!Array.isArray(scheduledReminders) || scheduledReminders.length === 0) return;
            if (!modal || !scheduleText) return;
            if (activeReminderId !== null) return;
            if (isBlockedByOtherModal()) return;

            const now = new Date();

            const due = scheduledReminders.find(item => {
                if (isDismissed(item.id)) return false;
                const t = new Date(item.datetime);
                if (isNaN(t.getTime())) return false;
                return now >= t;
            });

            if (!due) return;

            activeReminderId = due.id;
            scheduleText.textContent = due.tanggal + ' pukul ' + due.jam + ' WIB';
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        }

        window.dismissReminderModal = function () {
            try {
                if (activeReminderId !== null) {
                    localStorage.setItem('galonku_reminder_dismissed_' + activeReminderId, '1');
                }
            } catch (e) {}
            activeReminderId = null;
            if (modal) {
                modal.classList.add('hidden');
                modal.classList.remove('flex');
            }
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && activeReminderId !== null) {
                window.dismissReminderModal();
            }
        });

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', checkDueReminder);
        } else {
            checkDueReminder();
        }

        setInterval(checkDueReminder, 5000);
    })();
</script>