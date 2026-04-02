<?php
require_once '../config/database.php';

// Ambil ID PO dari parameter URL
$id_po = $_GET['id'] ?? 0;

// Validasi ID PO
if (empty($id_po) || !is_numeric($id_po)) {
    die("ID Purchase Order tidak valid");
}

// Ambil data header PO
$stmt = $conn->prepare("
    SELECT po.*, 
           DATEDIFF(po.tanggal_due, CURDATE()) as hari_menuju_due
    FROM purchase_order po 
    WHERE po.id_po = ?
");
$stmt->execute([$id_po]);
$purchase_order = $stmt->fetch(PDO::FETCH_ASSOC);

// Cek apakah PO ditemukan
if (!$purchase_order) {
    die("Purchase Order tidak ditemukan");
}

// Ambil detail items PO
$stmt = $conn->prepare("
    SELECT pod.*, b.stok
    FROM purchase_order_detail pod
    LEFT JOIN barang b ON pod.id_barang = b.id_barang
    WHERE pod.id_po = ?
    ORDER BY pod.id_detail
");
$stmt->execute([$id_po]);
$po_items = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Hitung total
$total = 0;
foreach ($po_items as $item) {
    $total += $item['subtotal'];
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Purchase Order - Sistem Stok Barang</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background-color: #fafafa;
            color: #333;
            line-height: 1.5;
        }

        .container {
            display: flex;
            min-height: 100vh;
        }

        /* Sidebar */
        .sidebar {
            width: 250px;
            background-color: #fff;
            border-right: 1px solid #e0e0e0;
            position: fixed;
            height: 100vh;
            overflow-y: auto;
        }

        .sidebar-header {
            padding: 24px 20px;
            border-bottom: 1px solid #e0e0e0;
            background-color: #f8f9fa;
        }

        .sidebar-header h2 {
            font-size: 1.25rem;
            font-weight: 600;
            color: #2c3e50;
        }

        .nav-menu {
            list-style: none;
            padding: 16px 0;
        }

        .nav-menu li {
            margin: 2px 0;
        }

        .nav-menu a {
            display: block;
            padding: 12px 20px;
            color: #6c757d;
            text-decoration: none;
            transition: all 0.2s ease;
            border-left: 3px solid transparent;
            font-weight: 500;
        }

        .nav-menu a:hover {
            background-color: #f8f9fa;
            color: #495057;
        }

        .nav-menu a.active {
            background-color: #f8f9fa;
            color: #2c3e50;
            border-left-color: #2c3e50;
            font-weight: 600;
        }

        /* Main Content */
        .main-content {
            margin-left: 250px;
            padding: 24px;
            width: calc(100% - 250px);
        }

        header {
            background: #fff;
            padding: 24px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            margin-bottom: 24px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        header h1 {
            color: #2c3e50;
            font-size: 1.75rem;
            font-weight: 600;
        }

        /* Info Box */
        .info-box {
            background: #fff;
            padding: 24px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            margin-bottom: 24px;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 16px;
        }

        .info-item {
            display: flex;
            flex-direction: column;
        }

        .info-label {
            font-size: 0.875rem;
            color: #6c757d;
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 1rem;
            font-weight: 500;
        }

        /* Status Badges */
        .status-badge {
            padding: 6px 12px;
            border-radius: 20px;
            font-size: 0.75rem;
            font-weight: 600;
            text-align: center;
            display: inline-block;
        }

        .status-pending {
            background-color: #fff3cd;
            color: #856404;
        }

        .status-disetujui {
            background-color: #d4edda;
            color: #155724;
        }

        .status-ditolak {
            background-color: #f8d7da;
            color: #721c24;
        }

        .status-diproses {
            background-color: #cce5ff;
            color: #004085;
        }

        .status-selesai {
            background-color: #d1ecf1;
            color: #0c5460;
        }

        /* Due Date Warning */
        .due-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
            padding: 12px 16px;
            border-radius: 6px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
        }

        .due-warning-icon {
            margin-right: 12px;
            font-size: 1.5rem;
        }

        /* Table Container */
        .table-container {
            background: #fff;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
            overflow: hidden;
            margin-bottom: 24px;
        }

        .table-container h2 {
            padding: 20px 24px;
            background-color: #f8f9fa;
            color: #2c3e50;
            font-size: 1.125rem;
            font-weight: 600;
            margin: 0;
            border-bottom: 1px solid #e0e0e0;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
        }

        thead th {
            background-color: #fff;
            color: #495057;
            font-weight: 600;
            font-size: 0.875rem;
            padding: 16px;
            text-align: left;
            border-bottom: 2px solid #e0e0e0;
        }

        tbody td {
            padding: 12px 16px;
            border-bottom: 1px solid #f1f3f4;
            font-size: 0.875rem;
            vertical-align: middle;
        }

        tbody tr:hover {
            background-color: #fafbfc;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        /* Total Section */
        .total-section {
            background: #f8f9fa;
            padding: 16px 24px;
            border-top: 1px solid #e0e0e0;
            display: flex;
            justify-content: flex-end;
        }

        .total-label {
            font-weight: 600;
            margin-right: 16px;
        }

        .total-amount {
            font-size: 1.25rem;
            font-weight: 700;
            color: #2c3e50;
        }

        /* Buttons */
        .btn {
            padding: 10px 16px;
            border: 1px solid transparent;
            border-radius: 6px;
            cursor: pointer;
            font-size: 0.875rem;
            font-weight: 500;
            text-decoration: none;
            display: inline-block;
            transition: all 0.2s ease;
            text-align: center;
        }

        .btn-primary {
            background-color: #2c3e50;
            color: #fff;
            border-color: #2c3e50;
        }

        .btn-primary:hover {
            background-color: #1a252f;
            border-color: #1a252f;
        }

        .btn-warning {
            background-color: #ffc107;
            color: #212529;
            border-color: #ffc107;
        }

        .btn-warning:hover {
            background-color: #e0a800;
            border-color: #e0a800;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                width: 100%;
                height: auto;
                position: relative;
            }
            
            .main-content {
                margin-left: 0;
                width: 100%;
                padding: 16px;
            }
            
            .info-grid {
                grid-template-columns: 1fr;
            }
            
            table {
                font-size: 0.8rem;
            }
            
            table td {
                padding: 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>Management System</h2>
            </div>
            <ul class="nav-menu">
                <li><a href="../index.php">Dashboard</a></li>
                <li><a href="../data-barang.php">Data Barang</a></li>
                <li><a href="../barang-masuk.php">Barang Masuk</a></li>
                <li><a href="../barang-keluar.php">Barang Keluar</a></li>
                <li><a href="index.php">Purchase Orders</a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <header>
                <h1>Detail Purchase Order</h1>
                <a href="index.php" class="btn btn-warning">Kembali ke Daftar PO</a>
            </header>

            <!-- Info PO -->
            <div class="info-box">
                <div class="info-grid">
                    <div class="info-item">
                        <span class="info-label">Nomor PO</span>
                        <span class="info-value"><?= htmlspecialchars($purchase_order['nomor_po']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Tanggal Order</span>
                        <span class="info-value"><?= date('d M Y', strtotime($purchase_order['tanggal_order'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Tanggal Due</span>
                        <span class="info-value"><?= date('d M Y', strtotime($purchase_order['tanggal_due'])) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Customer</span>
                        <span class="info-value"><?= htmlspecialchars($purchase_order['customer']) ?></span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Status</span>
                        <span class="info-value">
                            <span class="status-badge status-<?= strtolower($purchase_order['status']) ?>">
                                <?= $purchase_order['status'] ?>
                            </span>
                        </span>
                    </div>
                    <div class="info-item">
                        <span class="info-label">Keterangan</span>
                        <span class="info-value"><?= !empty($purchase_order['keterangan']) ? htmlspecialchars($purchase_order['keterangan']) : '-' ?></span>
                    </div>
                </div>
            </div>

            <!-- Warning untuk due date -->
            <?php if ($purchase_order['hari_menuju_due'] <= 3 && $purchase_order['hari_menuju_due'] >= 0 && $purchase_order['status'] !== 'Selesai'): ?>
            <div class="due-warning">
                <span class="due-warning-icon">⚠️</span>
                <div>
                    <strong>Peringatan:</strong> Purchase Order ini due dalam <?= $purchase_order['hari_menuju_due'] ?> hari.
                </div>
            </div>
            <?php elseif ($purchase_order['hari_menuju_due'] < 0 && $purchase_order['status'] !== 'Selesai'): ?>
            <div class="due-warning" style="background-color: #f8d7da; border-color: #f5c6cb; color: #721c24;">
                <span class="due-warning-icon">❌</span>
                <div>
                    <strong>Peringatan:</strong> Purchase Order ini telah melewati due date selama <?= abs($purchase_order['hari_menuju_due']) ?> hari.
                </div>
            </div>
            <?php endif; ?>

            <!-- Tabel Items PO -->
            <div class="table-container">
                <h2>Daftar Barang</h2>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama Barang</th>
                                <th class="text-right">Harga Satuan</th>
                                <th class="text-center">Jumlah</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($po_items)): ?>
                                <tr>
                                    <td colspan="5" style="text-align: center;">Tidak ada data barang</td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($po_items as $index => $item): ?>
                                    <tr>
                                        <td><?= $index + 1 ?></td>
                                        <td>
                                            <?= htmlspecialchars($item['nama']) ?>
                                            <?php if (!empty($item['stok'])): ?>
                                                <br>
                                                <small style="color: #6c757d;">
                                                    Stok: <?= number_format($item['stok']) ?> <?= $item['satuan'] ?? 'pcs' ?>
                                                </small>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right">Rp <?= number_format($item['harga'], 0, ',', '.') ?></td>
                                        <td class="text-center"><?= number_format($item['jumlah']) ?></td>
                                        <td class="text-right">Rp <?= number_format($item['subtotal'], 0, ',', '.') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Total Section -->
                <div class="total-section">
                    <span class="total-label">Total:</span>
                    <span class="total-amount">Rp <?= number_format($purchase_order['total'], 0, ',', '.') ?></span>
                </div>
            </div>

            <!-- Tombol Aksi -->
            <div style="display: flex; gap: 12px;">
                <a href="index.php" class="btn btn-warning">Kembali ke Daftar PO</a>
                <a href="po-print1.php?id=<?= $id_po ?>" class="btn btn-primary" target="_blank">Cetak PO</a>
            </div>
        </div>
    </div>
</body>
</html>