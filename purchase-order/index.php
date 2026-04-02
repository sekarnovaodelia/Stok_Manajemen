<?php
require_once '../config/database.php';

// --- Ambil filter dari GET ---
$status_filter = $_GET['status'] ?? '';
$start_date = $_GET['start_date'] ?? '';
$end_date = $_GET['end_date'] ?? '';
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$limit = 10; // jumlah data per halaman
$offset = ($page - 1) * $limit;

if ($useDatabase) {
    // --- Build WHERE clause (SQL) ---
    $whereClause = '';
    $params = [];
    $conditions = [];

    if (!empty($status_filter) && in_array($status_filter, ['Dikirim', 'Diproses', 'Selesai'])) {
        $conditions[] = "status = ?";
        $params[] = $status_filter;
    }
    if (!empty($start_date)) {
        $conditions[] = "tanggal_order >= ?";
        $params[] = $start_date;
    }
    if (!empty($end_date)) {
        $conditions[] = "tanggal_order <= ?";
        $params[] = $end_date;
    }

    if (!empty($conditions)) {
        $whereClause = "WHERE " . implode(' AND ', $conditions);
    }

    // --- Hitung total data sesuai filter ---
    $totalStmt = $conn->prepare("SELECT COUNT(*) FROM purchase_order $whereClause");
    $totalStmt->execute($params);
    $totalRows = $totalStmt->fetchColumn();
    $totalPages = ceil($totalRows / $limit);

    // --- Ambil data PO sesuai halaman ---
    $stmt = $conn->prepare("SELECT * FROM purchase_order $whereClause ORDER BY tanggal_order DESC, id_po DESC LIMIT $limit OFFSET $offset");
    $stmt->execute($params);
    $purchase_orders = $stmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // --- Query dari JSON ---
    $purchase_orders = getJSON('purchase_order');

    // Apply filters
    if (!empty($status_filter)) {
        $purchase_orders = array_filter($purchase_orders, function ($po) use ($status_filter) {
            return $po['status'] == $status_filter;
        });
    }
    if (!empty($start_date)) {
        $purchase_orders = array_filter($purchase_orders, function ($po) use ($start_date) {
            return $po['tanggal_order'] >= $start_date;
        });
    }
    if (!empty($end_date)) {
        $purchase_orders = array_filter($purchase_orders, function ($po) use ($end_date) {
            return $po['tanggal_order'] <= $end_date;
        });
    }

    // Sort & paginate
    usort($purchase_orders, function ($a, $b) {
        $cmp = strcmp($b['tanggal_order'], $a['tanggal_order']);
        if ($cmp != 0)
            return $cmp;
        return strcmp($b['id_po'], $a['id_po']);
    });

    $totalRows = count($purchase_orders);
    $totalPages = ceil($totalRows / $limit);
    $purchase_orders = array_slice($purchase_orders, $offset, $limit);
}

// --- Fungsi hapus PO ---
function deletePO($id_po)
{
    global $useDatabase, $conn;
    if ($useDatabase) {
        try {
            $stmt = $conn->prepare("DELETE FROM purchase_order_detail WHERE id_po = ?");
            $stmt->execute([$id_po]);

            $stmt = $conn->prepare("DELETE FROM purchase_order WHERE id_po = ?");
            $stmt->execute([$id_po]);

            return $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            error_log("Error deleting PO: " . $e->getMessage());
            return false;
        }
    } else {
        // JSON mode - tidak support edit
        return false;
    }
}

// --- Handle POST (ubah status / hapus) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$useDatabase) {
        // JSON mode - tidak support editing
        $error = "Fitur edit hanya tersedia saat database terkoneksi.";
    } elseif (isset($_POST['action']) && $_POST['action'] === 'update_status') {
        $id_po = $_POST['id_po'];
        $new_status = $_POST['status'];

        $allowed_statuses = ['Dikirim', 'Diproses', 'Selesai'];
        if (!in_array($new_status, $allowed_statuses)) {
            $error = "Status tidak valid";
        } else {
            try {
                $stmt = $conn->prepare("UPDATE purchase_order SET status = ? WHERE id_po = ?");
                $stmt->execute([$new_status, $id_po]);

                // Bikin URL balik dengan filter
                $redirect_url = "index.php";
                $params_url = [];
                if (!empty($_GET['status']))
                    $params_url[] = "status=" . $_GET['status'];
                if (!empty($_GET['start_date']))
                    $params_url[] = "start_date=" . $_GET['start_date'];
                if (!empty($_GET['end_date']))
                    $params_url[] = "end_date=" . $_GET['end_date'];
                if (!empty($_GET['page']))
                    $params_url[] = "page=" . $_GET['page'];

                if (!empty($params_url)) {
                    $redirect_url .= "?" . implode('&', $params_url);
                }

                header("Location: " . $redirect_url);
                exit();
            } catch (Exception $e) {
                $error = $e->getMessage();
            }
        }
    }

    if (isset($_POST['action']) && $_POST['action'] === 'delete_po') {
        $id_po = $_POST['id_po'];
        $deleted = deletePO($id_po);

        if ($deleted) {
            header("Location: index.php?deleted=1");
            exit();
        } else {
            $error = "Gagal menghapus PO. Pastikan PO tidak terkait dengan data lain.";
        }
    }
}

// --- Cari PO yang dekat due date (7 hari ke depan) dan cache perhitungan ---
$today = new DateTime();
$near_due_po = [];
$due_dates_cache = []; // Cache for DateTime calculations

foreach ($purchase_orders as $po) {
    // Check apakah tanggal_due ada dan tidak null
    if (!isset($po['tanggal_due']) || empty($po['tanggal_due'])) {
        $due_dates_cache[$po['id_po']] = ['date' => null, 'days' => null, 'class' => ''];
        continue;
    }
    
    try {
        $due_date = new DateTime($po['tanggal_due']);
        $interval = $today->diff($due_date);
        $days_until_due = $interval->format('%r%a');
        
        // Cache hasil kalkulasi
        $due_class = '';
        if ($days_until_due <= 7 && $days_until_due >= 0 && $po['status'] !== 'Selesai') {
            $due_class = 'due-soon';
            $near_due_po[] = $po;
        } elseif ($days_until_due < 0 && $po['status'] !== 'Selesai') {
            $due_class = 'due-passed';
        }
        
        $due_dates_cache[$po['id_po']] = [
            'date' => $due_date,
            'days' => $days_until_due,
            'class' => $due_class
        ];
    } catch (Exception $e) {
        // Skip jika tanggal invalid
        $due_dates_cache[$po['id_po']] = ['date' => null, 'days' => null, 'class' => ''];
        continue;
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Purchase Order - Sistem Stok Barang</title>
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

        /* Alert Box */
        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            display: flex;
            align-items: center;
        }

        .alert-warning {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            color: #856404;
        }

        .alert-info {
            background-color: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }

        .alert-error {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }

        .alert-success {
            background-color: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }

        .alert-icon {
            margin-right: 12px;
            font-size: 1.5rem;
        }

        /* Filter and Button Container */
        .filter-container {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            background: #fff;
            padding: 16px 24px;
            border-radius: 8px;
            border: 1px solid #e0e0e0;
        }

        .filter-group {
            display: flex;
            align-items: center;
            gap: 16px;
            flex-wrap: wrap;
        }

        .form-group {
            display: flex;
            flex-direction: column;
        }

        .form-group label {
            margin-bottom: 8px;
            font-weight: 500;
            color: #495057;
            font-size: 0.875rem;
        }

        .form-group select, .form-group input {
            padding: 8px 12px;
            border: 1px solid #ced4da;
            border-radius: 6px;
            font-size: 0.875rem;
            min-width: 120px;
        }

        .date-filter-group {
    display: flex;
    gap: 8px;       /* jarak antara start & end */
    align-items: center;
}

.date-filter-group input[type="date"] {
    padding: 6px 10px;
    border: 1px solid #ced4da;
    border-radius: 6px;
    font-size: 0.875rem;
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

        .btn-success {
            background-color: #28a745;
            color: #fff;
            border-color: #28a745;
        }

        .btn-success:hover {
            background-color: #218838;
            border-color: #218838;
        }

        .btn-danger {
            background-color: #dc3545;
            color: #fff;
            border-color: #dc3545;
        }

        .btn-danger:hover {
            background-color: #c82333;
            border-color: #c82333;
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

        .btn-info {
            background-color: #17a2b8;
            color: #fff;
            border-color: #17a2b8;
        }

        .btn-info:hover {
            background-color: #138496;
            border-color: #138496;
        }

        .btn-sm {
            padding: 6px 12px;
            font-size: 0.75rem;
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

        /* Status Badges - Diperbaiki dan dirapihkan */
        .status-badge {
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            text-align: center;
            display: inline-block;
            min-width: 80px;
        }

        .status-dikirim {
            background-color: #e8f4ff;
            color: #0066cc;
            border: 1px solid #b3d9ff;
        }

        .status-diproses {
            background-color: #fff8e1;
            color: #ff8f00;
            border: 1px solid #ffecb3;
        }

        .status-selesai {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: 1px solid #c8e6c9;
        }

        /* Due Date Warning */
        .due-soon {
            background-color: #fff3cd !important;
            font-weight: 600;
        }

        .due-passed {
            background-color: #f8d7da !important;
            font-weight: 600;
        }

        /* Status Form */
        .status-form {
            display: inline-block;
            margin-right: 5px;
        }

        /* Delete Form */
        .delete-form {
            display: inline-block;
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
            
            .filter-container {
                flex-direction: column;
                gap: 16px;
                align-items: flex-start;
            }
            
            .filter-group {
                width: 100%;
                justify-content: space-between;
                flex-wrap: wrap;
            }
            
            .date-filter-group {
                flex-direction: column;
                align-items: flex-start;
                gap: 4px;
            }
            
            table {
                font-size: 0.8rem;
            }
            
            table td {
                padding: 8px;
            }
            
            .btn-sm {
                padding: 4px 8px;
                font-size: 0.7rem;
            }
            
            .status-badge {
                min-width: 70px;
                font-size: 0.7rem;
                padding: 4px 8px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <!-- Sidebar -->
        <div class="sidebar">
            <div class="sidebar-header">
                <h2>Stok Barang</h2>
            </div>
            <ul class="nav-menu">
                <li><a href="../index.php">Dashboard</a></li>
                <li><a href="../data-barang.php">Data Barang</a></li>
                <li><a href="../barang-masuk.php">Barang Masuk</a></li>
                <li><a href="../barang-keluar.php">Barang Keluar</a></li>
                <li><a href="index.php" class="active">Purchase Orders</a></li>
            </ul>
        </div>

        <!-- Main Content -->
        <div class="main-content">
            <header>
                <h1>Purchase Orders</h1>
                <a href="tambah-po.php" class="btn btn-primary">Tambah PO Baru</a>
            </header>

            <!-- Tampilkan error jika ada -->
            <?php if (isset($error)): ?>
                    <div class="alert alert-error">
                        <span class="alert-icon">❌</span>
                        <div>
                            <strong>Error:</strong> <?= $error ?>
                        </div>
                    </div>
            <?php endif; ?>

            <!-- Tampilkan sukses jika ada -->
            <?php if (isset($_GET['deleted']) && $_GET['deleted'] == 1): ?>
                    <div class="alert alert-success">
                        <span class="alert-icon">✅</span>
                        <div>
                            <strong>Sukses:</strong> PO berhasil dihapus.
                        </div>
                    </div>
            <?php endif; ?>

            <!-- Alert untuk PO yang mendekati due date -->
            <?php if (!empty($near_due_po)): ?>
                    <div class="alert alert-warning">
                        <span class="alert-icon">⚠️</span>
                        <div>
                            <strong>Peringatan:</strong> Terdapat <?= count($near_due_po) ?> Purchase Order yang akan jatuh tempo dalam 7 hari ke depan atau telah melewati due date.
                        </div>
                    </div>
            <?php endif; ?>

            <!-- Filter dan Statistik -->
            <div class="filter-container">
                <div class="filter-group">
                    <div class="form-group">
                        <label for="statusFilter">Filter Status:</label>
                        <select id="statusFilter" onchange="applyFilters()">
                            <option value="">Semua Status</option>
                            <option value="Dikirim" <?= $status_filter === 'Dikirim' ? 'selected' : '' ?>>Dikirim</option>
                            <option value="Diproses" <?= $status_filter === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                            <option value="Selesai" <?= $status_filter === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                        </select>
                    </div>

                    <div class="form-group">
    <label for="dateRange">Filter Tanggal:</label>
    <div class="date-filter-group">
        <input type="date" id="startDate" name="start_date" value="<?= $start_date ?>">
        <span>s/d</span>
        <input type="date" id="endDate" name="end_date" value="<?= $end_date ?>">
    </div>
</div>

                    
                    <div class="form-group">
                        <label>&nbsp;</label>
                        <button onclick="applyFilters()" class="btn btn-primary">Terapkan Filter</button>
                    </div>
                </div>
                
                <div>
                    <span>Total PO: <?= count($purchase_orders) ?></span>
                </div>
            </div>

            <!-- Tabel Purchase Order -->
            <div class="table-container">
                <h2>Daftar Purchase Order</h2>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nomor PO</th>
                                <th>Tanggal Order</th>
                                <th>Tanggal Due</th>
                                <th>Customer</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Keterangan</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($purchase_orders)): ?>
                                        <tr>
                                            <td colspan="9" style="text-align: center;">Tidak ada data purchase order</td>
                                        </tr>
                            <?php else: ?>
                                        <?php foreach ($purchase_orders as $index => $po): ?>
                                                    <?php
                                                    // Gunakan cache yang sudah dihitung sebelumnya
                                                    $cache = $due_dates_cache[$po['id_po']] ?? ['date' => null, 'days' => null, 'class' => ''];
                                                    $due_class = $cache['class'];
                                                    $days_until_due = $cache['days'];
                                                    
                                                    // Tentukan class status badge
                                                    $status_class = 'status-' . strtolower($po['status']);
                                                    ?>
                                                    <tr>
                                                        <td><?= $index + 1 ?></td>
                                                        <td><?= htmlspecialchars($po['nomor_po'] ?? $po['id_po'] ?? '-') ?></td>
                                                        <td><?= date('d M Y', strtotime($po['tanggal_order'])) ?></td>
                                                        <td class="<?= $due_class ?>">
                                                            <?= date('d M Y', strtotime($po['tanggal_due'])) ?>
                                                            <?php if ($due_class === 'due-soon'): ?>
                                                                        <br><small>(<?= $days_until_due ?> hari lagi)</small>
                                                            <?php elseif ($due_class === 'due-passed'): ?>
                                                                        <br><small>(Terlambat <?= abs($days_until_due) ?> hari)</small>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td><?= htmlspecialchars($po['customer'] ?? '-') ?></td>
                                                        <td>Rp <?= number_format($po['total'] ?? 0, 0, ',', '.') ?></td>
                                                        <td>
                                                            <span class="status-badge <?= $status_class ?>">
                                                                <?= $po['status'] ?>
                                                            </span>
                                                        </td>
                                                        <td><?= htmlspecialchars($po['keterangan'] ?? '-') ?></td>
                                                        <td>
                                                            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                                                <a href="detail-po.php?id=<?= $po['id_po'] ?>" class="btn btn-info btn-sm">Detail</a>
                                                
                                                                <!-- Form Ubah Status -->
                                                                <form method="POST" class="status-form">
                                                                    <input type="hidden" name="action" value="update_status">
                                                                    <input type="hidden" name="id_po" value="<?= $po['id_po'] ?>">
                                                                    <select name="status" onchange="this.form.submit()" class="btn btn-warning btn-sm">
                                                                        <option value="Dikirim" <?= $po['status'] === 'Dikirim' ? 'selected' : '' ?>>Dikirim</option>
                                                                        <option value="Diproses" <?= $po['status'] === 'Diproses' ? 'selected' : '' ?>>Diproses</option>
                                                                        <option value="Selesai" <?= $po['status'] === 'Selesai' ? 'selected' : '' ?>>Selesai</option>
                                                                    </select>
                                                                </form>
                                                
                                                                <!-- Form Hapus PO -->
                                                                <form method="POST" class="delete-form" onsubmit="return confirm('Apakah Anda yakin ingin menghapus PO ini? Tindakan ini tidak dapat dibatalkan.');">
                                                                    <input type="hidden" name="action" value="delete_po">
                                                                    <input type="hidden" name="id_po" value="<?= $po['id_po'] ?>">
                                                                    <button type="submit" class="btn btn-danger btn-sm">Hapus</button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                        <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script>
    function applyFilters() {
        const statusFilter = document.getElementById('statusFilter').value;
        const startDate = document.getElementById('startDate').value;
        const endDate = document.getElementById('endDate').value;
        
        let url = 'index.php';
        const params = [];
        
        if (statusFilter) {
            params.push('status=' + statusFilter);
        }
        
        if (startDate) {
            params.push('start_date=' + startDate);
        }
        
        if (endDate) {
            params.push('end_date=' + endDate);
        }
        
        if (params.length > 0) {
            url += '?' + params.join('&');
        }
        
        window.location.href = url;
    }

    // Set nilai default untuk filter tanggal jika tidak ada nilai
    document.addEventListener('DOMContentLoaded', function() {
        const startDate = document.getElementById('startDate');
        const endDate = document.getElementById('endDate');
        
        // Jika tidak ada nilai, biarkan kosong
        if (!startDate.value) {
            startDate.value = '';
        }
        if (!endDate.value) {
            endDate.value = '';
        }
    });
    </script>
</body>
</html>