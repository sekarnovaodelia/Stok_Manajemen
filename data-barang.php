<?php
require_once 'config/database.php';

// Handle CRUD operations
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $nama = $_POST['nama'] ?? '';
        $harga = is_numeric($_POST['harga']) ? (float) $_POST['harga'] : 0;
        $stok = is_numeric($_POST['stok']) ? (int) $_POST['stok'] : 0;

        // Cek apakah barang dengan nama yang sama sudah ada
        $stmt = $pdo->prepare("SELECT * FROM barang WHERE nama = ?");
        $stmt->execute([$nama]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Jika sudah ada, update stok dan harga (jika ingin harga ikut update)
            $newStok = $existing['stok'] + $stok;
            $stmt = $pdo->prepare("UPDATE barang SET stok = ?, harga = ?, updated_at = NOW() WHERE id_barang = ?");
            $stmt->execute([$newStok, $harga, $existing['id_barang']]);
            $success = "Stok barang berhasil ditambah!";
        } else {
            // Jika belum ada, insert baru
            $stmt = $pdo->prepare("INSERT INTO barang (nama, harga, stok) VALUES (?, ?, ?)");
            $stmt->execute([$nama, $harga, $stok]);
            $success = "Data barang berhasil ditambahkan!";
        }
    }

    if ($action === 'update') {
        $id_barang = $_POST['id'] ?? '';
        $nama = $_POST['nama'] ?? '';
        $harga = is_numeric($_POST['harga']) ? (float) $_POST['harga'] : 0;
        $stok = is_numeric($_POST['stok']) ? (int) $_POST['stok'] : 0;

        // Validasi input
        if (!empty($id_barang) && !empty($nama)) {
            $stmt = $pdo->prepare("UPDATE barang SET nama = ?, harga = ?, stok = ?, updated_at = NOW() WHERE id_barang = ?");
            $result = $stmt->execute([$nama, $harga, $stok, $id_barang]);

            if ($result) {
                $success = "Data barang berhasil diupdate!";
            } else {
                $error = "Gagal mengupdate data barang!";
            }
        } else {
            $error = "Data yang diinput tidak valid!";
        }
    }

    if ($action === 'delete') {
        $id_barang = $_POST['id'] ?? '';

        if (!empty($id_barang)) {
            $stmt = $pdo->prepare("DELETE FROM barang WHERE id_barang = ?");
            $result = $stmt->execute([$id_barang]);

            if ($result) {
                $success = "Data barang berhasil dihapus!";
            } else {
                $error = "Gagal menghapus data barang!";
            }
        } else {
            $error = "ID barang tidak valid!";
        }
    }
}

// Search functionality
$search = $_GET['search'] ?? '';

if ($useDatabase) {
    // Dari SQL
    $whereClause = '';
    $params = [];

    if (!empty($search)) {
        $whereClause = "WHERE nama LIKE ?";
        $params[] = "%$search%";
    }

    // Pagination setup
    $itemsPerPage = 50;
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $page = max(1, $page);
    $offset = ($page - 1) * $itemsPerPage;

    // Hitung total data
    $countSql = "SELECT COUNT(*) as total FROM barang $whereClause";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'];
    $totalPages = ceil($totalItems / $itemsPerPage);

    // Get barang data dengan pagination
    $sql = "SELECT * FROM barang $whereClause ORDER BY nama ASC LIMIT $itemsPerPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $barangList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Hitung total barang
    $totalBarang = $pdo->query("SELECT COUNT(*) as total FROM barang")->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
} else {
    // Dari JSON dummy data
    $barangList = getJSON('barang');

    // Filter by search
    if (!empty($search)) {
        $barangList = array_filter($barangList, function ($item) use ($search) {
            return stripos($item['nama'], $search) !== false;
        });
    }

    // Pagination setup
    $itemsPerPage = 50;
    $page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
    $page = max(1, $page);
    $offset = ($page - 1) * $itemsPerPage;

    $totalItems = count($barangList);
    $totalPages = ceil($totalItems / $itemsPerPage);

    // Apply pagination
    $barangList = array_slice(array_values($barangList), $offset, $itemsPerPage);
    $totalBarang = $totalItems;
}

?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Barang - Sistem Stok Barang</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>

<body>
    <div class="container">
        <!-- Sidebar -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Stok Barang</h2>
            </div>
            <ul class="nav-menu">
                <li><a href="index.php">Dashboard</a></li>
                <li><a href="data-barang.php" class="active">Data Barang</a></li>
                <li><a href="barang-masuk.php">Barang Masuk</a></li>
                <li><a href="barang-keluar.php">Barang Keluar</a></li>
                <li><a href="purchase-order/index.php">Purchase Orders</a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="main-content">
            <header>
                <h1>Data Barang</h1>
            </header>

            <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?= $success ?></div>
            <?php endif; ?>

            <?php if (isset($error)): ?>
                    <div class="alert alert-error"><?= $error ?></div>
            <?php endif; ?>

            <!-- Search and Add Button -->
            <div class="search-container">
                <form method="GET" style="display: flex; align-items: flex-end; gap: 10px; flex: 1;">
                    <div class="form-group search-input">
                        <label for="search">Cari Nama Barang:</label>
                        <input type="text" id="search" name="search" placeholder="Masukkan nama barang..."
                            value="<?= htmlspecialchars($search) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary">Cari</button>
                </form>
                <button type="button" class="btn btn-primary" onclick="openModal('addModal')">Tambah Barang</button>
            </div>

            <!-- Data Table -->
            <div class="table-container">
                <h2>Daftar Barang (Total Barang: <?= number_format($totalBarang) ?>)</h2>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nama</th>
                                <th>Tanggal Update</th>
                                <th>Harga</th>
                                <th>Stok</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($barangList)): ?>
                                    <tr>
                                        <td colspan="6" style="text-align: center;">Tidak ada data barang</td>
                                    </tr>
                            <?php else: ?>
                                    <?php foreach ($barangList as $index => $item): ?>
                                            <tr>
                                                <td><?= $offset + $index + 1 ?></td>
                                                <td><?= htmlspecialchars($item['nama']) ?></td>
                                                <td><?= formatTanggal($item['updated_at']) ?></td>
                                                <td><?= formatRupiah($item['harga']) ?></td>
                                                <td><?= number_format($item['stok']) ?></td>
                                                <td>
                                                    <button class="btn btn-warning btn-sm"
                                                        onclick="editItem(<?= htmlspecialchars(json_encode($item)) ?>)">Edit</button>
                                                    <button class="btn btn-danger btn-sm"
                                                        onclick='deleteItem(<?= $item['id_barang'] ?>, <?= json_encode($item['nama']) ?>')>Hapus</button>
                                                </td>
                                            </tr>
                                    <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <?php if ($totalPages > 1): ?>
                        <div class="pagination">
                            <div class="pagination-info">
                                Menampilkan <?= number_format($offset + 1) ?>-<?= number_format(min($offset + $itemsPerPage, $totalItems)) ?> dari <?= number_format($totalItems) ?> data
                            </div>
                            <div class="pagination-controls">
                                <?php if ($page > 1): ?>
                                        <a href="?page=1<?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm">Awal</a>
                                        <a href="?page=<?= $page - 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm">Sebelumnya</a>
                                <?php endif; ?>

                                <?php
                                $startPage = max(1, $page - 2);
                                $endPage = min($totalPages, $page + 2);

                                for ($i = $startPage; $i <= $endPage; $i++):
                                    ?>
                                        <a href="?page=<?= $i ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" 
                                           class="btn btn-sm <?= $i === $page ? 'active' : '' ?>"><?= $i ?></a>
                                <?php endfor; ?>

                                <?php if ($page < $totalPages): ?>
                                        <a href="?page=<?= $page + 1 ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm">Selanjutnya</a>
                                        <a href="?page=<?= $totalPages ?><?= !empty($search) ? '&search=' . urlencode($search) : '' ?>" class="btn btn-sm">Akhir</a>
                                <?php endif; ?>
                            </div>
                        </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Add Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Tambah Barang</h2>
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="form-group">
                    <label for="nama">Nama Barang:</label>
                    <input type="text" id="nama" name="nama" required>
                </div>
                <div class="form-group">
                    <label for="harga">Harga:</label>
                    <input type="number" id="harga" name="harga" min="0" required>
                </div>
                <div class="form-group">
                    <label for="stok">Stok:</label>
                    <input type="number" id="stok" name="stok" min="0" value="0" required>
                </div>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </form>
        </div>
    </div>

    <!-- Edit Modal -->
    <div id="editModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('editModal')">&times;</span>
            <h2>Edit Barang</h2>
            <form method="POST" id="editForm">
                <input type="hidden" name="action" value="update">
                <input type="hidden" name="id" id="editId">
                <div class="form-group">
                    <label for="editNama">Nama Barang:</label>
                    <input type="text" id="editNama" name="nama" required>
                </div>
                <div class="form-group">
                    <label for="editHarga">Harga:</label>
                    <input type="number" id="editHarga" name="harga" min="0" required>
                </div>
                <div class="form-group">
                    <label for="editStok">Stok:</label>
                    <input type="number" id="editStok" name="stok" min="0" required>
                </div>
                <button type="submit" class="btn btn-primary">Update</button>
            </form>
        </div>
    </div>

    <!-- Delete Form -->
    <form method="POST" id="deleteForm">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id" id="deleteId">
    </form>

    <script>
        // Modal functions
        function openModal(modalId) {
            document.getElementById(modalId).style.display = 'block';
        }

        function closeModal(modalId) {
            document.getElementById(modalId).style.display = 'none';
        }

        // Edit item function
        function editItem(item) {
            document.getElementById('editId').value = item.id_barang;
            document.getElementById('editNama').value = item.nama;
            document.getElementById('editHarga').value = item.harga;
            document.getElementById('editStok').value = item.stok;
            openModal('editModal');
        }

        // Delete item function
        function deleteItem(id, nama) {
            if (confirm(`Apakah Anda yakin ingin menghapus barang "${nama}"?`)) {
                document.getElementById('deleteId').value = id;
                document.getElementById('deleteForm').submit();
            }
        }

        // Close modal when clicking outside
        window.onclick = function (event) {
            if (event.target.classList.contains('modal')) {
                const modals = document.getElementsByClassName('modal');
                for (let i = 0; i < modals.length; i++) {
                    modals[i].style.display = 'none';
                }
            }
        }
    </script>
</body>

</html>