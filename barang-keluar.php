<?php
require_once 'config/database.php';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $id_barang = $_POST['id_barang'] ?? '';
        $nama = $_POST['nama'] ?? '';
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $harga = $_POST['harga'] ?? 0;
        $jumlah = $_POST['jumlah'] ?? 0;

        $stmt = $pdo->prepare("SELECT id_barang, nama, harga, stok FROM barang WHERE id_barang = ?");
        $stmt->execute([$id_barang]);
        $barang = $stmt->fetch();

        if ($barang) {
            $currentStok = $barang['stok'] ?? 0;
            if ($currentStok >= $jumlah) {
                $stmt = $pdo->prepare("UPDATE barang SET stok = stok - ?, updated_at = NOW() WHERE id_barang = ?");
                $stmt->execute([$jumlah, $id_barang]);

                $stmt = $pdo->prepare("INSERT INTO barang_keluar (id_barang, nama, tanggal, harga, jumlah, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$id_barang, $nama, $tanggal, $harga, $jumlah]);

                $success = "Barang keluar berhasil ditambahkan!";
            } else {
                $error = "Stok tidak mencukupi! Stok tersedia: " . number_format($currentStok);
            }
        } else {
            $error = "Barang tidak ditemukan!";
        }
    }

    if ($action === 'delete') {
        $id_keluar = $_POST['id_keluar'] ?? 0;

        $stmt = $pdo->prepare("SELECT * FROM barang_keluar WHERE id_keluar = ?");
        $stmt->execute([$id_keluar]);
        $barangKeluar = $stmt->fetch();

        if ($barangKeluar) {
            $stmt = $pdo->prepare("UPDATE barang SET stok = stok + ?, updated_at = NOW() WHERE id_barang = ?");
            $stmt->execute([$barangKeluar['jumlah'] ?? 0, $barangKeluar['id_barang'] ?? 0]);

            $stmt = $pdo->prepare("DELETE FROM barang_keluar WHERE id_keluar = ?");
            $stmt->execute([$id_keluar]);

            $success = "Data barang keluar berhasil dihapus!";
        }
    }
}

// Filter by month
$month = $_GET['month'] ?? date('Y-m');

if ($useDatabase) {
    // Dari SQL
    $whereClause = "WHERE DATE_FORMAT(bk.tanggal, '%Y-%m') = ?";
    $params = [$month];

    // Pagination setup
    $itemsPerPage = 50;
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $page = max(1, $page);
    $offset = ($page - 1) * $itemsPerPage;

    // Hitung total data untuk pagination
    $countSql = "SELECT COUNT(*) as total FROM barang_keluar bk $whereClause";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    $totalPages = ceil($totalItems / $itemsPerPage);

    // Total barang keluar bulan ini
    $totalBarangStmt = $pdo->prepare("SELECT COUNT(*) FROM barang_keluar bk $whereClause");
    $totalBarangStmt->execute($params);
    $totalBarang = $totalBarangStmt->fetchColumn() ?? 0;

    // Ambil data barang keluar
    $sql = "SELECT bk.*, b.stok as current_stok 
            FROM barang_keluar bk 
            LEFT JOIN barang b ON bk.id_barang = b.id_barang 
            $whereClause
            ORDER BY bk.tanggal DESC, bk.created_at DESC
            LIMIT $itemsPerPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $barangKeluarList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get available months
    $monthsStmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(tanggal, '%Y-%m') as month FROM barang_keluar ORDER BY month DESC");
    $availableMonths = $monthsStmt->fetchAll(PDO::FETCH_ASSOC);

    // Get available barang untuk dropdown, hanya yang stok > 0
    $barangStmt = $pdo->query("SELECT id_barang, nama, harga, stok FROM barang WHERE stok > 0 ORDER BY nama");
    $availableBarang = $barangStmt->fetchAll(PDO::FETCH_ASSOC);
} else {
    // Dari JSON dummy data
    $barangKeluarList = getJSON('barang_keluar');

    // Filter by month
    $barangKeluarList = array_filter($barangKeluarList, function ($item) use ($month) {
        return substr($item['tanggal'], 0, 7) == $month;
    });

    // Add current stock info
    $barangList = getJSON('barang');
    foreach ($barangKeluarList as &$bk) {
        foreach ($barangList as $b) {
            if ($b['id_barang'] == $bk['id_barang']) {
                $bk['current_stok'] = $b['stok'];
                break;
            }
        }
    }

    // Pagination setup
    $itemsPerPage = 50;
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $page = max(1, $page);
    $offset = ($page - 1) * $itemsPerPage;

    $totalItems = count($barangKeluarList);
    $totalPages = ceil($totalItems / $itemsPerPage);
    $barangKeluarList = array_slice(array_values($barangKeluarList), $offset, $itemsPerPage);
    $totalBarang = $totalItems;

    // Get available months
    $allKeluar = getJSON('barang_keluar');
    $months = [];
    foreach ($allKeluar as $item) {
        $m = substr($item['tanggal'], 0, 7);
        if (!isset($months[$m])) {
            $months[$m] = ['month' => $m];
        }
    }
    $availableMonths = array_values($months);
    usort($availableMonths, function ($a, $b) {
        return strcmp($b['month'], $a['month']);
    });

    // Get available barang, hanya yang stok > 0
    $availableBarang = array_filter(getJSON('barang'), function ($b) {
        return $b['stok'] > 0;
    });
}

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Keluar - Sistem Stok Barang</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        /* CSS tambahan */
        .table-container table th, .table-container table td { padding: 8px 5px; }
        .table-container table th:nth-child(1), .table-container table td:nth-child(1){width:5%;}
        .table-container table th:nth-child(2), .table-container table td:nth-child(2){width:10%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .table-container table th:nth-child(3), .table-container table td:nth-child(3){width:25%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
        .table-container table th:nth-child(4), .table-container table td:nth-child(4){width:10%;}
        .table-container table th:nth-child(5), .table-container table td:nth-child(5),
        .table-container table th:nth-child(7), .table-container table td:nth-child(7){width:15%;text-align:right;}
        .table-container table th:nth-child(6), .table-container table td:nth-child(6),
        .table-container table th:nth-child(8), .table-container table td:nth-child(8){width:10%;text-align:center;}
        .table-container table th:nth-child(9), .table-container table td:nth-child(9){width:10%;text-align:center;}
    </style>
</head>
<body>
<div class="container">
    <!-- Sidebar -->
    <nav class="sidebar">
        <div class="sidebar-header"><h2>Stok Barang</h2></div>
        <ul class="nav-menu">
            <li><a href="index.php">Dashboard</a></li>
            <li><a href="data-barang.php">Data Barang</a></li>
            <li><a href="barang-masuk.php">Barang Masuk</a></li>
            <li><a href="barang-keluar.php" class="active">Barang Keluar</a></li>
            <li><a href="purchase-order/index.php">Purchase Orders</a></li>
        </ul>
    </nav>

    <!-- Main Content -->
    <div class="main-content">
        <header><h1>Barang Keluar</h1></header>

        <?php if (isset($success)): ?>
                <div class="alert alert-success"><?= htmlspecialchars($success ?? '') ?></div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
                <div class="alert alert-error"><?= htmlspecialchars($error ?? '') ?></div>
        <?php endif; ?>

        <!-- Filter & Add -->
        <div class="filter-container">
            <div class="form-group">
                <label for="monthFilter">Filter Bulan:</label>
                <select id="monthFilter" onchange="filterByMonth(this.value)">
                    <option value="<?= date('Y-m') ?>" <?= $month == date('Y-m') ? 'selected' : '' ?>>Bulan Ini</option>
                    <?php foreach ($availableMonths as $monthData):
                        $monthValue = $monthData['month'] ?? '';
                        $monthName = date('F Y', strtotime($monthValue . '-01'));
                        ?>
                            <option value="<?= htmlspecialchars($monthValue) ?>" <?= $month == $monthValue ? 'selected' : '' ?>>
                                <?= htmlspecialchars($monthName) ?>
                            </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="button" class="btn btn-primary" onclick="openModal('addModal')">Tambah Barang Keluar</button>
        </div>

        <!-- Data Table -->
        <div class="table-container">
            <h2>
                Data Barang Keluar - <?= date('F Y', strtotime($month . '-01')) ?>
                <span style="float: right; font-size: 16px; font-weight: normal;">Total Barang: <?= number_format($totalBarang ?? 0) ?></span>
            </h2>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>No</th><th>ID Barang</th><th>Nama Barang</th><th>Tanggal</th>
                            <th>Harga</th><th>Jumlah Keluar</th><th>Total Nilai</th><th>Stok Sisa</th><th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($barangKeluarList)): ?>
                            <tr><td colspan="9" style="text-align:center;">Tidak ada data barang keluar</td></tr>
                    <?php else: ?>
                            <?php foreach ($barangKeluarList as $index => $item): ?>
                                    <tr>
                                        <td><?= $index + 1 + $offset ?></td>
                                        <td><?= htmlspecialchars($item['id_barang'] ?? '') ?></td>
                                        <td title="<?= htmlspecialchars($item['nama'] ?? '') ?>"><?= htmlspecialchars($item['nama'] ?? '') ?></td>
                                        <td><?= htmlspecialchars(formatTanggal($item['tanggal'] ?? '')) ?></td>
                                        <td style="text-align:right;"><?= htmlspecialchars(formatRupiah($item['harga'] ?? 0)) ?></td>
                                        <td style="text-align:center;"><?= htmlspecialchars(number_format($item['jumlah'] ?? 0)) ?></td>
                                        <td style="text-align:right;"><?= htmlspecialchars(formatRupiah(($item['harga'] ?? 0) * ($item['jumlah'] ?? 0))) ?></td>
                                        <td style="text-align:center;"><?= htmlspecialchars(number_format($item['current_stok'] ?? 0)) ?></td>
                                        <td style="text-align:center;">
                                            <button class="btn btn-danger btn-sm" onclick="deleteItem(<?= htmlspecialchars($item['id_keluar'] ?? 0) ?>,'<?= htmlspecialchars($item['nama'] ?? '') ?>')">Hapus</button>
                                        </td>
                                    </tr>
                            <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <div class="pagination-info">
                                Menampilkan <?= number_format($offset + 1) ?>-<?= number_format(min($offset + $itemsPerPage, $totalItems)) ?> dari <?= number_format($totalItems) ?> data
                            </div>
                            <div class="pagination-controls">
                                <?php if ($page > 1): ?>
                                        <a href="?month=<?= $month ?>&page=1" class="btn btn-sm">Awal</a>
                                        <a href="?month=<?= $month ?>&page=<?= $page - 1 ?>" class="btn btn-sm">Sebelumnya</a>
                                <?php endif; ?>
                                <?php for ($i = max(1, $page - 2); $i <= min($totalPages, $page + 2); $i++): ?>
                                        <a href="?month=<?= $month ?>&page=<?= $i ?>" class="btn btn-sm <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                                <?php endfor; ?>
                                <?php if ($page < $totalPages): ?>
                                        <a href="?month=<?= $month ?>&page=<?= $page + 1 ?>" class="btn btn-sm">Selanjutnya</a>
                                        <a href="?month=<?= $month ?>&page=<?= $totalPages ?>" class="btn btn-sm">Akhir</a>
                                <?php endif; ?>
                            </div>
                        </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>

<!-- Add Modal -->
<div id="addModal" class="modal">
    <div class="modal-content">
        <span class="close" onclick="closeModal('addModal')">&times;</span>
        <h2>Tambah Barang Keluar</h2>
        <form method="POST">
            <input type="hidden" name="action" value="create">
            <input type="hidden" id="id_barang" name="id_barang">

            <div class="form-group">
                <label for="nama">Nama Barang:</label>
                <input list="barangList" id="nama" name="nama" onchange="updateBarangInfoByName()" required>
                <datalist id="barangList">
                    <?php foreach ($availableBarang as $barang): ?>
                            <option value="<?= htmlspecialchars($barang['nama'] ?? '') ?>" data-id="<?= htmlspecialchars($barang['id_barang'] ?? '') ?>" data-harga="<?= htmlspecialchars($barang['harga'] ?? 0) ?>" data-stok="<?= htmlspecialchars($barang['stok'] ?? 0) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>

            <div class="form-group">
                <label for="harga">Harga:</label>
                <input type="number" id="harga" name="harga" readonly required>
            </div>
            <div class="form-group">
                <label for="jumlah">Jumlah:</label>
                <input type="number" id="jumlah" name="jumlah" min="1" required oninput="hitungTotal()">
                <small id="stokInfo" style="color:#666;"></small>
            </div>
            <div class="form-group">
                <label for="total">Total Nilai:</label>
                <input type="text" id="total" name="total" readonly style="background-color:#f5f5f5;">
            </div>
            <div class="form-group">
                <label for="tanggal">Tanggal:</label>
                <input type="date" id="tanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required>
            </div>
            <button type="submit" class="btn btn-primary">Simpan</button>
        </form>
    </div>
</div>

<!-- Delete Form -->
<form method="POST" id="deleteForm" style="display:none;">
    <input type="hidden" name="action" value="delete">
    <input type="hidden" name="id_keluar" id="deleteId">
</form>

<script>
function filterByMonth(month){window.location.href='barang-keluar.php?month='+month;}
function openModal(id){document.getElementById(id).style.display='block';}
function closeModal(id){document.getElementById(id).style.display='none';}
function updateBarangInfoByName(){
    const namaInput = document.getElementById('nama').value;
    const options = document.querySelectorAll('#barangList option');
    let found = false;
    options.forEach(option=>{
        if(option.value===namaInput){
            document.getElementById('id_barang').value=option.dataset.id;
            document.getElementById('harga').value=option.dataset.harga;
            document.getElementById('jumlah').setAttribute('max',option.dataset.stok);
            document.getElementById('stokInfo').textContent='Stok tersedia: '+parseInt(option.dataset.stok).toLocaleString('id-ID');
            found=true;
        }
    });
    if(!found){document.getElementById('id_barang').value='';document.getElementById('harga').value='';document.getElementById('jumlah').value='';document.getElementById('stokInfo').textContent='';}
    document.getElementById('total').value='';
}
function hitungTotal(){
    const harga=parseFloat(document.getElementById('harga').value)||0;
    const jumlah=parseFloat(document.getElementById('jumlah').value)||0;
    const total=harga*jumlah;
    document.getElementById('total').value=total.toLocaleString('id-ID',{style:'currency',currency:'IDR',minimumFractionDigits:0});
}
function deleteItem(id,nama){if(confirm('Apakah Anda yakin ingin menghapus data barang keluar "'+nama+'"?\nStok barang akan dikembalikan.')){document.getElementById('deleteId').value=id;document.getElementById('deleteForm').submit();}}
</script>
</body>
</html>
