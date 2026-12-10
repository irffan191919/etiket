<?php
/**
 * Demo tickets for presentations, spread over recent weeks across departments, systems, priorities and
 * every status, each with its own timeline. They follow the real flow:
 * user -> Admin refers -> Ketua Unit assigns a PIC or sends to the vendor -> Resolved -> Ketua Unit checks and finishes.
 *
 *   php cron\demo-data.php            add about 45 tickets over four months (does nothing if they are already there)
 *   php cron\demo-data.php --ten      add ten varied tickets over six weeks, one at almost every status
 *   php cron\demo-data.php --six      add six contrasting tickets (fast, late, vendor, in progress, on hold, open) for the Reports page
 *   php cron\demo-data.php --five     add five only, one waiting at each role (for a live demonstration)
 *   php cron\demo-data.php --remove   take them out again
 *
 * The demo tickets use ids 2001 and up, so real tickets are never touched. Dates are counted back from
 * today, so the figures always look current. Nothing is e-mailed: the rows go straight into the database.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this from the command line.');
}
$_SERVER['DOCUMENT_ROOT'] = $_SERVER['DOCUMENT_ROOT'] ?? dirname(__DIR__);
$_SERVER['SCRIPT_NAME']   = $_SERVER['SCRIPT_NAME'] ?? '/cron/demo-data.php';
chdir(dirname(__DIR__));
require 'includes/bootstrap.php';

const DEMO_FIRST_ID = 2001;
$pdo = db();

/** Put every department's running number back to the highest number still in use. */
$resetCounters = function () use ($pdo): void {
    $pdo->exec('UPDATE departments SET ticket_seq = 0');
    $pdo->exec("UPDATE departments d JOIN (SELECT department_id, MAX(CAST(SUBSTRING_INDEX(reference, '-', -1) AS UNSIGNED)) AS n FROM tickets GROUP BY department_id) x
                ON x.department_id = d.id SET d.ticket_seq = x.n");
};

if (in_array('--remove', $argv, true)) {
    $n = (int) $pdo->query('SELECT COUNT(*) FROM tickets WHERE id >= ' . DEMO_FIRST_ID)->fetchColumn();
    foreach (['ticket_history', 'ticket_comments', 'ticket_followers', 'notifications'] as $tbl) {
        $pdo->exec("DELETE FROM $tbl WHERE ticket_id >= " . DEMO_FIRST_ID);
    }
    $pdo->exec('DELETE FROM tickets WHERE id >= ' . DEMO_FIRST_ID);
    $resetCounters();
    exit("Removed $n demo tickets.\n");
}
if ((int) $pdo->query('SELECT COUNT(*) FROM tickets WHERE id >= ' . DEMO_FIRST_ID)->fetchColumn() > 0) {
    exit("Demo tickets are already there. Run with --remove first to start again.\n");
}

// ---- People (looked up by username so the script survives a re-import of schema.sql) ----
$byRole = fn(string $role): array => $pdo->query("SELECT id, name, department_id, vendor_id FROM users WHERE role = '$role' AND status = 'active' ORDER BY id")->fetchAll();
$admin  = $byRole('admin')[0] ?? null;
$super  = $byRole('superadmin')[0] ?? null;
$pics   = $byRole('pic');
$vendorUsers = [];
foreach ($byRole('vendor') as $v) { $vendorUsers[(int) $v['vendor_id']] = $v; }
$submitters = [];
foreach ($pdo->query("SELECT u.id, u.name, u.department_id, d.name AS dept FROM users u JOIN departments d ON d.id = u.department_id WHERE u.role = 'user' AND u.status = 'active'") as $u) {
    $submitters[preg_replace('/^(Bahagian|Unit|Jabatan) /', '', $u['dept'])][] = $u;
}
/** The Ketua Unit whose unit looks after a system (from the systems ticked on the account); the first Ketua Unit otherwise. */
$unitHead = function (string $system) use ($pdo): ?array {
    $st = $pdo->prepare("SELECT u.id, u.name FROM users u JOIN user_systems us ON us.user_id = u.id JOIN systems s ON s.id = us.system_id
                         WHERE u.role = 'ketua_unit' AND u.status = 'active' AND s.name = ? ORDER BY u.id LIMIT 1");
    $st->execute([$system]);
    if ($row = $st->fetch()) { return $row; }
    return $pdo->query("SELECT id, name FROM users WHERE role = 'ketua_unit' AND status = 'active' ORDER BY id LIMIT 1")->fetch() ?: null;
};
/** Any PIC can handle any system, so the work is spread around: a different PIC for each ticket. */
$picTurn = 0;
$nextPic = function () use ($pics, &$picTurn): array { return $pics[$picTurn++ % count($pics)]; };
$vendors = $pdo->query('SELECT id, name FROM vendors')->fetchAll(PDO::FETCH_KEY_PAIR);
$vendorOf = $pdo->query('SELECT name, vendor_id FROM systems WHERE vendor_id IS NOT NULL')->fetchAll(PDO::FETCH_KEY_PAIR);
if (!$admin || !$super || !$submitters || !$pics || !$unitHead('')) {
    exit("Demo accounts not found. Import schema.sql first.\n");
}

// ---- The stories ----
// [days ago, hour, department, system, module, priority, outcome, hours to fix, problem, what was done]
// outcome: open      waiting for the Admin                 unit      with the Ketua Unit
//          progress  a PIC is working on it                hold      paused by the PIC, waiting for someone
//          vendor    with the vendor now                   resolved  fixed, waiting for the Ketua Unit to check
//          closed    PIC fixed it, Ketua Unit finished     vclosed   vendor fixed it, Ketua Unit finished
//          reopened  finished, then reopened by the submitter
$T = [
    [118,  9, 'Hasil', 'SISTEM EPBT', 'Cukai Taksiran', 'High', 'closed', 6, 'Bil cukai taksiran tidak dapat dicetak. Skrin kosong selepas tekan butang Cetak.', 'Tetapan pencetak pada modul dibetulkan. Bil boleh dicetak semula.'],
    [115, 10, 'Sumber Manusia', 'IHADIR', 'Kehadiran', 'Medium', 'closed', 20, 'Rekod kehadiran tiga staf tidak muncul untuk hari Isnin walaupun mereka sudah imbas.', 'Data dari pengimbas disegerakkan semula. Rekod sudah lengkap.'],
    [112, 14, 'Pentadbiran', 'ICT CENTRE', 'Pencetak', 'Low', 'closed', 50, 'Pencetak di tingkat 2 mencetak dengan garisan hitam di tengah kertas.', 'Dram pencetak diganti.'],
    [108, 11, 'Penilaian', 'SISTEM EPBT', 'Log Masuk / Akses', 'Medium', 'closed', 5, 'Tidak dapat log masuk ke ePBT. Mesej: akaun dikunci.', 'Akaun dibuka semula dan kata laluan ditetapkan semula.'],
    [104,  9, 'Jalan dan Lalulintas', 'ISEDAR (ADUAN ONLINE)', 'Aduan GIS', 'Medium', 'closed', 90, 'Lokasi aduan pada peta tidak tepat. Pin jatuh di tempat lain.', 'Koordinat peta dibetulkan oleh pasukan GIS.'],
    [101, 15, 'Hasil', 'FAST MBAS', 'Kompaun', 'High', 'vclosed', 10, 'Bayaran kompaun di kaunter tidak dikemas kini dalam sistem. Pelanggan menunggu.', 'Pembekal membaiki sambungan antara kaunter dan pangkalan data.'],
    [ 97, 10, 'Pembangunan dan Kerja Awam', 'ESUBMISSION', 'Umum', 'Low', 'closed', 70, 'Fail pelan melebihi 20MB tidak boleh dimuat naik.', 'Had saiz fail dinaikkan kepada 50MB.'],
    [ 94,  9, 'Sumber Manusia', 'HRMIS 2.0', 'Log Masuk / Akses', 'Medium', 'closed', 30, 'Staf baharu belum ada akses HRMIS.', 'Akaun didaftarkan dan diaktifkan.'],
    [ 90, 11, 'Perparitan dan Saliran', 'ICT CENTRE', 'Wi-Fi', 'Medium', 'closed', 26, 'Wi-Fi di bilik mesyuarat tingkat 3 kerap terputus.', 'Titik capaian diganti dan saluran ditukar.'],
    [ 87, 16, 'Penilaian', 'SISTEM EPBT', 'Cukai Taksiran', 'High', 'closed', 40, 'Pengiraan cukai taksiran bagi pegangan baharu memberi jumlah yang salah.', 'Kadar dalam jadual dibetulkan. Dibaiki lewat kerana perlu pengesahan Bahagian Penilaian.'],
    [ 83, 10, 'Pentadbiran', 'EMEL RASMI MBAS', 'E-mel', 'Medium', 'closed', 8, 'E-mel rasmi tidak boleh menghantar lampiran.', 'Kuota peti mel penuh. Ruang ditambah.'],
    [ 80,  9, 'Hasil', 'PBTPAY', 'Bayaran', 'High', 'closed', 4, 'Bayaran dalam talian gagal dengan ralat sambungan bank.', 'Sijil keselamatan diperbaharui.'],
    [ 76, 14, 'Jalan dan Lalulintas', 'SISTEM EPA (ENFORCEMENT PERFORMANCE ADMINISTRATION)', 'Flexi Parking', 'Medium', 'closed', 60, 'Rekod kompaun tempat letak kereta tidak keluar dalam laporan harian.', 'Penapis tarikh dalam laporan dibetulkan.'],
    [ 73, 10, 'Sumber Manusia', 'IHADIR', 'Alasan Kehadiran', 'Low', 'closed', 100, 'Borang alasan lewat tidak sampai kepada ketua jabatan untuk kelulusan.', 'Aliran kelulusan dibetulkan.'],
    [ 69, 11, 'Penilaian', 'EKLINIK', 'Permohonan Tuntutan', 'Medium', 'vclosed', 55, 'Tuntutan perubatan tidak boleh dihantar, butang Hantar tidak berfungsi.', 'Pembekal mengeluarkan kemas kini sistem.'],
    [ 66,  9, 'Pembangunan dan Kerja Awam', 'ICT CENTRE', 'Komputer / Laptop', 'Medium', 'closed', 28, 'Komputer sangat perlahan dan kerap tergantung.', 'Cakera keras diganti dengan SSD.'],
    [ 62, 15, 'Pentadbiran', 'SISTEM MYMESYUARAT', 'Mesyuarat', 'Low', 'closed', 45, 'Minit mesyuarat yang dimuat naik tidak boleh dibuka oleh ahli.', 'Kebenaran fail dibetulkan.'],
    [ 59, 10, 'Hasil', 'SISTEM EPBT', 'Lesen', 'High', 'closed', 30, 'Lesen perniagaan tidak boleh diperbaharui. Sistem kata rekod tidak dijumpai.', 'Rekod lesen dipulihkan daripada sandaran. Dibaiki lewat.'],
    [ 55,  9, 'Perparitan dan Saliran', 'SISTEM PEMANTAUAN KEBERSIHAN', 'Aduan Kebersihan Awam', 'Medium', 'closed', 35, 'Gambar aduan tidak dipaparkan dalam senarai.', 'Laluan storan gambar dibetulkan.'],
    [ 52, 14, 'Sumber Manusia', 'EJKT (EPROFAIL)', 'Profil', 'Low', 'closed', 60, 'Maklumat jawatan dalam profil staf tidak boleh dikemas kini.', 'Medan dibuka untuk suntingan.'],
    [ 48, 10, 'Hasil', 'FAST MBAS', 'Sewaan', 'Medium', 'closed', 22, 'Bil sewaan gerai bulan ini belum dijana.', 'Proses bulanan dijalankan semula.'],
    [ 45, 11, 'Penilaian', 'SISTEM EPBT', 'Kewangan', 'High', 'vclosed', 20, 'Laporan kutipan harian tidak seimbang dengan resit.', 'Pembekal membaiki pengiraan dalam laporan.'],
    [ 41,  9, 'Jalan dan Lalulintas', 'ICT CENTRE', 'VPN', 'Medium', 'closed', 12, 'VPN tidak bersambung dari luar pejabat.', 'Sijil VPN dipasang semula.'],
    [ 38, 15, 'Pentadbiran', 'PORTAL MBAS', 'Kandungan', 'Low', 'closed', 130, 'Pengumuman lama masih dipaparkan di muka depan portal.', 'Kandungan dikemas kini. Dibaiki lewat kerana menunggu teks baharu.'],
    [ 34, 10, 'Pembangunan dan Kerja Awam', 'SISTEM EDATALAND (OSC)', 'Umum', 'Medium', 'closed', 48, 'Status permohonan OSC tidak berubah selepas diluluskan.', 'Penyegerakan status dibetulkan.'],
    [ 31,  9, 'Hasil', 'EPBAY', 'Bayaran', 'High', 'closed', 7, 'Resit bayaran tidak keluar selepas pembayaran berjaya.', 'Templat resit dibetulkan.'],
    [ 27, 14, 'Sumber Manusia', 'IHADIR', 'Laporan', 'Medium', 'closed', 25, 'Laporan kehadiran bulanan tidak boleh dimuat turun dalam Excel.', 'Fungsi eksport dibaiki.'],
    [ 24, 10, 'Penilaian', 'SISTEM EPBT', 'Cukai Taksiran', 'Medium', 'reopened', 30, 'Notis taksiran dicetak dengan alamat lama.', 'Alamat dikemas kini dalam rekod pegangan.'],
    [ 21, 11, 'Perparitan dan Saliran', 'ITREE', 'Inventori Pokok', 'Low', 'closed', 80, 'Rekod pokok baharu tidak boleh disimpan.', 'Medan wajib pada borang dibetulkan.'],
    [ 18,  9, 'Pentadbiran', 'ICT CENTRE', 'Pemacu Kongsi / Rangkaian', 'High', 'closed', 5, 'Pemacu kongsi jabatan tidak boleh dibuka oleh semua staf.', 'Pelayan fail dihidupkan semula.'],
    [ 15, 15, 'Hasil', 'FAST MBAS', 'Cukai Taksiran', 'High', 'vclosed', 16, 'Tunggakan cukai dipaparkan dua kali dalam penyata.', 'Pembekal membuang rekod berganda.'],
    [ 13, 10, 'Jalan dan Lalulintas', 'ISEDAR (ADUAN ONLINE)', 'Semak Aduan', 'Medium', 'closed', 40, 'Pengadu tidak menerima nombor rujukan selepas menghantar aduan.', 'Tetapan e-mel makluman dibetulkan.'],
    [ 11,  9, 'Sumber Manusia', 'EKLINIK', 'Semakan Status & Baki', 'Medium', 'resolved', 50, 'Baki peruntukan perubatan staf menunjukkan sifar.', 'Peruntukan tahun semasa dimasukkan semula.'],
    [  9, 14, 'Penilaian', 'SISTEM EPBT', 'Pengiklanan', 'Low', 'resolved', 66, 'Permit papan iklan tidak boleh dicari mengikut nombor lot.', 'Carian mengikut nombor lot ditambah.'],
    [  8, 10, 'Pembangunan dan Kerja Awam', 'ICT CENTRE', 'Sidang Video', 'Medium', 'resolved', 20, 'Kamera bilik sidang video tidak berfungsi.', 'Kabel kamera diganti.'],
    [  7, 11, 'Hasil', 'PBTPAY', 'Log Masuk / Akses', 'Medium', 'resolved', 9, 'Kaunter 3 tidak dapat log masuk ke PBTPay.', 'Peranan pengguna kaunter dibetulkan.'],
    [  6,  9, 'Pentadbiran', 'SISTEM SYNOLOGY MBAS', 'Storan Fail', 'High', 'vendor', 0, 'Storan fail penuh, staf tidak boleh simpan dokumen.', ''],
    [  6, 15, 'Hasil', 'SISTEM EPBT', 'Bil Pelbagai', 'High', 'vendor', 0, 'Bil pelbagai dijana dengan jumlah cukai perkhidmatan yang salah.', ''],
    [  5, 10, 'Sumber Manusia', 'HRMIS 2.0', 'Umum', 'Low', 'hold', 0, 'Permohonan cuti tidak dipaparkan dalam kalendar jabatan.', ''],
    [  4,  9, 'Jalan dan Lalulintas', 'SISTEM EPA (ENFORCEMENT PERFORMANCE ADMINISTRATION)', 'Penguatkuasaan', 'High', 'progress', 0, 'Peranti mudah alih penguat kuasa tidak boleh menghantar kompaun ke sistem.', ''],
    [  3, 14, 'Penilaian', 'EKLINIK', 'Laporan Tuntutan', 'Medium', 'progress', 0, 'Laporan tuntutan suku tahun tidak memaparkan nama klinik.', ''],
    [  3, 10, 'Perparitan dan Saliran', 'ICT CENTRE', 'Komputer / Laptop', 'Medium', 'progress', 0, 'Komputer riba baharu belum dipasang perisian pejabat.', ''],
    [  2, 11, 'Pentadbiran', 'EMEL RASMI MBAS', 'Peti Masuk Kongsi', 'Medium', 'unit', 0, 'Peti masuk kongsi jabatan tidak muncul dalam Outlook staf baharu.', ''],
    [  1, 15, 'Hasil', 'SISTEM EPBT', 'Kompaun', 'High', 'unit', 0, 'Kompaun yang sudah dibayar masih berstatus tertunggak.', ''],
    [  1,  9, 'Pembangunan dan Kerja Awam', 'ESIM', 'Pengurusan Taman', 'Low', 'open', 0, 'Senarai taman permainan tidak lengkap dalam sistem.', ''],
    [  0,  9, 'Sumber Manusia', 'IHADIR', 'Kehadiran', 'Medium', 'open', 0, 'Pengimbas kehadiran di pintu utama tidak membaca kad staf pagi ini.', ''],
    [  0, 10, 'Jalan dan Lalulintas', 'ISEDAR (ADUAN ONLINE)', 'Aduan Baru', 'Medium', 'open', 0, 'Borang aduan baharu memaparkan ralat apabila gambar dilampirkan.', ''],
];

// --ten: ten varied tickets over six weeks, one at almost every status, for looking around the system.
if (in_array('--ten', $argv, true)) {
    $T = [
        [41,  9, 'Hasil', 'EKLINIK', 'Permohonan Tuntutan', 'Medium', 'vclosed', 10, 'Tuntutan perubatan tidak boleh dihantar, butang Hantar tidak berfungsi.', 'Pembekal mengeluarkan kemas kini sistem. Butang Hantar berfungsi semula.'],
        [34, 10, 'Sumber Manusia', 'IHADIR', 'Kehadiran', 'Medium', 'closed', 20, 'Rekod kehadiran tiga staf tidak muncul untuk hari Isnin walaupun mereka sudah imbas.', 'Data dari pengimbas disegerakkan semula. Rekod sudah lengkap.'],
        [27, 14, 'Pentadbiran', 'ICT CENTRE', 'Pencetak', 'Low', 'progress', 0, 'Pencetak di tingkat 2 mencetak dengan garisan hitam di tengah kertas.', ''],
        [20, 11, 'Penilaian', 'EPBAY', 'Bayaran', 'High', 'reopened', 7, 'Resit bayaran tidak keluar selepas pembayaran berjaya di kaunter.', 'Templat resit dibetulkan.'],
        [14,  9, 'Jalan dan Lalulintas', 'ISEDAR (ADUAN ONLINE)', 'Aduan GIS', 'Medium', 'closed', 90, 'Lokasi aduan pada peta tidak tepat. Pin jatuh di tempat lain.', 'Koordinat peta dibetulkan oleh pasukan GIS. Dibaiki lewat kerana menunggu data peta.'],
        [ 8, 15, 'Akaun', 'SISTEM EPBT', 'Laporan Kutipan', 'High', 'vendor', 0, 'Laporan kutipan harian tidak seimbang dengan resit kaunter. Jumlah berbeza RM120.00 setiap hari.', ''],
        [ 5, 10, 'Pembangunan dan Kerja Awam', 'ESUBMISSION', 'Umum', 'Low', 'hold', 0, 'Fail pelan melebihi 20MB tidak boleh dimuat naik.', ''],
        [ 3, 11, 'Perparitan dan Saliran', 'SISTEM PEMANTAUAN KEBERSIHAN', 'Aduan Kebersihan Awam', 'Medium', 'resolved', 30, 'Gambar aduan tidak dipaparkan dalam senarai.', 'Laluan storan gambar dibetulkan.'],
        [ 1, 14, 'Pengurusan Harta', 'HRMIS 2.0', 'Log Masuk / Akses', 'Medium', 'unit', 0, 'Staf baharu belum ada akses HRMIS. Mesej: pengguna tidak dijumpai.', ''],
        [ 0,  9, 'Hasil', 'SISTEM EPBT', 'Lesen', 'High', 'open', 0, 'Lesen perniagaan tidak boleh diperbaharui. Sistem kata rekod tidak dijumpai.', ''],
    ];
}

// --six: six contrasting tickets so the Reports page shows differences (fast vs late, PIC vs vendor, each priority).
if (in_array('--six', $argv, true)) {
    $T = [
        [35,  9, 'Hasil', 'SISTEM EPBT', 'Cukai Taksiran', 'High', 'closed', 5, 'Bil cukai taksiran tidak dapat dicetak di kaunter 1. Skrin kosong selepas tekan Cetak.', 'Tetapan pencetak pada modul dibetulkan. Bil boleh dicetak semula.'],
        [28, 10, 'Sumber Manusia', 'IHADIR', 'Kehadiran', 'Medium', 'closed', 96, 'Rekod kehadiran tiga staf tidak muncul walaupun sudah imbas.', 'Data pengimbas disegerakkan semula. Lewat kerana menunggu log pengimbas daripada pembekal perkakasan.'],
        [21, 14, 'Akaun', 'EKLINIK', 'Permohonan Tuntutan', 'Medium', 'vclosed', 40, 'Tuntutan perubatan tidak boleh dihantar, butang Hantar tidak berfungsi.', 'Pembekal mengeluarkan kemas kini sistem. Butang Hantar berfungsi semula.'],
        [12, 11, 'Pentadbiran', 'ICT CENTRE', 'Pencetak', 'Low', 'progress', 0, 'Pencetak di tingkat 2 mencetak dengan garisan hitam di tengah kertas.', ''],
        [ 4,  9, 'Pembangunan dan Kerja Awam', 'ESUBMISSION', 'Umum', 'Medium', 'hold', 0, 'Fail pelan melebihi 20MB tidak boleh dimuat naik.', ''],
        [ 0, 10, 'Penilaian', 'EPBAY', 'Bayaran', 'High', 'open', 0, 'Resit bayaran tidak keluar selepas pembayaran berjaya di kaunter.', ''],
    ];
}

// --five: a small set for a live demonstration, one ticket waiting at each role.
if (in_array('--five', $argv, true)) {
    $T = [
        [14, 10, 'Hasil', 'EPBAY', 'Bayaran', 'High', 'closed', 7, 'Resit bayaran tidak keluar selepas pembayaran berjaya.', 'Templat resit dibetulkan.'],
        [ 3, 11, 'Sumber Manusia', 'EKLINIK', 'Semakan Status & Baki', 'Medium', 'resolved', 30, 'Baki peruntukan perubatan staf menunjukkan sifar.', 'Peruntukan tahun semasa dimasukkan semula.'],
        [ 1, 14, 'Penilaian', 'SISTEM EPBT', 'Cukai Taksiran', 'Medium', 'progress', 0, 'Notis taksiran dicetak dengan alamat lama.', ''],
        [ 1,  9, 'Pentadbiran', 'EMEL RASMI MBAS', 'Peti Masuk Kongsi', 'Medium', 'unit', 0, 'Peti masuk kongsi jabatan tidak muncul dalam Outlook staf baharu.', ''],
        [ 0,  9, 'Jalan dan Lalulintas', 'ISEDAR (ADUAN ONLINE)', 'Aduan Baru', 'Medium', 'open', 0, 'Borang aduan baharu memaparkan ralat apabila gambar dilampirkan.', ''],
    ];
}

mt_srand(20260928);
$fmt = fn(int $ts): string => date('Y-m-d H:i:s', $ts);
$insT = $pdo->prepare('INSERT INTO tickets (id, reference, `system`, module, priority, rule_priority, rule_reason, priority_set_by, priority_set_at, status,
        unit_head_id, unit_referred_at, verified_by, verified_at, hold_reason, on_hold_since, hold_seconds, vendor_id, vendor_ref, vendor_expected, vendor_since, vendor_seconds,
        responded_at, reopen_count, resolved_by, resolved_at, closed_by, closed_at, submitted_by, department_id, assigned_to, description, resolution, created_at, updated_at)
        VALUES (:id, :reference, :system, :module, :priority, :rule_priority, :rule_reason, :admin, :priority_set_at, :status,
        :unit_head_id, :unit_referred_at, :verified_by, :verified_at, :hold_reason, :on_hold_since, 0, :vendor_id, :vendor_ref, :vendor_expected, :vendor_since, :vendor_seconds,
        :responded_at, :reopen_count, :resolved_by, :resolved_at, :closed_by, :closed_at, :submitted_by, :department_id, :assigned_to, :description, :resolution, :created_at, :updated_at)');
$insH = $pdo->prepare('INSERT INTO ticket_history (ticket_id, actor_user_id, actor_name, note, created_at) VALUES (?, ?, ?, ?, ?)');

$pdo->beginTransaction();
$id = DEMO_FIRST_ID;
$turn = [];
$skipped = [];
$now = time();
usort($T, fn($a, $b) => [$b[0], $a[1]] <=> [$a[0], $b[1]]);   // oldest first, so running numbers follow the dates
foreach ($T as [$daysAgo, $hour, $dept, $system, $module, $priority, $outcome, $fixHours, $problem, $done]) {
    $pool = $submitters[$dept] ?? null;
    if (!$pool) { $skipped[] = $dept; continue; }
    $turn[$dept] = ($turn[$dept] ?? 0) + 1;
    $who = $pool[$turn[$dept] % count($pool)];
    $created = min($now - 600, strtotime(date('Y-m-d', $now - $daysAgo * 86400) . sprintf(' %02d:%02d:00', $hour, mt_rand(2, 55))));
    $ku  = $unitHead($system);
    $pic = $nextPic();
    $usesVendor = in_array($outcome, ['vendor', 'vclosed'], true);
    $vendorId = $usesVendor ? (int) ($vendorOf[$system] ?? array_key_first($vendors)) : null;
    $vendorUser = $vendorId ? ($vendorUsers[$vendorId] ?? null) : null;

    $h = [[$created, $who['id'], $who['name'], 'Ticket submitted.'],
          [$created, null, 'System', 'Priority set automatically to ' . $priority . ' (No keyword matched)']];
    $r = ['id' => $id, 'system' => $system, 'module' => $module, 'priority' => $priority, 'rule_reason' => 'No keyword matched', 'admin' => null,
          'priority_set_at' => $fmt($created), 'status' => 'Open', 'unit_head_id' => null, 'unit_referred_at' => null, 'verified_by' => null, 'verified_at' => null,
          'hold_reason' => null, 'on_hold_since' => null, 'vendor_id' => null, 'vendor_ref' => null, 'vendor_expected' => null, 'vendor_since' => null, 'vendor_seconds' => 0,
          'responded_at' => null, 'reopen_count' => 0, 'resolved_by' => null, 'resolved_at' => null, 'closed_by' => null, 'closed_at' => null,
          'submitted_by' => $who['id'], 'department_id' => $who['department_id'], 'assigned_to' => null, 'description' => $problem, 'resolution' => null,
          'created_at' => $fmt($created)];
    $last = $created;

    // Admin refers it to the Ketua Unit whose unit looks after the system
    if ($outcome !== 'open') {
        $last = $referred = min($now - 500, $created + mt_rand(20, 150) * 60);
        $r['unit_head_id'] = $ku['id']; $r['unit_referred_at'] = $fmt($referred); $r['status'] = 'With Unit Head';
        $h[] = [$referred, $admin['id'], $admin['name'], 'Referred to unit head ' . $ku['name'] . '.'];
        $h[] = [$referred, $admin['id'], $admin['name'], 'Status changed to With Unit Head.'];
    }
    // The Ketua Unit decides: a PIC, or the vendor
    if (!in_array($outcome, ['open', 'unit'], true)) {
        $last = $start = min($now - 400, $referred + mt_rand(30, 200) * 60);
        $r['responded_at'] = $fmt($start);
        if ($usesVendor) {
            $r['status'] = 'With Vendor'; $r['vendor_id'] = $vendorId; $r['vendor_ref'] = 'VN-' . mt_rand(10000, 99999);
            $r['vendor_expected'] = date('Y-m-d', $start + 3 * 86400);
            $r['priority'] = 'High';   // sending to a vendor raises the priority
            $h[] = [$start, $ku['id'], $ku['name'], 'Sent to vendor: ' . $vendors[$vendorId] . ', ref ' . $r['vendor_ref']];
            $h[] = [$start, $ku['id'], $ku['name'], 'Status changed to With Vendor.'];
            if ($outcome === 'vendor') { $r['vendor_since'] = $fmt($start); }
        } else {
            $r['status'] = 'In Progress'; $r['assigned_to'] = $pic['id'];
            $h[] = [$start, $ku['id'], $ku['name'], 'Status changed to In Progress.'];
            $h[] = [$start, $ku['id'], $ku['name'], 'Assigned to ' . $pic['name'] . '.'];
        }
        if ($outcome === 'hold') {
            $last = $held = min($now - 300, $start + 5 * 3600);
            $r['status'] = 'On Hold'; $r['on_hold_since'] = $fmt($held); $r['hold_reason'] = 'Menunggu maklum balas daripada pengguna';
            $h[] = [$held, $pic['id'], $pic['name'], 'Put on hold: ' . $r['hold_reason']];
            $h[] = [$held, $pic['id'], $pic['name'], 'Status changed to On Hold.'];
        }
    }
    // The PIC fixes it, or the vendor sends it back
    if (in_array($outcome, ['resolved', 'closed', 'vclosed', 'reopened'], true)) {
        $fixer = $usesVendor && $vendorUser ? $vendorUser : ($usesVendor ? $ku : $pic);
        $vendorSecs = $usesVendor ? (int) ($fixHours * 3600 * 0.6) : 0;
        $last = $resolved = min($now - 200, max($start + 1800, $created + $fixHours * 3600 + $vendorSecs));
        $r['status'] = 'Resolved'; $r['resolved_by'] = $fixer['id']; $r['resolved_at'] = $fmt($resolved); $r['resolution'] = $done;
        $r['vendor_seconds'] = $vendorSecs;
        if ($usesVendor) {
            $h[] = [$resolved, $fixer['id'], $fixer['name'], 'Returned from vendor: ' . $done];
            $h[] = [$resolved, $fixer['id'], $fixer['name'], 'Status changed to Resolved.'];
        } else {
            $h[] = [$resolved, $fixer['id'], $fixer['name'], 'Status changed to Resolved.'];
            $h[] = [$resolved, $fixer['id'], $fixer['name'], 'Resolution notes updated.'];
        }
    }
    // The Ketua Unit checks the fix and finishes the ticket in one step; the submitter is told
    if (in_array($outcome, ['closed', 'vclosed', 'reopened'], true)) {
        $last = $closed = min($now - 100, $resolved + mt_rand(2, 20) * 3600);
        $r['status'] = 'Closed';
        $r['verified_by'] = $ku['id']; $r['verified_at'] = $fmt($closed);
        $r['closed_by'] = $ku['id']; $r['closed_at'] = $fmt($closed);
        $h[] = [$closed, $ku['id'], $ku['name'], 'Checked and finished by ' . $ku['name'] . '.'];
        $h[] = [$closed, $ku['id'], $ku['name'], 'Status changed to Closed.'];
    }
    // The problem came back, so the submitter reopened it
    if ($outcome === 'reopened') {
        $last = $again = min($now - 30, $closed + 4 * 86400);
        $r['status'] = 'Reopened'; $r['reopen_count'] = 1;
        $h[] = [$again, $who['id'], $who['name'], 'Ticket reopened: Resit masih tidak keluar untuk bayaran pagi ini.'];
    }
    $r['admin'] = $admin['id'];
    $r['rule_priority'] = $priority;
    $r['reference'] = next_ticket_reference((int) $who['department_id']);
    $r['updated_at'] = $fmt($last);
    $insT->execute($r);
    foreach ($h as [$at, $uid, $name, $note]) {
        $insH->execute([$id, $uid, $name, mb_substr($note, 0, 255), $fmt($at)]);
    }
    $id++;
}
$pdo->commit();
echo 'Added ', $id - DEMO_FIRST_ID, " demo tickets.\n";
if ($skipped) { echo 'Skipped (no submitter account in that department): ', implode(', ', array_unique($skipped)), "\n"; }
foreach ($pdo->query('SELECT status, COUNT(*) AS n FROM tickets GROUP BY status ORDER BY FIELD(status, "Open","With Unit Head","In Progress","On Hold","With Vendor","Reopened","Resolved","Verified","Closed")') as $row) {
    printf("  %-16s %d\n", $row['status'], $row['n']);
}
