<?php
require_once __DIR__ . '/menu.php';
require_once __DIR__ . '/user_status.php';
require_once __DIR__ . '/user_access.php';
function aptd_get_routes()
{
    return [
        'beranda' => 'page/beranda.php',
        'sarpras' => 'page/t_sarpras/content.php',
        'cuti_dashboard' => 'page/t_cuti/dashboard.php',
        'diare_data' => 'page/t_diare/diare_data.php',
        'export_diare' => 'page/t_diare/export_diare.php',
        'adime_gizi' => 'page/t_gizi/adime_gizi.php',
        'export_adime_gizi' => 'page/t_gizi/export_adime_gizi.php',
        'kunjungan_usia_ranap_gizi' => 'page/t_gizi/kunjungan_data_berdasarkanusia_ranap_gizi.php',
        'export_kunjungan_usia_ranap_gizi' => 'page/t_gizi/export_kunjungan_usia_ranap_gizi.php',
        'rekap_resep_fornas_non_fornas' => 'page/t_non_klinis/farmasi/rekap_resep_fornas_non_fornas.php',
        'export_rekap_resep_fornas_pdf' => 'page/t_non_klinis/farmasi/export_rekap_resep_fornas_pdf.php',
        'data_vaksinasi_haji' => 'page/t_non_klinis/vaksinasi/data_vaksinasi_haji.php',
        'export_vaksinasi_haji_pdf' => 'page/t_non_klinis/vaksinasi/export_vaksinasi_haji_pdf.php',

        'kunjungan_data_ralan' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_ralan.php',
        'kunjungan_data_perpoli' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_perpoli.php',
        'kunjungan_data_igd' => 'page/t_non_klinis/kunjungan_data_igd.php',
        'kunjungan_data_per_minggu' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_per_minggu.php',
        'top_10_poli_ralan' => 'page/t_kunjungan/rawat_jalan/top_10_poli_ralan.php',
        'waktu_tunggu_poli_ralan' => 'page/t_kunjungan/rawat_jalan/waktu_tunggu_poli_ralan.php',
        'waktu_tunggu_registrasi_perawat_ralan' => 'page/t_kunjungan/rawat_jalan/waktu_tunggu_registrasi_perawat_ralan.php',
        'evaluasi_task4_bpjs' => 'page/t_kunjungan/rawat_inap/evaluasi_task4_bpjs.php',
        'export_evaluasi_task4_bpjs' => 'page/t_kunjungan/rawat_inap/export_evaluasi_task4_bpjs.php',
        'evaluasi_task4_terawal_bpjs' => 'page/t_kunjungan/rawat_inap/evaluasi_task4_terawal_bpjs.php',
        'export_evaluasi_task4_terawal_bpjs' => 'page/t_kunjungan/rawat_inap/export_evaluasi_task4_terawal_bpjs.php',
        'indikator_waktu_tunggu_poli_task_2_5' => 'page/t_kunjungan/rawat_jalan/indikator_waktu_tunggu_poli_task_2_5.php',
        'export_indikator_waktu_tunggu_poli_task_2_5' => 'page/t_kunjungan/rawat_jalan/export_indikator_waktu_tunggu_poli_task_2_5.php',
        'export_kunjungan' => 'page/t_kunjungan/rawat_jalan/export_kunjungan.php',
        'export_kunjungan_igd' => 'page/t_non_klinis/export_kunjungan_igd.php',
        'export_kunjungan_ralan' => 'page/t_kunjungan/rawat_jalan/export_kunjungan_ralan.php',
        'export_kunjungan_per_minggu' => 'page/t_kunjungan/rawat_jalan/export_kunjungan_per_minggu.php',
        'kunjungan_data_perkab_ralan' => 'page/t_kunjungan_perkab/rawat_jalan/kunjungan_ralan_perkab.php',
        'export_kunjungan_perkab' => 'page/t_kunjungan_perkab/rawat_jalan/export_kunjungan_perkab.php',
        'export_blmSEP' => 'page/t_kunjungan/export_t_kunjungan_lanjutan.php',
        'export_sdhSEP' => 'page/t_kunjungan/export_t_kunjungan_lanjutan.php',
        'export_top_10_poli_ralan' => 'page/t_kunjungan/export_t_kunjungan_lanjutan.php',
        'kunjungan_data_blmSEP' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_blmSEP.php',
        'kunjungan_data_sdhSEP' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_sdhSEP.php',
        'kunjungan_data_berdasarkanusia_ralan' => 'page/t_kunjungan_berdasarkan_usia/rawat_jalan/kunjungan_data_berdasarkanusia_ralan.php',
        'export_kunjungan_usia' => 'page/t_kunjungan_berdasarkan_usia/rawat_jalan/export_kunjungan_usia.php',
        'kunjungan_data_kecamatan_ralan' => 'page/t_kunjungan/rawat_jalan/kunjungan_data_kecamatan_ralan.php',
        'kunjungan_kecamatan_mingguan_ralan' => 'page/t_non_klinis/rawat_jalan/kunjungan_kecamatan_mingguan_ralan.php',
        'export_kunjungan_kecamatan_ralan' => 'page/t_kunjungan/rawat_jalan/export_kunjungan_kecamatan_ralan.php',

        'kunjungan_data_perkamar_ranap' => 'page/t_kunjungan/rawat_inap/kunjungan_data_perkamar_ranap.php',
        'kunjungan_data_harian_ranap' => 'page/t_kunjungan/rawat_inap/kunjungan_data_harian_ranap.php',
        'kunjungan_data_perkelas_bayar_ranap' => 'page/t_kunjungan/rawat_inap/kunjungan_data_perkelas_bayar_ranap.php',
        'top_10_kamar_ranap' => 'page/t_kunjungan/rawat_inap/top_10_kamar_ranap.php',
        'kunjungan_data_berdasarkanusia_ranap' => 'page/t_kunjungan_berdasarkan_usia/rawat_inap/kunjungan_data_berdasarkanusia_ranap.php',
        'kunjungan_data_kecamatan_ranap' => 'page/t_kunjungan/rawat_inap/kunjungan_data_kecamatan_ranap.php',
        'kunjungan_kecamatan_mingguan_ranap' => 'page/t_non_klinis/rawat_inap/kunjungan_kecamatan_mingguan_ranap.php',
        'export_kunjungan_kecamatan_ranap' => 'page/t_kunjungan/rawat_inap/export_kunjungan_kecamatan_ranap.php',

        '10_penyakit_ralan' => 'page/t_klinis/t_10_penyakit/rawat_jalan/10_penyakit_ralan.php',
        '10_penyakit_ralan_perpoli' => 'page/t_klinis/t_10_penyakit/rawat_jalan/10_penyakit_ralan_perpoli.php',
        '10_penyakit_ugd_ponek' => 'page/t_klinis/t_10_penyakit/10_penyakit_ugd_ponek.php',
        'export_10_penyakit_ugd_ponek' => 'page/t_klinis/t_10_penyakit/export_10_penyakit_ugd_ponek.php',
        'laporan_bulanan_hais' => 'page/t_klinis/hais/laporan_bulanan_hais.php',
        'export_laporan_bulanan_hais' => 'page/t_klinis/hais/export_laporan_bulanan_hais.php',
        '10_penyakit_bedah_ralan' => 'page/t_klinis/t_10_penyakit/rawat_jalan/10_penyakit_bedah_ralan.php',
        '10_penyakit_non_bedah_ralan' => 'page/t_klinis/t_10_penyakit/rawat_jalan/10_penyakit_non_bedah_ralan.php',
        '10_penyakit_ranap' => 'page/t_klinis/t_10_penyakit/rawat_inap/10_penyakit_ranap.php',
        '10_penyakit_bedah_ranap' => 'page/t_klinis/t_10_penyakit/rawat_inap/10_penyakit_bedah_ranap.php',
        '10_penyakit_non_bedah_ranap' => 'page/t_klinis/t_10_penyakit/rawat_inap/10_penyakit_non_bedah_ranap.php',
        'data_pasien_kode_penyakit_bedah_ralan' => 'page/t_klinis/t_kode_penyakit/rawat_jalan/data_pasien_kode_penyakit_bedah_ralan.php',
        'data_pasien_kode_penyakit_non_bedah_ralan' => 'page/t_klinis/t_kode_penyakit/rawat_jalan/data_pasien_kode_penyakit_non_bedah_ralan.php',
        'export_kode_penyakit' => 'page/t_klinis/t_kode_penyakit/export_kode_penyakit.php',
        'data_pasien_kode_penyakit_bedah_ranap' => 'page/t_klinis/t_kode_penyakit/rawat_inap/data_pasien_kode_penyakit_bedah_ranap.php',
        'data_pasien_kode_penyakit_non_bedah_ranap' => 'page/t_klinis/t_kode_penyakit/rawat_inap/data_pasien_kode_penyakit_non_bedah_ranap.php',
        'kode_penyakit_ab_ranap' => 'page/t_klinis/t_kode_penyakit/rawat_inap/kode_penyakit_ab_ranap.php',
        'export_kode_penyakit_ab_ranap' => 'page/t_klinis/t_kode_penyakit/rawat_inap/export_kode_penyakit_ab_ranap.php',
        'diagnosa_awal_sementara_ranap' => 'page/t_klinis/diagnosa_awal_sementara_ranap.php',
        'rekap_pasien_prmrj' => 'page/t_klinis/rekap_pasien_prmrj.php',
        'rekap_ranap_operasi' => 'page/t_klinis/rekap_ranap_operasi.php',
        'export_rekap_ranap_operasi' => 'page/t_klinis/export_rekap_ranap_operasi.php',
        'rekap_pasien_prmrj_detail' => 'page/t_klinis/rekap_pasien_prmrj_detail.php',
        'export_rekap_pasien_prmrj_pdf' => 'page/t_klinis/export_rekap_pasien_prmrj_pdf.php',

        'top_10_dokter_pasien' => 'page/t_non_klinis/umum/top_10_dokter_pasien.php',
        'indikator_rawat_inap' => 'page/t_non_klinis/indikator_rawat_inap.php',
        'bor_rawat_inap' => 'page/t_non_klinis/bor_rawat_inap.php',
        'los_klinis_rawat_inap' => 'page/t_non_klinis/los_rawat_inap.php',
        'toi_rawat_inap' => 'page/t_non_klinis/toi_rawat_inap.php',
        'bto_rawat_inap' => 'page/t_non_klinis/bto_rawat_inap.php',
        'readme_indikator_rawat_inap' => 'page/t_non_klinis/readme_indikator_rawat_inap.php',
        'rekap_tindakan_operasi' => 'page/t_non_klinis/tindakan_operasi/rekap_tindakan_operasi.php',
        'rekap_tindakan_lab' => 'page/t_non_klinis/laboratorium/rekap_tindakan_lab.php',
        'rekap_tindakan_radiologi' => 'page/t_non_klinis/radiologi/rekap_tindakan_radiologi.php',
        'pasien_rujukan_masuk_keluar' => 'page/t_non_klinis/umum/pasien_rujukan_masuk_keluar.php',
        'data_rujukan_keluar' => 'page/t_non_klinis/umum/data_rujukan_keluar.php',
        'kunjungan_wilayah_visual' => 'page/t_non_klinis/wilayah/kunjungan_wilayah_visual.php',
        'laporan_keuangan_ranap' => 'page/t_non_klinis/keuangan/laporan_keuangan_ranap.php',
        'laporan_keuangan_ralan' => 'page/t_non_klinis/keuangan/laporan_keuangan_ralan.php',
        'input_data_claim' => 'page/t_non_klinis/keuangan/input_data_claim.php',
        'export_laporan_keuangan_ranap' => 'page/t_non_klinis/keuangan/export_laporan_keuangan_ranap.php',
        'export_laporan_keuangan_ralan' => 'page/t_non_klinis/keuangan/export_laporan_keuangan_ralan.php',
        'rl32_ranap' => 'page/t_rl_32/rl_32_ranap.php',
        'rl34_pengunjung' => 'page/t_rl_34/rl_34_pengunjung.php',
        'users_admin' => 'page/t_admin/users.php',
    ];
}

function aptd_get_access_map()
{
    $accessMap = [
        'admin' => ['*'],
        'manajemen' => [
            'beranda', 'kunjungan_data_ralan', 'kunjungan_data_perpoli', 'kunjungan_data_igd', 'kunjungan_data_per_minggu', 'top_10_poli_ralan',
            'kunjungan_data_perkab_ralan', 'kunjungan_data_berdasarkanusia_ralan', 'export_kunjungan_usia', 'kunjungan_data_kecamatan_ralan', 'kunjungan_kecamatan_mingguan_ralan', 'export_kunjungan_kecamatan_ralan',
            'kunjungan_data_perkamar_ranap', 'kunjungan_data_harian_ranap', 'kunjungan_data_perkelas_bayar_ranap', 'top_10_kamar_ranap', 'kunjungan_data_berdasarkanusia_ranap', 'kunjungan_data_kecamatan_ranap', 'kunjungan_kecamatan_mingguan_ranap', 'export_kunjungan_kecamatan_ranap',
            'export_kunjungan', 'export_kunjungan_igd', 'export_kunjungan_ralan', 'export_kunjungan_per_minggu', 'export_kunjungan_perkab', 'export_top_10_poli_ralan', 'export_kunjungan_perkamar_usia_ranap', 'export_kunjungan_harian_ranap', 'export_kunjungan_perkelas_bayar_ranap', 'export_top_10_kamar_ranap',
            '10_penyakit_ralan', '10_penyakit_ralan_perpoli', '10_penyakit_ugd_ponek', 'export_10_penyakit_ugd_ponek', 'laporan_bulanan_hais', 'export_laporan_bulanan_hais', '10_penyakit_bedah_ralan', '10_penyakit_non_bedah_ralan',
            '10_penyakit_ranap', '10_penyakit_bedah_ranap', '10_penyakit_non_bedah_ranap',
            'data_pasien_kode_penyakit_bedah_ralan', 'data_pasien_kode_penyakit_non_bedah_ralan', 'data_pasien_kode_penyakit_bedah_ranap', 'data_pasien_kode_penyakit_non_bedah_ranap', 'kode_penyakit_ab_ranap', 'export_kode_penyakit_ab_ranap', 'export_kode_penyakit',
            'rekap_pasien_prmrj', 'rekap_pasien_prmrj_detail', 'export_rekap_pasien_prmrj_pdf',
            'data_rujukan_keluar',
            'top_10_dokter_pasien', 'indikator_rawat_inap', 'bor_rawat_inap', 'los_klinis_rawat_inap', 'toi_rawat_inap', 'bto_rawat_inap', 'readme_indikator_rawat_inap', 'rekap_tindakan_operasi', 'rekap_tindakan_lab', 'rekap_tindakan_radiologi', 'pasien_rujukan_masuk_keluar', 'kunjungan_wilayah_visual', 'laporan_keuangan_ranap', 'export_laporan_keuangan_ranap', 'laporan_keuangan_ralan', 'export_laporan_keuangan_ralan',
        ],
        'kepegawaian' => [
            'beranda', 'kunjungan_data_ralan', 'kunjungan_data_perpoli', 'kunjungan_data_per_minggu', 'top_10_poli_ralan',
            'kunjungan_data_berdasarkanusia_ralan', 'export_kunjungan_usia', 'kunjungan_data_perkamar_ranap', 'kunjungan_data_harian_ranap', 'kunjungan_data_perkelas_bayar_ranap', 'top_10_kamar_ranap',
            'kunjungan_data_berdasarkanusia_ranap', 'kunjungan_data_kecamatan_ranap', 'export_kunjungan_kecamatan_ranap', 'export_kunjungan', 'export_kunjungan_ralan', 'export_kunjungan_per_minggu', 'export_top_10_poli_ralan', 'export_kunjungan_perkamar_usia_ranap', 'export_kunjungan_harian_ranap', 'export_kunjungan_perkelas_bayar_ranap', 'export_top_10_kamar_ranap',
        ],
        'medis' => ['beranda', 'diare_data', 'export_diare', 'rekap_ranap_operasi', 'export_rekap_ranap_operasi'],
        'non medis' => [
            'beranda', 'kunjungan_data_ralan', 'kunjungan_data_perpoli', 'kunjungan_data_per_minggu', 'top_10_poli_ralan',
            'kunjungan_data_perkab_ralan', 'kunjungan_data_berdasarkanusia_ralan', 'export_kunjungan_usia', 'kunjungan_data_kecamatan_ralan', 'kunjungan_kecamatan_mingguan_ralan', 'export_kunjungan_kecamatan_ralan', 'export_kunjungan',
            'kunjungan_kecamatan_mingguan_ranap',
            'export_kunjungan_ralan', 'export_kunjungan_per_minggu', 'export_kunjungan_perkab',
            'pasien_rujukan_masuk_keluar',
        ],
        'users' => ['beranda'],
        'rekammedis' => ['beranda', 'rl32_ranap', 'rl34_pengunjung', 'input_data_claim'],
        'keuangan' => ['beranda', 'laporan_keuangan_ranap', 'export_laporan_keuangan_ranap', 'laporan_keuangan_ralan', 'export_laporan_keuangan_ralan', 'input_data_claim', 'data_vaksinasi_haji', 'export_vaksinasi_haji_pdf'],
        'moneta' => ['beranda', 'top_10_dokter_pasien', 'kunjungan_wilayah_visual', 'data_vaksinasi_haji', 'export_vaksinasi_haji_pdf'],
        'gizi' => ['beranda', 'adime_gizi', 'export_adime_gizi', 'kunjungan_usia_ranap_gizi', 'export_kunjungan_usia_ranap_gizi', 'kunjungan_data_berdasarkanusia_ralan', 'export_kunjungan_usia'],
        'farmasi' => ['beranda', 'kode_penyakit_ab_ranap', 'export_kode_penyakit_ab_ranap', 'rekap_resep_fornas_non_fornas', 'export_rekap_resep_fornas_pdf'],
        'pemasaran' => ['beranda', 'kunjungan_kecamatan_mingguan_ralan', 'kunjungan_kecamatan_mingguan_ranap'],
        'perawat' => ['beranda', 'diagnosa_awal_sementara_ranap'],
    ];

    $accessMap['direktur'] = array_merge($accessMap['manajemen'], ['rl32_ranap', 'rl34_pengunjung']);

    return $accessMap;
}

function aptd_role_can_access($level, $page)
{
    $accessMap = aptd_get_access_map();
    $routes = aptd_get_routes();
    $restrictedPageRoles = [
        'data_vaksinasi_haji' => ['admin', 'keuangan', 'moneta'],
        'export_vaksinasi_haji_pdf' => ['admin', 'keuangan', 'moneta'],
        'rekap_resep_fornas_non_fornas' => ['admin', 'farmasi'],
        'export_rekap_resep_fornas_pdf' => ['admin', 'farmasi'],
    ];
    $adminOnlyPages = [
        'kunjungan_data_blmSEP',
        'kunjungan_data_sdhSEP',
        'waktu_tunggu_poli_ralan',
        'waktu_tunggu_registrasi_perawat_ralan',
        'evaluasi_task4_bpjs',
        'evaluasi_task4_terawal_bpjs',
        'indikator_waktu_tunggu_poli_task_2_5',
        'export_blmSEP',
        'export_sdhSEP',
        'export_evaluasi_task4_bpjs',
        'export_evaluasi_task4_terawal_bpjs',
        'export_indikator_waktu_tunggu_poli_task_2_5',
    ];

    if (!isset($accessMap[$level]) || !isset($routes[$page])) {
        return false;
    }

    if (isset($restrictedPageRoles[$page]) && !in_array($level, $restrictedPageRoles[$page], true)) {
        return false;
    }

    if (in_array($page, $adminOnlyPages, true) && $level !== 'admin') {
        return false;
    }

    return in_array('*', $accessMap[$level], true) || in_array($page, $accessMap[$level], true);
}

function aptd_can_access($level, $page)
{
    $user = aptd_access_current_user();
    if ($user === null || !$user['valid'] || !is_string($page) || !isset(aptd_get_routes()[$page])) {
        return false;
    }
    return aptd_menu_access_is_full($user['level'], $user['menus'])
        || in_array($page, $user['pages'], true);
}
