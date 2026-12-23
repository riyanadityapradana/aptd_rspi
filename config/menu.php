<?php
require_once __DIR__ . '/sarpras_navigation.php';
function aptd_get_menu_definitions()
{
$menuKunjunganRalan = [
    [
        ['page' => 'kunjungan_data_ralan', 'label' => 'Kunjungan Pasien Rawat Jalan'],
        ['page' => 'kunjungan_data_perkab_ralan', 'label' => 'Kunjungan Pasien Rawat Jalan Perkab'],
        ['page' => 'kunjungan_data_per_minggu', 'label' => 'Kunjungan Pasien Rawat Jalan Per Minggu'],
        ['page' => 'top_10_poli_ralan', 'label' => 'Top 10 Poliklinik Pasien Tertinggi'],
    ],
    [
        ['page' => 'kunjungan_data_blmSEP', 'label' => 'Kunjungan Pasien Rawat Jalan Belum SEP'],
        ['page' => 'kunjungan_data_sdhSEP', 'label' => 'Kunjungan Pasien Rawat Jalan Sudah SEP'],
        // AR-171: menu kepatuhan BPJS lama disembunyikan sementara.
        // Ubah visible menjadi true untuk menampilkannya kembali tanpa mengubah route/fitur.
        ['page' => 'waktu_tunggu_poli_ralan', 'label' => 'Waktu Tunggu Poli BPJS', 'visible' => false],
        ['page' => 'waktu_tunggu_registrasi_perawat_ralan', 'label' => 'Waktu Tunggu Registrasi ke Perawat BPJS', 'visible' => false],
        ['page' => 'evaluasi_task4_bpjs', 'label' => 'Evaluasi Task ID 4 BPJS', 'visible' => false],
        ['page' => 'evaluasi_task4_terawal_bpjs', 'label' => 'Indikator Kesesuaian Jadwal (Task 4 Terawal)'],
        ['page' => 'indikator_waktu_tunggu_poli_task_2_5', 'label' => 'Indikator Waktu Tunggu Poli (Task ID 2-5)'],
    ],
    [
        ['page' => 'kunjungan_data_berdasarkanusia_ralan', 'label' => 'Kunjungan Pasien Rawat Jalan Berdasarkan Usia'],
        ['page' => 'kunjungan_data_kecamatan_ralan', 'label' => 'Kunjungan Pasien Rawat Jalan Berdasarkan Kecamatan'],
    ],
];

$menuKunjunganRanap = [
    [
        ['page' => 'kunjungan_data_perkamar_ranap', 'label' => 'Kunjungan Pasien Rawat Inap Perkamar'],
        ['page' => 'kunjungan_data_harian_ranap', 'label' => 'Kunjungan Pasien Rawat Inap Harian'],
        ['page' => 'kunjungan_data_perkelas_bayar_ranap', 'label' => 'Tarikan Rawat Inap Per Jenis Kelas'],
        ['page' => 'top_10_kamar_ranap', 'label' => 'Top 10 Kamar Pasien Tertinggi'],
    ],
    [
        ['page' => 'kunjungan_data_blmSEP', 'label' => 'Kunjungan Pasien Rawat Inap Belum SEP'],
        ['page' => 'kunjungan_data_sdhSEP', 'label' => 'Kunjungan Pasien Rawat Inap Sudah SEP'],
    ],
    [
        ['page' => 'kunjungan_data_berdasarkanusia_ranap', 'label' => 'Kunjungan Pasien Rawat Inap Berdasarkan Usia'],
        ['page' => 'kunjungan_usia_ranap_gizi', 'label' => 'Kunjungan Rawat Inap Berdasarkan Usia (Gizi)'],
        ['page' => 'kunjungan_data_kecamatan_ranap', 'label' => 'Kunjungan Pasien Rawat Inap Berdasarkan Kecamatan'],
    ],
];

$menuPenyakit = [
    [
        ['page' => '10_penyakit_bedah_ralan', 'label' => '10 Penyakit Bedah Tertinggi Rawat Jalan'],
        ['page' => '10_penyakit_non_bedah_ralan', 'label' => '10 Penyakit Non Bedah Tertinggi Rawat Jalan'],
    ],
    [
        ['page' => '10_penyakit_ranap', 'label' => '10 Penyakit Tertinggi Rawat Inap'],
        ['page' => '10_penyakit_bedah_ranap', 'label' => '10 Penyakit Bedah Tertinggi Rawat Inap'],
        ['page' => '10_penyakit_non_bedah_ranap', 'label' => '10 Penyakit Non Bedah Tertinggi Rawat Inap'],
    ],
    [
        ['page' => 'data_pasien_kode_penyakit_bedah_ralan', 'label' => 'Data Pasien Kode Penyakit Bedah Ralan'],
        ['page' => 'data_pasien_kode_penyakit_non_bedah_ralan', 'label' => 'Data Pasien Kode Penyakit Non Bedah Ralan'],
        ['page' => 'data_pasien_kode_penyakit_bedah_ranap', 'label' => 'Data Pasien Kode Penyakit Bedah Ranap'],
        ['page' => 'data_pasien_kode_penyakit_non_bedah_ranap', 'label' => 'Data Pasien Kode Penyakit Non Bedah Ranap'],
        ['page' => 'kode_penyakit_ab_ranap', 'label' => 'Rekap Kode Penyakit A/B Rawat Inap'],
    ],
];

$menuDataKlinis = [
    [
        ['page' => '10_penyakit_ralan', 'label' => '10 Besar Penyakit Rawat Jalan'],
        ['page' => '10_penyakit_ralan_perpoli', 'label' => '10 Besar Penyakit Rawat Jalan Perpoli'],
        ['page' => '10_penyakit_ugd_ponek', 'label' => '10 Penyakit Terbanyak UGD & Ponek'],
        ['page' => 'laporan_bulanan_hais', 'label' => 'Laporan Bulanan Data HAIs'],
        ['page' => 'diare_data', 'label' => 'Data Pasien Diagnosa Diare'],
        ['page' => 'adime_gizi', 'label' => 'Monitoring ADIME Gizi Rawat Inap'],
        ['page' => 'rekap_pasien_prmrj', 'label' => 'Rekap Pasien PRMRJ'],
        ['page' => 'rekap_ranap_operasi', 'label' => 'Rekap Pasien Rawat Inap dengan Tindakan Operasi'],
    ],
    [
        ['page' => 'rekap_tindakan_lab', 'label' => 'Rekap Tindakan Pemeriksaan Laboratorium'],
        ['page' => 'rekap_tindakan_radiologi', 'label' => 'Rekap Tindakan Pemeriksaan Radiologi'],
        ['page' => 'rekap_tindakan_operasi', 'label' => 'Rekap Tindakan Operasi/Bedah'],
    ],
];

$menuDataNonKlinis = [
    [
        ['page' => 'data_vaksinasi_haji', 'label' => 'Data Vaksinasi Haji'],
        ['page' => 'rekap_resep_fornas_non_fornas', 'label' => 'Rekap Item Obat Formularium'],
        ['page' => 'top_10_dokter_pasien', 'label' => 'Top 10 Dokter Paling Banyak Pasien'],
        ['page' => 'pasien_rujukan_masuk_keluar', 'label' => 'Pasien Rujukan Masuk / Keluar'],
        ['page' => 'data_rujukan_keluar', 'label' => 'Data Rujukan Keluar'],
        ['page' => 'kunjungan_wilayah_visual', 'label' => 'Kunjungan Berdasarkan Kecamatan/Kabupaten'],
        ['page' => 'kunjungan_kecamatan_mingguan_ralan', 'label' => 'Kunjungan Ralan Per Minggu Berdasarkan Kecamatan'],
        ['page' => 'kunjungan_kecamatan_mingguan_ranap', 'label' => 'Kunjungan Ranap Per Minggu Berdasarkan Kecamatan'],
    ],
    [
        ['page' => 'laporan_keuangan_ranap', 'label' => 'Laporan Keuangan Rawat Inap'],
        ['page' => 'laporan_keuangan_ralan', 'label' => 'Laporan Keuangan Rawat Jalan'],
    ],
    [
        ['page' => 'kunjungan_data_perpoli', 'label' => 'Kunjungan Rawat Jalan Perpoli'],
        ['page' => 'kunjungan_data_igd', 'label' => 'Kunjungan UGD & Ponek'],
    ],
    [
        ['page' => 'indikator_rawat_inap', 'label' => 'Dashboard BOR, LOS, TOI, BTO'],
        ['page' => 'readme_indikator_rawat_inap', 'label' => 'README BOR, LOS, TOI, BTO'],
    ],
];

$menuSirs = [
    [
        ['page' => 'rl32_ranap', 'label' => 'RL 3.2 Ranap'],
        ['page' => 'rl34_pengunjung', 'label' => 'RL 3.4 Rekapitulasi Pengunjung'],
    ],
];

$menuAdmin = [
    [
        ['page' => 'users_admin', 'label' => 'CRUD User'],
    ],
];

$menuInput = [
    [
        ['page' => 'cuti_dashboard', 'label' => 'Dashboard Pengajuan Cuti'],
        ['page' => 'input_data_claim', 'label' => 'Input Data Claim'],
        ['page' => 'diagnosa_awal_sementara_ranap', 'label' => 'Input Diagnosa Awal'],
    ],
];
    return [
        'menuKunjunganRalan' => $menuKunjunganRalan,
        'menuKunjunganRanap' => $menuKunjunganRanap,
        'menuPenyakit' => $menuPenyakit,
        'menuDataKlinis' => $menuDataKlinis,
        'menuDataNonKlinis' => $menuDataNonKlinis,
        'menuSirs' => $menuSirs,
        'menuAdmin' => $menuAdmin,
        'menuInput' => $menuInput,
        'menuSarpras' => [[['page' => 'sarpras', 'label' => 'Penunjang Sarana & Prasarana']]],
    ];
}

function aptd_menu_sections()
{
    return [
        'menuKunjunganRalan' => ['Kunjungan Rawat Jalan', 'calendar'],
        'menuKunjunganRanap' => ['Kunjungan Rawat Inap', 'bed'],
        'menuPenyakit' => ['Master Penyakit', 'list-alt'],
        'menuDataKlinis' => ['Data Klinis', 'heart'],
        'menuDataNonKlinis' => ['Data Non Klinis', 'folder-open'],
        'menuInput' => ['Input Data', 'pencil'],
        'menuSarpras' => ['Penunjang Sarana & Prasarana', 'wrench'],
        'menuSirs' => ['SIRS 6.3', 'stats'],
        'menuAdmin' => ['Administrasi', 'cog'],
    ];
}

function aptd_shell_html($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function aptd_visible_menu_sections($level)
{
    $sections = [];
    $definitions = aptd_get_menu_definitions();
    foreach (aptd_menu_sections() as $key => [$label, $icon]) {
        $items = [];
        if ($key === 'menuSarpras') {
            $items = aptd_sarpras_navigation_items($level);
            if ($items) { $sections[$key] = ['label' => $label, 'icon' => $icon, 'items' => $items]; }
            continue;
        }
        foreach ($definitions[$key] as $group) {
            foreach ($group as $item) {
                if (($item['visible'] ?? true) && aptd_can_access($level, $item['page'])) {
                    $items[$item['page']] = $item;
                }
            }
        }
        if ($items) {
            $sections[$key] = ['label' => $label, 'icon' => $icon, 'items' => $items];
        }
    }
    return $sections;
}
