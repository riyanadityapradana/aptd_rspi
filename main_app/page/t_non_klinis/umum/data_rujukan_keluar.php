<?php
require_once dirname(__DIR__, 4) . '/config/koneksi.php';

$startDate = $_POST['start_date'] ?? date('Y-m-01');
$endDate = $_POST['end_date'] ?? date('Y-m-d');
$error = '';
$result = null;

$isValidDate = static function ($value) {
    if (!is_string($value) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $value, $parts)) {
        return false;
    }

    return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
};
$escape = static function ($value) {
    return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
};

if (!$isValidDate($startDate) || !$isValidDate($endDate)) {
    $error = 'Tanggal awal dan tanggal akhir harus diisi dengan tanggal yang valid.';
} elseif ($startDate > $endDate) {
    $error = 'Tanggal awal tidak boleh setelah tanggal akhir.';
} else {
    $sql = "SELECT r.no_rujuk, r.no_rawat, rp.no_rkm_medis, p.nm_pasien,
                   r.rujuk_ke, r.tgl_rujuk, r.jam, r.keterangan_diagnosa,
                   d.nm_dokter, r.kat_rujuk, r.ambulance, r.keterangan
            FROM rujuk r
            INNER JOIN reg_periksa rp ON r.no_rawat = rp.no_rawat
            INNER JOIN pasien p ON rp.no_rkm_medis = p.no_rkm_medis
            LEFT JOIN dokter d ON r.kd_dokter = d.kd_dokter
            WHERE r.tgl_rujuk BETWEEN ? AND ?
            ORDER BY r.tgl_rujuk ASC, r.jam ASC";

    $stmt = null;
    try {
        $stmt = $mysqli->prepare($sql);
        $stmt->bind_param('ss', $startDate, $endDate);
        $stmt->execute();
        $result = $stmt->get_result();
    } catch (mysqli_sql_exception $exception) {
        error_log('Data Rujukan Keluar: query gagal (kode ' . $exception->getCode() . ').');
        $error = 'Data rujukan keluar gagal dimuat. Silakan coba lagi.';
    } finally {
        if ($stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
    }
}

$columns = [
    'no_rujuk' => 'No. Rujuk',
    'no_rawat' => 'No. Rawat',
    'no_rkm_medis' => 'No. RM',
    'nm_pasien' => 'Nama Pasien',
    'rujuk_ke' => 'Tempat Rujuk',
    'tgl_rujuk' => 'Tanggal Rujuk',
    'jam' => 'Jam Rujuk',
    'keterangan_diagnosa' => 'Diagnosa',
    'nm_dokter' => 'Dokter Perujuk',
    'kat_rujuk' => 'Kategori Rujuk',
    'ambulance' => 'Ambulance',
    'keterangan' => 'Keterangan',
];
?>
<br>
<h3 class="text-left" style="color: #666666; margin-bottom: 5px;">DATA RUJUKAN KELUAR</h3>
<hr style="height: 1px; background-image: linear-gradient(to right, rgba(0,0,0,0), #666, rgba(0,0,0,0)); margin-top: 0;">

<form method="post" class="form-inline mb-3">
    <div class="form-group mr-3 mb-2">
        <label class="mr-2" for="rujukan_start_date">Tanggal Awal</label>
        <input type="date" class="form-control form-control-sm" id="rujukan_start_date" name="start_date" value="<?= $escape($startDate) ?>" required>
    </div>
    <div class="form-group mr-3 mb-2">
        <label class="mr-2" for="rujukan_end_date">Tanggal Akhir</label>
        <input type="date" class="form-control form-control-sm" id="rujukan_end_date" name="end_date" value="<?= $escape($endDate) ?>" required>
    </div>
    <button type="submit" class="btn btn-primary btn-sm mb-2">Tampilkan Data</button>
</form>

<?php if ($error !== ''): ?>
    <div class="alert alert-warning" role="alert"><?= $escape($error) ?></div>
<?php elseif (!$result || $result->num_rows === 0): ?>
    <div class="alert alert-info">Tidak ada data rujukan keluar pada periode ini.</div>
<?php else: ?>
    <p class="mb-2">Total rujukan keluar: <strong><?= number_format($result->num_rows, 0, ',', '.') ?></strong></p>
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-hover" id="table4" data-order='[[5,"asc"],[6,"asc"]]' style="width: 100%; font-size: 12px;">
            <thead class="thead-dark">
                <tr>
                    <?php foreach ($columns as $label): ?>
                        <th scope="col" class="text-nowrap"><?= $escape($label) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php while ($row = $result->fetch_assoc()): ?>
                    <tr>
                        <?php foreach ($columns as $key => $label): ?>
                            <td><?= $escape($row[$key] ?? '-') ?></td>
                        <?php endforeach; ?>
                    </tr>
                <?php endwhile; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php
if ($result instanceof mysqli_result) {
    $result->free();
}
