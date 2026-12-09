<?php
// admin/laporan_unduh.php — membuat dan mengirim berkas Excel (izin: reports.view)
//   ?jenis=peserta[&prodi=ID][&status=pending|verified|rejected]
//   ?jenis=sesi&session_id=ID
//   ?jenis=kegiatan&event_id=ID
require __DIR__ . '/../config/database.php';
require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/waktu.php';
require __DIR__ . '/../includes/absensi.php';
require __DIR__ . '/../includes/xlsx.php';

require_permission($pdo, 'reports.view');
$user = current_user();

function berhenti(int $status, string $pesan): void
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    exit($pesan);
}

if (!class_exists('ZipArchive')) {
    berhenti(500, 'Ekstensi PHP "zip" belum aktif, jadi berkas Excel belum bisa dibuat.');
}

/** Setiap unduhan dicatat: siapa, laporan apa, filter apa, berapa baris. */
function catat_unduhan(PDO $pdo, array $user, int $recordId, array $info): void
{
    $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, table_name, record_id, old_values, new_values, ip_address)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $user['id'], 'report.export', 'reports', $recordId, null,
        json_encode($info, JSON_UNESCAPED_UNICODE), $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
}

$statusReg    = ['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'];
$statusAbsen  = ['hadir' => 'Hadir', 'terlambat' => 'Terlambat', 'izin' => 'Izin', 'tidak_hadir' => 'Tidak hadir', 'belum' => 'Belum absen'];
$kodeAbsen    = ['hadir' => 'H', 'terlambat' => 'T', 'izin' => 'I', 'tidak_hadir' => 'A', 'belum' => '-'];
$dicetak      = (new DateTimeImmutable('now'))->format('d-m-Y H:i') . ' WITA';
$stamp        = (new DateTimeImmutable('now'))->format('Ymd_Hi');
$jenis        = get_str('jenis');

/** Hitung kemunculan nilai: ['a' => 3, 'b' => 1]. */
function hitung(array $values): array
{
    $out = [];
    foreach ($values as $v) {
        $out[$v] = ($out[$v] ?? 0) + 1;
    }
    return $out;
}
/** Blok ringkasan: judul, baris judul kolom, lalu pasangan (label, jumlah), diakhiri baris kosong. */
function blok(string $judul, string $kolom, array $counts): array
{
    $rows = [[['v' => $judul, 's' => 'bold']], [['v' => $kolom, 's' => 'header'], ['v' => 'Jumlah', 's' => 'header']]];
    foreach ($counts as $label => $n) {
        $rows[] = [(string) $label, (int) $n];
    }
    $rows[] = [];
    return $rows;
}

switch ($jenis) {

    // ======================== Data peserta ========================
    case 'peserta':
        $where  = [];
        $params = [];
        $prodiId = get_str('prodi');
        if ($prodiId !== '') {
            if (!ctype_digit($prodiId)) {
                berhenti(400, 'Program studi tidak valid.');
            }
            $where[]  = 'p.study_program_id = ?';
            $params[] = (int) $prodiId;
        }
        $status = get_str('status');
        if ($status !== '') {
            if (!isset($statusReg[$status])) {
                berhenti(400, 'Status tidak valid.');
            }
            $where[]  = 'p.registration_status = ?';
            $params[] = $status;
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmt = $pdo->prepare(
            "SELECT u.full_name, p.nim, u.email, p.whatsapp, sp.name AS prodi, p.gender,
                    p.province_name, p.regency_name, p.district_name, p.village_name,
                    p.interest_academic, p.interest_non_academic, p.interest_description,
                    p.registration_status, p.created_at
             FROM participants p
             JOIN users u ON u.id = p.user_id
             JOIN study_programs sp ON sp.id = p.study_program_id
             $whereSql
             ORDER BY u.full_name, p.id"
        );
        $stmt->execute($params);
        $data = $stmt->fetchAll();

        $rows = [
            [['v' => 'Data peserta PKKMB', 's' => 'title']],
            ['Dicetak', $dicetak],
            ['Jumlah peserta', count($data)],
            [],
            ['No', 'Nama', 'NIM', 'Email', 'WhatsApp', 'Program studi', 'Jenis kelamin', 'Provinsi', 'Kabupaten/kota',
             'Kecamatan', 'Kelurahan/desa', 'Minat akademik', 'Minat non akademik', 'Deskripsi minat dan bakat',
             'Status registrasi', 'Tanggal daftar'],
        ];
        $minat = $prodiCount = $genderCount = $statusCount = $provCount = [];
        foreach ($data as $i => $d) {
            $rows[] = [
                $i + 1, $d['full_name'], $d['nim'], $d['email'], $d['whatsapp'], $d['prodi'],
                $d['gender'] === 'L' ? 'Laki-laki' : 'Perempuan',
                $d['province_name'], $d['regency_name'], $d['district_name'], $d['village_name'],
                $d['interest_academic'] ? 'Ya' : 'Tidak', $d['interest_non_academic'] ? 'Ya' : 'Tidak',
                $d['interest_description'], $statusReg[$d['registration_status']] ?? $d['registration_status'],
                $d['created_at'],
            ];
            $prodiCount[]  = $d['prodi'];
            $genderCount[] = $d['gender'] === 'L' ? 'Laki-laki' : 'Perempuan';
            $statusCount[] = $statusReg[$d['registration_status']] ?? $d['registration_status'];
            $provCount[]   = $d['province_name'] ?? 'Belum diisi';
            $a = (int) $d['interest_academic'];
            $n = (int) $d['interest_non_academic'];
            $minat[] = $a && $n ? 'Keduanya' : ($a ? 'Akademik saja' : ($n ? 'Non akademik saja' : 'Belum diisi'));
        }

        $ringkas = array_merge(
            [[['v' => 'Ringkasan data peserta', 's' => 'title']], ['Dicetak', $dicetak], ['Jumlah peserta', count($data)], []],
            blok('Status registrasi', 'Status', hitung($statusCount)),
            blok('Program studi', 'Program studi', hitung($prodiCount)),
            blok('Jenis kelamin', 'Jenis kelamin', hitung($genderCount)),
            blok('Minat dan bakat', 'Kelompok', hitung($minat)),
            blok('Provinsi asal', 'Provinsi', hitung($provCount))
        );

        $x = new SimpleXlsx();
        $x->addSheet('Peserta', $rows, ['header_row' => 5, 'widths' => [5, 28, 14, 28, 16, 30, 14, 20, 24, 20, 22, 10, 12, 50, 16, 20]]);
        $x->addSheet('Ringkasan', $ringkas, ['widths' => [28, 12]]);

        catat_unduhan($pdo, $user, 0, ['jenis' => 'peserta', 'prodi' => $prodiId, 'status' => $status, 'baris' => count($data)]);
        $x->download('peserta_' . $stamp . '.xlsx');

    // ======================== Rekap satu sesi ========================
    case 'sesi':
        $sid = get_str('session_id');
        if (!ctype_digit($sid)) {
            berhenti(400, 'Sesi tidak valid.');
        }
        $stmt = $pdo->prepare(
            'SELECT s.id, s.name, s.start_at, s.end_at, e.name AS event_name, l.name AS lokasi, l.radius_m
             FROM attendance_sessions s
             JOIN events e ON e.id = s.event_id
             JOIN locations l ON l.id = s.location_id
             WHERE s.id = ?'
        );
        $stmt->execute([(int) $sid]);
        $s = $stmt->fetch();
        if (!$s) {
            berhenti(404, 'Sesi tidak ditemukan.');
        }

        $stmt = $pdo->prepare(
            "SELECT u.full_name, p.nim, sp.name AS prodi, r.status, r.checked_in_at, r.distance_m, r.accuracy_m, r.note
             FROM participants p
             JOIN users u ON u.id = p.user_id
             JOIN study_programs sp ON sp.id = p.study_program_id
             LEFT JOIN attendance_records r ON r.session_id = ? AND r.participant_id = p.id
             WHERE p.registration_status = 'verified' OR r.id IS NOT NULL
             ORDER BY u.full_name, p.id"
        );
        $stmt->execute([$s['id']]);
        $data = $stmt->fetchAll();

        $start = new DateTimeImmutable($s['start_at']);
        $end   = new DateTimeImmutable($s['end_at']);
        $rows = [
            [['v' => 'Rekap absensi', 's' => 'title']],
            ['Kegiatan', $s['event_name']],
            ['Sesi', $s['name']],
            ['Tanggal', tanggal_id($start->format('Y-m-d'))],
            ['Waktu', $start->format('H:i') . ' - ' . $end->format('H:i')],
            ['Lokasi', $s['lokasi'] . ' (radius ' . rtrim(rtrim($s['radius_m'], '0'), '.') . ' m)'],
            ['Dicetak', $dicetak],
            [],
            ['No', 'Nama', 'NIM', 'Program studi', 'Status', 'Waktu absen', 'Jarak (m)', 'Akurasi (m)', 'Keterangan'],
        ];
        $perProdi = [];
        $total    = array_fill_keys(array_keys($statusAbsen), 0);
        foreach ($data as $i => $d) {
            $st = $d['status'] ?? 'belum';
            $rows[] = [
                $i + 1, $d['full_name'], $d['nim'], $d['prodi'], $statusAbsen[$st] ?? $st,
                $d['checked_in_at'] ? substr($d['checked_in_at'], 11, 5) : null,
                $d['distance_m'] !== null ? (float) $d['distance_m'] : null,
                $d['accuracy_m'] !== null ? (float) $d['accuracy_m'] : null,
                $d['note'],
            ];
            $total[$st] = ($total[$st] ?? 0) + 1;
            $perProdi[$d['prodi']] = $perProdi[$d['prodi']] ?? array_fill_keys(array_keys($statusAbsen), 0);
            $perProdi[$d['prodi']][$st]++;
        }

        $ringkas = [
            [['v' => 'Ringkasan sesi', 's' => 'title']],
            ['Kegiatan', $s['event_name']], ['Sesi', $s['name']], ['Dicetak', $dicetak], [],
            [['v' => 'Status', 's' => 'header'], ['v' => 'Jumlah', 's' => 'header']],
        ];
        foreach ($statusAbsen as $k => $label) {
            $ringkas[] = [$label, $total[$k]];
        }
        $ringkas[] = [['v' => 'Total', 's' => 'bold'], ['v' => array_sum($total), 's' => 'bold']];
        $ringkas[] = [];
        $ringkas[] = array_merge([['v' => 'Program studi', 's' => 'header']],
            array_map(fn($l) => ['v' => $l, 's' => 'header'], array_values($statusAbsen)), [['v' => 'Total', 's' => 'header']]);
        ksort($perProdi);
        foreach ($perProdi as $prodi => $c) {
            $ringkas[] = array_merge([$prodi], array_values($c), [array_sum($c)]);
        }

        $x = new SimpleXlsx();
        $x->addSheet('Rekap', $rows, ['header_row' => 9, 'widths' => [5, 28, 14, 30, 14, 12, 11, 12, 44]]);
        $x->addSheet('Ringkasan', $ringkas, ['widths' => [30, 12, 12, 12, 12, 12, 10]]);

        catat_unduhan($pdo, $user, (int) $s['id'], ['jenis' => 'sesi', 'sesi' => $s['name'], 'baris' => count($data)]);
        $x->download('rekap-sesi-' . (int) $s['id'] . '_' . $stamp . '.xlsx');

    // ======================== Kehadiran satu kegiatan ========================
    case 'kegiatan':
        $eid = get_str('event_id');
        if (!ctype_digit($eid)) {
            berhenti(400, 'Kegiatan tidak valid.');
        }
        $stmt = $pdo->prepare('SELECT id, name, event_date, venue_text FROM events WHERE id = ?');
        $stmt->execute([(int) $eid]);
        $ev = $stmt->fetch();
        if (!$ev) {
            berhenti(404, 'Kegiatan tidak ditemukan.');
        }

        $stmt = $pdo->prepare('SELECT id, name, start_at, end_at FROM attendance_sessions WHERE event_id = ? ORDER BY start_at, id');
        $stmt->execute([$ev['id']]);
        $sesiList = $stmt->fetchAll();
        if (!$sesiList) {
            berhenti(404, 'Kegiatan ini belum punya sesi absensi.');
        }

        // Status tiap (peserta, sesi): $map[peserta][sesi] = status
        $stmt = $pdo->prepare(
            'SELECT r.participant_id, r.session_id, r.status
             FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id WHERE s.event_id = ?'
        );
        $stmt->execute([$ev['id']]);
        $map = [];
        foreach ($stmt->fetchAll() as $r) {
            $map[$r['participant_id']][$r['session_id']] = $r['status'];
        }

        $stmt = $pdo->prepare(
            "SELECT p.id, u.full_name, p.nim, sp.name AS prodi
             FROM participants p
             JOIN users u ON u.id = p.user_id
             JOIN study_programs sp ON sp.id = p.study_program_id
             WHERE p.registration_status = 'verified'
                OR EXISTS (SELECT 1 FROM attendance_records r JOIN attendance_sessions s ON s.id = r.session_id
                           WHERE s.event_id = ? AND r.participant_id = p.id)
             ORDER BY u.full_name, p.id"
        );
        $stmt->execute([$ev['id']]);
        $peserta = $stmt->fetchAll();

        $jumlahSesi = count($sesiList);
        $kepala = ['No', 'Nama', 'NIM', 'Program studi'];
        foreach ($sesiList as $s) {
            $kepala[] = $s['name'] . ' (' . (new DateTimeImmutable($s['start_at']))->format('d/m H:i') . ')';
        }
        $kepala = array_merge($kepala, ['Hadir', 'Terlambat', 'Izin', 'Tidak hadir', 'Belum', '% Kehadiran']);

        $rows = [
            [['v' => 'Kehadiran kegiatan', 's' => 'title']],
            ['Kegiatan', $ev['name']],
            ['Tanggal', tanggal_id($ev['event_date'])],
            ['Tempat', $ev['venue_text']],
            ['Dicetak', $dicetak],
            ['Keterangan', 'H = hadir, T = terlambat, I = izin, A = tidak hadir, - = belum ada catatan. % Kehadiran = (hadir + terlambat) / jumlah sesi.'],
            [],
            $kepala,
        ];
        $perSesi = [];   // ringkasan per sesi
        foreach ($sesiList as $s) {
            $perSesi[$s['id']] = array_fill_keys(array_keys($statusAbsen), 0);
        }
        $perProdi = [];
        foreach ($peserta as $i => $p) {
            $row = [$i + 1, $p['full_name'], $p['nim'], $p['prodi']];
            $c   = array_fill_keys(array_keys($statusAbsen), 0);
            foreach ($sesiList as $s) {
                $st = $map[$p['id']][$s['id']] ?? 'belum';
                $row[] = $kodeAbsen[$st];
                $c[$st]++;
                $perSesi[$s['id']][$st]++;
            }
            $persen = ($c['hadir'] + $c['terlambat']) / $jumlahSesi;
            $row = array_merge($row, [$c['hadir'], $c['terlambat'], $c['izin'], $c['tidak_hadir'], $c['belum'], ['v' => $persen, 's' => 'percent']]);
            $rows[] = $row;

            $perProdi[$p['prodi']]['n']   = ($perProdi[$p['prodi']]['n'] ?? 0) + 1;
            $perProdi[$p['prodi']]['sum'] = ($perProdi[$p['prodi']]['sum'] ?? 0.0) + $persen;
        }

        $ringkas = [
            [['v' => 'Ringkasan kegiatan', 's' => 'title']],
            ['Kegiatan', $ev['name']], ['Jumlah sesi', $jumlahSesi], ['Jumlah peserta', count($peserta)], ['Dicetak', $dicetak], [],
            array_merge([['v' => 'Sesi', 's' => 'header']], array_map(fn($l) => ['v' => $l, 's' => 'header'], array_values($statusAbsen)),
                [['v' => '% Hadir (hadir + terlambat)', 's' => 'header']]),
        ];
        foreach ($sesiList as $s) {
            $c = $perSesi[$s['id']];
            $totalSesi = array_sum($c);
            $ringkas[] = array_merge([$s['name']], array_values($c),
                [['v' => $totalSesi ? ($c['hadir'] + $c['terlambat']) / $totalSesi : 0.0, 's' => 'percent']]);
        }
        $ringkas[] = [];
        $ringkas[] = [['v' => 'Program studi', 's' => 'header'], ['v' => 'Peserta', 's' => 'header'], ['v' => 'Rata-rata % kehadiran', 's' => 'header']];
        ksort($perProdi);
        foreach ($perProdi as $prodi => $v) {
            $ringkas[] = [$prodi, $v['n'], ['v' => $v['sum'] / $v['n'], 's' => 'percent']];
        }

        $widths = array_merge([5, 28, 14, 30], array_fill(0, $jumlahSesi, 18), [8, 10, 8, 12, 8, 13]);
        $x = new SimpleXlsx();
        $x->addSheet('Kehadiran', $rows, ['header_row' => 8, 'widths' => $widths]);
        $x->addSheet('Ringkasan', $ringkas, ['widths' => [30, 10, 10, 10, 12, 12, 26]]);

        catat_unduhan($pdo, $user, (int) $ev['id'], ['jenis' => 'kegiatan', 'kegiatan' => $ev['name'], 'sesi' => $jumlahSesi, 'baris' => count($peserta)]);
        $x->download('kehadiran-kegiatan-' . (int) $ev['id'] . '_' . $stamp . '.xlsx');

    default:
        berhenti(400, 'Jenis laporan tidak dikenal.');
}
