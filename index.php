<?php
require_once 'config/database.php';

// Get dashboard statistics
if ($useDatabase) {
    // Dari SQL
    $totalStok = $pdo->query("SELECT SUM(stok) as total FROM barang")->fetch()['total'] ?? 0;
    $barangMasukBulanIni = $pdo->query("SELECT SUM(jumlah) as total FROM barang_masuk WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())")->fetch()['total'] ?? 0;
    $barangKeluarBulanIni = $pdo->query("SELECT SUM(jumlah) as total FROM barang_keluar WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE())")->fetch()['total'] ?? 0;

    $barangMasukRecent = $pdo->query("SELECT nama, tanggal, jumlah as stok FROM barang_masuk WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE()) ORDER BY tanggal DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
    $barangKeluarRecent = $pdo->query("SELECT nama, tanggal, jumlah as stok FROM barang_keluar WHERE MONTH(tanggal) = MONTH(CURDATE()) AND YEAR(tanggal) = YEAR(CURDATE()) ORDER BY tanggal DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Dari JSON dummy data
    $totalStok = sumJSON('barang', 'stok');

    $month = date('m');
    $year = date('Y');
    $barangMasukBulanIni = 0;
    $barangKeluarBulanIni = 0;

    foreach (getJSON('barang_masuk') as $item) {
        $itemMonth = date('m', strtotime($item['tanggal']));
        $itemYear = date('Y', strtotime($item['tanggal']));
        if ($itemMonth == $month && $itemYear == $year) {
            $barangMasukBulanIni += $item['jumlah'];
        }
    }

    foreach (getJSON('barang_keluar') as $item) {
        $itemMonth = date('m', strtotime($item['tanggal']));
        $itemYear = date('Y', strtotime($item['tanggal']));
        if ($itemMonth == $month && $itemYear == $year) {
            $barangKeluarBulanIni += $item['jumlah'];
        }
    }

    $barangMasukRecent = array_slice(array_filter(getJSON('barang_masuk'), function ($item) use ($month, $year) {
        $itemMonth = date('m', strtotime($item['tanggal']));
        $itemYear = date('Y', strtotime($item['tanggal']));
        return $itemMonth == $month && $itemYear == $year;
    }), 0, 10);

    $barangKeluarRecent = array_slice(array_filter(getJSON('barang_keluar'), function ($item) use ($month, $year) {
        $itemMonth = date('m', strtotime($item['tanggal']));
        $itemYear = date('Y', strtotime($item['tanggal']));
        return $itemMonth == $month && $itemYear == $year;
    }), 0, 10);
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Sistem Stok Barang</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
    <div class="container">
        <!-- Include Sidebar -->
        <?php include 'includes/navbar.php'; ?>

        <!-- Main Content -->
        <div class="main-content">
            <header>
                <h1>Dashboard</h1>
            </header>

            <!-- Stats Cards -->
            <div class="stats-grid">
                <div class="stat-card">
                    <div class="stat-icon">📦</div>
                    <div class="stat-info">
                        <h3><?= number_format($totalStok) ?></h3>
                        <p>Total Stok</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📥</div>
                    <div class="stat-info">
                        <h3><?= number_format($barangMasukBulanIni) ?></h3>
                        <p>Stok Masuk Bulan Ini</p>
                    </div>
                </div>
                <div class="stat-card">
                    <div class="stat-icon">📤</div>
                    <div class="stat-info">
                        <h3><?= number_format($barangKeluarBulanIni) ?></h3>
                        <p>Stok Keluar Bulan Ini</p>
                    </div>
                </div>
            </div>

            <!-- Tables Side by Side -->
            <div class="dashboard-tables">
                <div class="table-container-left">
                    <h2>Barang Masuk Bulan Ini</h2>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Tanggal</th>
                                    <th>Stok</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($barangMasukRecent)): ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center; color: #6c757d;">Tidak ada data</td>
                                        </tr>
                                <?php else: ?>
                                        <?php foreach ($barangMasukRecent as $item): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($item['nama']) ?></td>
                                                    <td><?= formatTanggal($item['tanggal']) ?></td>
                                                    <td><span class="badge badge-success">+<?= number_format($item['stok']) ?></span></td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="table-container-right">
                    <h2>Barang Keluar Bulan Ini</h2>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Tanggal</th>
                                    <th>Stok</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($barangKeluarRecent)): ?>
                                        <tr>
                                            <td colspan="3" style="text-align: center; color: #6c757d;">Tidak ada data</td>
                                        </tr>
                                <?php else: ?>
                                        <?php foreach ($barangKeluarRecent as $item): ?>
                                                <tr>
                                                    <td><?= htmlspecialchars($item['nama']) ?></td>
                                                    <td><?= formatTanggal($item['tanggal']) ?></td>
                                                    <td><span class="badge badge-danger">-<?= number_format($item['stok']) ?></span></td>
                                                </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</body>
</html>