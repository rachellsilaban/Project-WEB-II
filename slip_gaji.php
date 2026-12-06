
<?php
require 'koneksi.php';
require_login();

$id = (int) ($_GET['id'] ?? 0);

// Ambil data penggajian dan karyawan
$st = $conn->prepare("
    SELECT
        p.*,
        k.nama,
        k.telepon,
        k.email,
        k.jumlah_anak,
        COALESCE(p.nama_jabatan_snapshot, j.nama_jabatan) AS nama_jabatan
    FROM penggajian p
    JOIN karyawan k ON k.id = p.karyawan_id
    LEFT JOIN jabatan j ON j.id = k.jabatan_id
    WHERE p.id = ?
");

$st->bind_param('i', $id);
$st->execute();

$p = $st->get_result()->fetch_assoc();

if (!$p) {
    http_response_code(404);
    exit('Slip gaji tidak ditemukan.');
}

// Ambil detail komponen penghasilan dan potongan
$st = $conn->prepare("
    SELECT *
    FROM detail_penggajian
    WHERE penggajian_id = ?
    ORDER BY id ASC
");

$st->bind_param('i', $id);
$st->execute();

$result = $st->get_result();

$pendapatan = [];
$potongan = [];

$totalPendapatanDetail = 0;
$totalPotonganDetail = 0;

while ($d = $result->fetch_assoc()) {
    $jumlah = (float) $d['jumlah'];

    if ($d['jenis'] === 'Pendapatan') {
        $pendapatan[] = $d;
        $totalPendapatanDetail += $jumlah;
    } else {
        $potongan[] = $d;
        $totalPotonganDetail += $jumlah;
    }
}

$periode = date(
    'F Y',
    mktime(0, 0, 0, (int)$p['periode_bulan'], 1, (int)$p['periode_tahun'])
);

$tanggalBayar = !empty($p['tanggal_bayar'])
    ? $p['tanggal_bayar']
    : ($p['tanggal'] ?? null);

page_header('Slip Gaji', 'penggajian');
?>

<style>
.slip {
    max-width: 950px;
    margin: 20px auto;
    padding: 35px;
    background: #fff;
    color: #263244;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 5px 20px rgba(0,0,0,.05);
}

.slip * {
    box-sizing: border-box;
}

.slip-head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 20px;
    padding-bottom: 22px;
    border-bottom: 3px solid #243b64;
}

.slip-head h2 {
    margin: 0 0 7px;
    color: #243b64;
    font-size: 23px;
}

.slip-head .company {
    font-size: 12px;
    color: #64748b;
}

.slip-number {
    text-align: right;
    font-size: 12px;
}

.slip-number strong {
    color: #243b64;
    font-size: 14px;
}

.slip-section-title {
    margin: 27px 0 12px;
    padding-bottom: 8px;
    border-bottom: 1px solid #dce3ed;
    color: #243b64;
    font-size: 14px;
    font-weight: 700;
}

.slip-meta {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 16px 35px;
    margin-top: 22px;
}

.slip-meta div {
    font-size: 12px;
}

.slip-meta span {
    display: block;
    margin-bottom: 4px;
    color: #64748b;
}

.slip-meta strong {
    color: #263244;
    font-size: 13px;
}

.slip table {
    width: 100%;
    border-collapse: collapse;
    font-size: 12px;
}

.slip table th {
    padding: 11px 12px;
    background: #f1f5f9;
    color: #334155;
    text-align: left;
    border-bottom: 1px solid #dce3ed;
}

.slip table td {
    padding: 10px 12px;
    border-bottom: 1px solid #edf0f5;
}

.slip table th:last-child,
.slip table td:last-child {
    text-align: right;
    white-space: nowrap;
}

.slip-empty {
    padding: 13px !important;
    color: #94a3b8;
    text-align: center !important;
    font-style: italic;
}

.slip-summary {
    margin-top: 25px;
    margin-left: auto;
    max-width: 390px;
}

.slip-summary div {
    display: flex;
    justify-content: space-between;
    gap: 15px;
    padding: 9px 12px;
    border-bottom: 1px solid #edf0f5;
    font-size: 13px;
}

.slip-summary .net {
    margin-top: 10px;
    padding: 16px;
    background: #edf4ff;
    border: 1px solid #cbdcf5;
    border-radius: 8px;
    color: #1e3a68;
    font-size: 14px;
    font-weight: 700;
}

.slip-summary .net strong {
    font-size: 19px;
}

.slip-status {
    display: inline-block;
    padding: 5px 10px;
    border-radius: 20px;
    background: #e8f5ed;
    color: #187345;
    font-size: 11px;
    font-weight: 700;
}

.slip-note {
    margin-top: 25px;
    padding: 12px 15px;
    background: #f8fafc;
    border-left: 3px solid #94a3b8;
    border-radius: 4px;
    font-size: 11px;
    color: #64748b;
    line-height: 1.7;
}

.slip-signature {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 50px;
    margin-top: 55px;
    text-align: center;
    font-size: 12px;
}

.slip-signature div {
    min-height: 95px;
}

.slip-signature .line {
    margin-top: 65px;
    padding-top: 8px;
    border-top: 1px solid #94a3b8;
    font-weight: 600;
}

.slip-muted {
    color: #64748b;
}

@media (max-width: 650px) {
    .slip {
        padding: 18px;
    }

    .slip-head {
        flex-direction: column;
    }

    .slip-number {
        text-align: left;
    }

    .slip-meta {
        grid-template-columns: 1fr;
    }

    .slip table {
        font-size: 11px;
    }

    .slip-signature {
        gap: 20px;
    }
}

@media print {
    @page {
        size: A4 portrait;
        margin: 15mm;
    }

    body {
        background: white !important;
    }

    .no-print,
    header,
    nav,
    aside,
    .sidebar,
    .topbar,
    .page-heading {
        display: none !important;
    }

    .slip {
        max-width: none;
        margin: 0;
        padding: 0;
        border: none;
        border-radius: 0;
        box-shadow: none;
    }

    .slip table tr,
    .slip-summary,
    .slip-signature {
        page-break-inside: avoid;
    }

    .slip-head,
    .slip-section-title,
    .slip table th,
    .slip-summary .net {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>

<div class="page-heading no-print">
    <div>
        <h2>Slip Gaji</h2>
        <p>Rincian lengkap pendapatan, potongan, dan pembayaran karyawan.</p>
    </div>

    <div class="actions">
        <a class="btn outline"
           href="penggajian.php?bulan=<?= (int)$p['periode_bulan'] ?>&tahun=<?= (int)$p['periode_tahun'] ?>">
            Kembali
        </a>

        <button class="btn primary" onclick="window.print()">
            <i data-lucide="printer"></i>
            Cetak / Simpan PDF
        </button>
    </div>
</div>

<div class="slip">

    <!-- HEADER -->
    <div class="slip-head">
        <div>
            <h2>SLIP GAJI KARYAWAN</h2>
            <div class="company">
                SISTEM INFORMASI PENGGAJIAN
            </div>
            <div class="company">
                Dokumen resmi rincian pembayaran gaji karyawan
            </div>
        </div>

        <div class="slip-number">
            <div class="slip-muted">PERIODE PENGGAJIAN</div>
            <strong><?= e($periode) ?></strong>

            <div style="margin-top:10px" class="slip-muted">
                Nomor Slip
            </div>
            <strong>
                #<?= str_pad((string)$p['id'], 5, '0', STR_PAD_LEFT) ?>
            </strong>
        </div>
    </div>

    <!-- IDENTITAS -->
    <div class="slip-section-title">
        A. INFORMASI KARYAWAN
    </div>

    <div class="slip-meta">
        <div>
            <span>Kode Karyawan</span>
            <strong><?= e($p['kode_karyawan_snapshot'] ?? '-') ?></strong>
        </div>

        <div>
            <span>Nama Karyawan</span>
            <strong><?= e($p['nama']) ?></strong>
        </div>

        <div>
            <span>Jabatan</span>
            <strong><?= e($p['nama_jabatan'] ?? '-') ?></strong>
        </div>

        <div>
            <span>Jumlah Anak</span>
            <strong><?= (int)$p['jumlah_anak'] ?> anak</strong>
        </div>

        <div>
            <span>Nomor Telepon</span>
            <strong><?= e($p['telepon'] ?: '-') ?></strong>
        </div>

        <div>
            <span>Email</span>
            <strong><?= e($p['email'] ?: '-') ?></strong>
        </div>
    </div>

    <!-- INFORMASI PEMBAYARAN -->
    <div class="slip-section-title">
        B. INFORMASI PEMBAYARAN
    </div>

    <div class="slip-meta">
        <div>
            <span>Periode Gaji</span>
            <strong><?= e($periode) ?></strong>
        </div>

        <div>
            <span>Tanggal Pembayaran</span>
            <strong>
                <?= $tanggalBayar
                    ? e(date('d-m-Y', strtotime($tanggalBayar)))
                    : '-' ?>
            </strong>
        </div>

        <div>
            <span>Status Pembayaran</span>
            <strong>
                <span class="slip-status">
                    <?= e($p['status_pembayaran'] ?? '-') ?>
                </span>
            </strong>
        </div>

        <div>
            <span>Metode Pembayaran</span>
            <strong><?= e($p['metode_pembayaran'] ?: '-') ?></strong>
        </div>
    </div>

    <!-- PENDAPATAN -->
    <div class="slip-section-title">
        C. RINCIAN PENDAPATAN
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:65px">No.</th>
                <th>Komponen Pendapatan</th>
                <th>Jumlah</th>
            </tr>
        </thead>

        <tbody>
            <?php if (count($pendapatan) > 0): ?>
                <?php foreach ($pendapatan as $i => $d): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($d['keterangan']) ?></td>
                        <td><?= rupiah($d['jumlah']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="3" class="slip-empty">
                        Tidak ada rincian pendapatan.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="slip-summary">
        <div>
            <span>Total Rincian Pendapatan</span>
            <strong><?= rupiah($totalPendapatanDetail) ?></strong>
        </div>
        <div>
            <span>Total Penghasilan Tersimpan</span>
            <strong><?= rupiah($p['total_pendapatan']) ?></strong>
        </div>
    </div>

    <!-- POTONGAN -->
    <div class="slip-section-title">
        D. RINCIAN POTONGAN
    </div>

    <table>
        <thead>
            <tr>
                <th style="width:65px">No.</th>
                <th>Komponen Potongan</th>
                <th>Jumlah</th>
            </tr>
        </thead>

        <tbody>
            <?php if (count($potongan) > 0): ?>
                <?php foreach ($potongan as $i => $d): ?>
                    <tr>
                        <td><?= $i + 1 ?></td>
                        <td><?= e($d['keterangan']) ?></td>
                        <td><?= rupiah($d['jumlah']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="3" class="slip-empty">
                        Tidak ada potongan gaji.
                    </td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <div class="slip-summary">
        <div>
            <span>Total Rincian Potongan</span>
            <strong><?= rupiah($totalPotonganDetail) ?></strong>
        </div>
        <div>
            <span>Total Potongan Tersimpan</span>
            <strong><?= rupiah($p['total_potongan']) ?></strong>
        </div>
    </div>

    <!-- TOTAL AKHIR -->
    <div class="slip-section-title">
        E. RINGKASAN GAJI
    </div>

    <div class="slip-summary">
        <div>
            <span>Total Pendapatan</span>
            <strong><?= rupiah($p['total_pendapatan']) ?></strong>
        </div>

        <div>
            <span>Total Potongan</span>
            <strong><?= rupiah($p['total_potongan']) ?></strong>
        </div>

        <div class="net">
            <span>GAJI BERSIH DITERIMA</span>
            <strong><?= rupiah($p['gaji_bersih']) ?></strong>
        </div>
    </div>

    <!-- CATATAN -->
    <?php if (!empty($p['catatan'])): ?>
        <div class="slip-note">
            <strong>Catatan Penggajian</strong><br>
            <?= nl2br(e($p['catatan'])) ?>
        </div>
    <?php endif; ?>

    <div class="slip-note">
        <strong>Informasi:</strong><br>
        Slip gaji ini dibuat berdasarkan data penggajian yang tersimpan
        dalam sistem. Rincian pendapatan dan potongan mengikuti komponen
        yang tercatat pada transaksi penggajian untuk periode tersebut.
    </div>

    <!-- TANDA TANGAN -->
    <div class="slip-signature">
        <div>
            Disiapkan oleh,<br>
            Administrasi
            <div class="line">
                Bagian Administrasi
            </div>
        </div>

        <div>
            Diterima oleh,<br>
            Karyawan
            <div class="line">
                <?= e($p['nama']) ?>
            </div>
        </div>
    </div>

</div>

<?php page_footer(); ?>
