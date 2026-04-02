<?php
require_once 'config/database.php';

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $nama = trim($_POST['nama'] ?? '');
        $tanggal = $_POST['tanggal'] ?? date('Y-m-d');
        $harga = $_POST['harga'] ?? 0;
        $jumlah = $_POST['jumlah'] ?? 0;

        try {
            $pdo->beginTransaction();

            // Cek barang (case insensitive)
            $stmt = $pdo->prepare("SELECT id_barang, stok, harga FROM barang WHERE LOWER(nama) = LOWER(?)");
            $stmt->execute([$nama]);
            $barang = $stmt->fetch();

            if ($barang) {
                $barang_id = $barang['id_barang'];

                // Cek entry existing
                $stmt = $pdo->prepare("SELECT id_masuk, jumlah FROM barang_masuk WHERE id_barang = ? AND tanggal = ? AND harga = ?");
                $stmt->execute([$barang_id, $tanggal, $harga]);
                $existingEntry = $stmt->fetch();

                if ($existingEntry) {
                    $newJumlah = ($existingEntry['jumlah'] ?? 0) + $jumlah;
                    $stmt = $pdo->prepare("UPDATE barang_masuk SET jumlah = ?, created_at = NOW() WHERE id_masuk = ?");
                    $stmt->execute([$newJumlah, $existingEntry['id_masuk']]);
                    $success = "Jumlah barang masuk diperbarui!";
                } else {
                    $stmt = $pdo->prepare("INSERT INTO barang_masuk (id_barang, nama, tanggal, harga, jumlah, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$barang_id, $nama, $tanggal, $harga, $jumlah]);
                    $success = "Barang masuk berhasil ditambahkan!";
                }

                $newStok = ($barang['stok'] ?? 0) + $jumlah;
                $stmt = $pdo->prepare("UPDATE barang SET stok = ?, harga = ?, updated_at = NOW() WHERE id_barang = ?");
                $stmt->execute([$newStok, $harga, $barang_id]);

            } else {
                $stmt = $pdo->prepare("INSERT INTO barang (nama, harga, stok, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())");
                $stmt->execute([$nama, $harga, $jumlah]);
                $barang_id = $pdo->lastInsertId();

                $stmt = $pdo->prepare("INSERT INTO barang_masuk (id_barang, nama, tanggal, harga, jumlah, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                $stmt->execute([$barang_id, $nama, $tanggal, $harga, $jumlah]);

                $success = "Barang baru berhasil ditambahkan!";
            }

            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Gagal memproses barang masuk: " . $e->getMessage();
        }
    }

    if ($action === 'delete') {
        $id_masuk = $_POST['id_masuk'] ?? 0;

        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare("SELECT * FROM barang_masuk WHERE id_masuk = ?");
            $stmt->execute([$id_masuk]);
            $barangMasuk = $stmt->fetch();

            if ($barangMasuk) {
                $stmt = $pdo->prepare("SELECT stok FROM barang WHERE id_barang = ?");
                $stmt->execute([$barangMasuk['id_barang'] ?? 0]);
                $currentStock = $stmt->fetchColumn() ?? 0;

                $newStock = $currentStock - ($barangMasuk['jumlah'] ?? 0);

                if ($newStock <= 0) {
                    // Delete barang + related entries
                    $stmt = $pdo->prepare("DELETE FROM barang_masuk WHERE id_barang = ?");
                    $stmt->execute([$barangMasuk['id_barang'] ?? 0]);

                    $stmt = $pdo->prepare("DELETE FROM barang_keluar WHERE id_barang = ?");
                    $stmt->execute([$barangMasuk['id_barang'] ?? 0]);

                    $stmt = $pdo->prepare("DELETE FROM barang WHERE id_barang = ?");
                    $stmt->execute([$barangMasuk['id_barang'] ?? 0]);

                    $success = "Data barang masuk berhasil dihapus! Barang \"" . htmlspecialchars($barangMasuk['nama'] ?? '') . "\" dihapus karena stok 0.";
                } else {
                    $stmt = $pdo->prepare("UPDATE barang SET stok = ?, updated_at = NOW() WHERE id_barang = ?");
                    $stmt->execute([$newStock, $barangMasuk['id_barang'] ?? 0]);

                    $stmt = $pdo->prepare("DELETE FROM barang_masuk WHERE id_masuk = ?");
                    $stmt->execute([$id_masuk]);

                    $success = "Data barang masuk berhasil dihapus! Stok barang \"" . htmlspecialchars($barangMasuk['nama'] ?? '') . "\" sekarang " . number_format($newStock) . ".";
                }

                $pdo->commit();
            } else {
                $error = "Data barang masuk tidak ditemukan!";
            }
        } catch (Exception $e) {
            $pdo->rollBack();
            $error = "Gagal menghapus barang masuk: " . $e->getMessage();
        }
    }
}

// Filter by month
$month = $_GET['month'] ?? date('Y-m');

if ($useDatabase) {
    // Dari SQL
    $whereClause = "WHERE DATE_FORMAT(bm.tanggal, '%Y-%m') = ?";
    $params = [$month];

    // Pagination
    $itemsPerPage = 50;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $offset = ($page - 1) * $itemsPerPage;

    // Total items
    $countSql = "SELECT COUNT(*) as total FROM barang_masuk bm $whereClause";
    $countStmt = $pdo->prepare($countSql);
    $countStmt->execute($params);
    $totalItems = $countStmt->fetch(PDO::FETCH_ASSOC)['total'] ?? 0;
    $totalPages = ceil($totalItems / $itemsPerPage);

    // Ambil data barang masuk
    $sql = "SELECT bm.*, b.stok as current_stok
            FROM barang_masuk bm
            LEFT JOIN barang b ON bm.id_barang = b.id_barang
            $whereClause
            ORDER BY bm.tanggal DESC, bm.created_at DESC
            LIMIT $itemsPerPage OFFSET $offset";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $barangMasukList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Bulan & existing barang
    $monthsStmt = $pdo->query("SELECT DISTINCT DATE_FORMAT(tanggal, '%Y-%m') as month FROM barang_masuk ORDER BY month DESC");
    $availableMonths = $monthsStmt->fetchAll(PDO::FETCH_ASSOC);

    $barangStmt = $pdo->query("SELECT nama, harga FROM barang ORDER BY nama");
    $existingBarang = $barangStmt->fetchAll(PDO::FETCH_ASSOC);

    // Total barang bulan ini
    $totalBarangStmt = $pdo->prepare("SELECT COUNT(*) FROM barang_masuk bm $whereClause");
    $totalBarangStmt->execute($params);
    $totalBarang = $totalBarangStmt->fetchColumn() ?? 0;
} else {
    // Dari JSON dummy data
    $barangMasukList = getJSON('barang_masuk');

    // Filter by month
    $barangMasukList = array_filter($barangMasukList, function ($item) use ($month) {
        return substr($item['tanggal'], 0, 7) == $month;
    });

    // Add current stock info
    $barangList = getJSON('barang');
    foreach ($barangMasukList as &$bm) {
        foreach ($barangList as $b) {
            if ($b['id_barang'] == $bm['id_barang']) {
                $bm['current_stok'] = $b['stok'];
                break;
            }
        }
    }

    // Pagination
    $itemsPerPage = 50;
    $page = max(1, (int) ($_GET['page'] ?? 1));
    $offset = ($page - 1) * $itemsPerPage;

    $totalItems = count($barangMasukList);
    $totalPages = ceil($totalItems / $itemsPerPage);
    $barangMasukList = array_slice(array_values($barangMasukList), $offset, $itemsPerPage);
    $totalBarang = $totalItems;

    // Get available months
    $allMasuk = getJSON('barang_masuk');
    $months = [];
    foreach ($allMasuk as $item) {
        $m = substr($item['tanggal'], 0, 7);
        if (!isset($months[$m])) {
            $months[$m] = ['month' => $m];
        }
    }
    $availableMonths = array_values($months);
    usort($availableMonths, function ($a, $b) {
        return strcmp($b['month'], $a['month']);
    });

    // Get existing barang
    $existingBarang = array_map(function ($b) {
        return ['nama' => $b['nama'], 'harga' => $b['harga']];
    }, getJSON('barang'));
}

?>



<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Masuk - Sistem Stok Barang</title>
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
                <li><a href="data-barang.php">Data Barang</a></li>
                <li><a href="barang-masuk.php" class="active">Barang Masuk</a></li>
                <li><a href="barang-keluar.php">Barang Keluar</a></li>
                <li><a href="purchase-order/index.php">Purchase Orders</a></li>
            </ul>
        </nav>

        <!-- Main Content -->
        <div class="main-content">
            <header>
                <h1>Barang Masuk</h1>
            </header>

            <?php if (isset($success)): ?>
                    <div class="alert alert-success"><?= $success ?></div>
            <?php endif; ?>

            <?php if (isset($error)): ?>
                    <div class="alert alert-error"><?= $error ?></div>
            <?php endif; ?>

            <!-- Filter and Add Button -->
            <div class="filter-container">
                <div class="form-group">
                    <label for="monthFilter">Filter Bulan:</label>
                    <select id="monthFilter" onchange="filterByMonth(this.value)">
                        <option value="<?= date('Y-m') ?>" <?= $month == date('Y-m') ? 'selected' : '' ?>>Bulan Ini
                        </option>
                        <?php foreach ($availableMonths as $monthData): ?>
                                <?php
                                $monthValue = $monthData['month'];
                                $monthName = date('F Y', strtotime($monthValue . '-01'));
                                ?>
                                <option value="<?= $monthValue ?>" <?= $month == $monthValue ? 'selected' : '' ?>>
                                    <?= $monthName ?>
                                </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="button" class="btn btn-primary" onclick="openModal('addModal')">Tambah Barang
                    Masuk</button>
            </div>

            <!-- Data Table -->
<div class="table-container">
    <h2>Data Barang Masuk - <?= date('F Y', strtotime($month . '-01')) ?>
        <span style="float: right; font-size: 16px; font-weight: normal;">
            Total Barang: <?= number_format($totalBarang) ?>
        </span>
    </h2>
    <div class="table-wrapper">
        <table>
            <thead>
                <tr>
                    <th>No</th>
                    <th>ID Barang</th>
                    <th>Nama Barang</th>
                    <th>Tanggal</th>
                    <th>Harga</th>
                    <th>Jumlah Masuk</th>
                    <th>Stok Saat Ini</th>
                    <th>Aksi</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($barangMasukList)): ?>
                        <tr>
                            <td colspan="8" style="text-align: center;">Tidak ada data barang masuk</td>
                        </tr>
                <?php else: ?>
                        <?php foreach ($barangMasukList as $index => $item): ?>
                                <tr>
                                    <td><?= $offset + $index + 1 ?></td>
                                    <td><?= htmlspecialchars($item['id_barang']) ?></td>
                                    <td><?= htmlspecialchars($item['nama']) ?></td>
                                    <td><?= formatTanggal($item['tanggal']) ?></td>
                                    <td><?= formatRupiah($item['harga']) ?></td>
                                    <td><?= number_format($item['jumlah']) ?></td>
                                    <td><?= number_format($item['current_stok'] ?? 0) ?></td>
                                    <td>
                                        <button class="btn btn-danger btn-sm"
                                            onclick="deleteItem(<?= $item['id_masuk'] ?>, '<?= htmlspecialchars($item['nama']) ?>')">Hapus</button>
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
                            <a href="?month=<?= $month ?>&page=1" class="btn btn-sm">Awal</a>
                            <a href="?month=<?= $month ?>&page=<?= $page - 1 ?>" class="btn btn-sm">Sebelumnya</a>
                    <?php endif; ?>

                    <?php
                    $startPage = max(1, $page - 2);
                    $endPage = min($totalPages, $page + 2);
                    for ($i = $startPage; $i <= $endPage; $i++):
                        ?>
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

    <!-- Add Modal -->
    <div id="addModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeModal('addModal')">&times;</span>
            <h2>Tambah Barang Masuk</h2>
            <form method="POST">
                <input type="hidden" name="action" value="create">
                <div class="form-group">
                    <label for="nama">Nama Barang:</label>
                    <input type="text" id="nama" name="nama" list="barangList"
                        placeholder="Ketik nama barang (akan membuat baru jika belum ada)"
                        onchange="updateHargaSuggestion()" required>
                    <datalist id="barangList">
                        <?php foreach ($existingBarang as $barang): ?>
                                <option value="<?= htmlspecialchars($barang['nama']) ?>" data-harga="<?= $barang['harga'] ?>">
                            <?php endforeach; ?>
                    </datalist>
                    <small style="color: #666;">Jika barang sudah ada, stok akan ditambahkan dan harga akan diupdate. Jika belum ada, akan
                        dibuat barang baru.</small>
                </div>
                <div class="form-group">
                    <label for="tanggal">Tanggal:</label>
                    <input type="date" id="tanggal" name="tanggal" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="form-group">
                    <label for="harga">Harga:</label>
                    <input type="number" id="harga" name="harga" step="0.01" min="0" required>
                    <small id="hargaInfo" style="color: #666;"></small>
                </div>
                <div class="form-group">
                    <label for="jumlah">Jumlah:</label>
                    <input type="number" id="jumlah" name="jumlah" min="1" required>
                </div>
                <button type="submit" class="btn btn-primary">Simpan</button>
            </form>
        </div>
    </div>

    <!-- Delete Form -->
    <form method="POST" id="deleteForm" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="id_masuk" id="deleteId">
    </form>

    <script src="assets/js/script.js"></script>
    <script>
        function filterByMonth(month) {
            window.location.href = 'barang-masuk.php?month=' + month;
        }

        function updateHargaSuggestion() {
            const namaInput = document.getElementById('nama');
            const hargaInput = document.getElementById('harga');
            const hargaInfo = document.getElementById('hargaInfo');
            const datalist = document.getElementById('barangList');

            // Find matching option in datalist
            const options = datalist.options;
            let found = false;

            for (let i = 0; i < options.length; i++) {
                if (options[i].value.toLowerCase() === namaInput.value.toLowerCase()) {
                    const suggestedPrice = options[i].getAttribute('data-harga');
                    hargaInput.value = suggestedPrice;
                    hargaInfo.textContent = 'Harga dari data existing: Rp ' + parseInt(suggestedPrice).toLocaleString('id-ID') + ' (akan diupdate jika berbeda)';
                    found = true;
                    break;
                }
            }

            // Clear info if no match
            if (!found) {
                hargaInput.value = '';
                hargaInfo.textContent = 'Barang baru - masukkan harga';
            }
        }

        // Panggil fungsi saat halaman dimuat dan saat input berubah
        document.addEventListener('DOMContentLoaded', function () {
            document.getElementById('nama').addEventListener('input', updateHargaSuggestion);
        });

        function deleteItem(id, nama) {
            if (confirm('Apakah Anda yakin ingin menghapus data barang masuk "' + nama + '"?\n\nPeringatan: Jika setelah penghapusan stok menjadi 0, barang akan dihapus sepenuhnya dari sistem!')) {
                document.getElementById('deleteId').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
    </script>
</body>

</html>