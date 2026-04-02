<?php
require_once '../config/database.php';

// Tambahkan penanganan error
try {

    if ($_SERVER['REQUEST_METHOD'] == 'POST') {
        // Validasi input
        if (empty($_POST['tanggal_order']) || empty($_POST['tanggal_due']) || empty($_POST['customer'])) {
            throw new Exception("Data yang diperlukan tidak lengkap");
        }

        // Validasi input barang
        if (!isset($_POST['nama']) || !is_array($_POST['nama']) || count($_POST['nama']) == 0) {
            throw new Exception("Detail barang belum diisi");
        }

        $nomor_po = $_POST['nomor_po'] ?? null;

if (empty($nomor_po)) {
    throw new Exception("Nomor PO harus diisi");
}

        $tanggal_order = $_POST['tanggal_order'];
        $tanggal_due = $_POST['tanggal_due'];
        $customer = $_POST['customer'];
        $status = 'Dikirim'; // Langsung set status selesai
        $total = $_POST['total'] ?? 0;
        $keterangan = $_POST['keterangan'] ?? '';

        // Mulai transaksi
        $pdo->beginTransaction();

        try {
            // Simpan header purchase order
            $stmt = $pdo->prepare("INSERT INTO purchase_order (nomor_po, tanggal_order, tanggal_due, customer, status, total, keterangan) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$nomor_po, $tanggal_order, $tanggal_due, $customer, $status, $total, $keterangan]);
            $id_po = $pdo->lastInsertId();

            $tanggal_keluar = date('Y-m-d');

            // Array untuk tracking barang yang sudah diproses untuk akumulasi
            $processed_items = [];

            // Proses setiap item PO
            foreach ($_POST['nama'] as $key => $namaBarang) {
                $id_barang = $_POST['barang_id'][$key] ?? null;
                $jumlah = $_POST['jumlah'][$key] ?? 0;
                $harga = $_POST['harga'][$key] ?? 0;
                $subtotal = $_POST['subtotal'][$key] ?? 0;

                // Validasi: barang harus sudah ada di database
                if (empty($id_barang)) {
                    throw new Exception("Barang '$namaBarang' harus terdaftar di sistem. Silakan pilih dari daftar barang yang tersedia.");
                }

                // Cek stok cukup
                $check_stmt = $pdo->prepare("SELECT stok, nama FROM barang WHERE id_barang = ?");
                $check_stmt->execute([$id_barang]);
                $barang = $check_stmt->fetch();

                if (!$barang) {
                    throw new Exception("Barang '$namaBarang' tidak ditemukan di sistem");
                }

                // Akumulasi jumlah jika nama barang sama dalam satu PO
                $item_key = strtolower(trim($barang['nama'])); // Gunakan nama dari database, case insensitive
                
                if (isset($processed_items[$item_key])) {
                    // Jika barang sudah ada dalam processed_items, akumulasi jumlahnya
                    $processed_items[$item_key]['jumlah'] += $jumlah;
                    $processed_items[$item_key]['subtotal'] += $subtotal;
                    
                    // Simpan detail purchase order dengan jumlah individual
                    $stmt = $pdo->prepare("INSERT INTO purchase_order_detail (id_po, id_barang, nama, jumlah, harga, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$id_po, $id_barang, $namaBarang, $jumlah, $harga, $subtotal]);
                    
                    // Skip processing barang_keluar karena akan diproses nanti
                    continue;
                } else {
                    // Barang baru, tambahkan ke processed_items
                    $processed_items[$item_key] = [
                        'id_barang' => $id_barang,
                        'nama' => $barang['nama'], // Gunakan nama dari database
                        'jumlah' => $jumlah,
                        'harga' => $harga, // Simpan harga pertama
                        'subtotal' => $subtotal,
                        'stok_tersedia' => $barang['stok']
                    ];
                }

                // Simpan detail purchase order
                $stmt = $pdo->prepare("INSERT INTO purchase_order_detail (id_po, id_barang, nama, jumlah, harga, subtotal) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$id_po, $id_barang, $namaBarang, $jumlah, $harga, $subtotal]);
            }

            // Proses akumulasi untuk barang keluar dan pengurangan stok
            foreach ($processed_items as $item) {
                $total_jumlah = $item['jumlah'];
                $id_barang = $item['id_barang'];
                $nama_barang = $item['nama'];
                $harga_pertama = $item['harga']; // Gunakan harga yang pertama kali diinput
                $stok_tersedia = $item['stok_tersedia'];

                // Cek stok cukup untuk total akumulasi
                if ($stok_tersedia < $total_jumlah) {
                    throw new Exception("Stok '{$nama_barang}' tidak mencukupi. Total diminta: {$total_jumlah}, Stok tersedia: {$stok_tersedia}");
                }

                // Kurangi stok barang dan update timestamp
                $stmt = $pdo->prepare("UPDATE barang SET stok = stok - ?, updated_at = NOW() WHERE id_barang = ?");
                $stmt->execute([$total_jumlah, $id_barang]);

                // Cek apakah sudah ada barang keluar dengan nama yang sama pada tanggal yang sama (case insensitive)
                $check_keluar = $pdo->prepare("SELECT id_keluar, jumlah, harga FROM barang_keluar WHERE LOWER(nama) = LOWER(?) AND DATE(tanggal) = DATE(?) AND id_barang = ?");
                $check_keluar->execute([$nama_barang, $tanggal_keluar, $id_barang]);
                $existing_keluar = $check_keluar->fetch();

                if ($existing_keluar) {
                    // Update jumlah jika sudah ada, tapi tetap pakai harga lama
                    $new_jumlah = $existing_keluar['jumlah'] + $total_jumlah;
                    $harga_lama = $existing_keluar['harga']; // Pertahankan harga yang sudah ada
                    $stmt = $pdo->prepare("UPDATE barang_keluar SET jumlah = ? WHERE id_keluar = ?");
                    $stmt->execute([$new_jumlah, $existing_keluar['id_keluar']]);
                } else {
                    // Insert baru jika belum ada, gunakan harga pertama dari PO ini
                    $stmt = $pdo->prepare("INSERT INTO barang_keluar (id_barang, nama, tanggal, harga, jumlah, created_at) VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->execute([$id_barang, $nama_barang, $tanggal_keluar, $harga_pertama, $total_jumlah]);
                }
            }

            // Commit transaksi
            $pdo->commit();

            echo "<script>
                alert('Purchase Order berhasil disimpan!\\nBarang dengan nama sama telah diakumulasi.\\nStok barang telah dikurangi dan tercatat sebagai barang keluar.');
                window.location='index.php';
            </script>";

        } catch (Exception $e) {
            // Rollback transaksi jika ada error
            $pdo->rollBack();
            throw new Exception("Gagal menyimpan purchase order: " . $e->getMessage());
        }
    }

} catch (Exception $e) {
    $error_message = $e->getMessage();
    echo "<script>alert('Error: " . addslashes($error_message) . "');</script>";
}
?>

<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Purchase Order</title>
    <link rel="stylesheet" href="../assets/css/style.css">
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
                <h1>Tambah Purchase Order Baru</h1>
            </header>

            <!-- Info Box -->
            <div class="info-box">
                <h3>ℹ️ Informasi Sistem</h3>
                <ul>
                    <li>Purchase Order akan <strong>otomatis mengurangi stok barang</strong></li>
                    <li>Data akan tercatat sebagai <strong>barang keluar</strong> dengan tanggal hari ini</li>
                    <li>Jika barang sama sudah keluar pada tanggal yang sama, jumlah akan <strong>diakumulasi</strong>
                    </li>
                    <li>Sistem akan menampilkan <strong>informasi stok</strong> saat memasukkan jumlah barang</li>
                    <li>Pastikan data sudah benar sebelum menyimpan</li>
                </ul>
            </div>

            <div class="form-container">
                <form method="POST" id="poForm">
                    <div class="form-grid">
                        <div class="form-group">
                            <label>Nomor Purchase Order</label>
                            <input type="text" name="nomor_po" placeholder="Masukkan nomor PO" required>
                        </div>

                        <div class="form-group">
                            <label>Tanggal Order</label>
                            <input type="date" name="tanggal_order" value="<?= date('Y-m-d'); ?>" required>
                        </div>

                        <div class="form-group">
                            <label>Tanggal Due</label>
                            <input type="date" name="tanggal_due" required>
                        </div>

                        <div class="form-group">
                            <label>Customer</label>
                            <input type="text" name="customer" placeholder="Masukkan nama Customer" required>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group">
                            <label>Keterangan</label>
                            <textarea name="keterangan" rows="3"
                                placeholder="Keterangan tambahan (opsional)"></textarea>
                        </div>
                    </div>

                    <datalist id="barangList">
                        <?php
                        try {
                            $barang = $pdo->query("SELECT * FROM barang ORDER BY nama");
                            while ($row = $barang->fetch(PDO::FETCH_ASSOC)) {
                                echo "<option value=\"" . htmlspecialchars($row['nama']) . "\" data-id=\"{$row['id_barang']}\" data-harga=\"{$row['harga']}\" data-stok=\"{$row['stok']}\"></option>";
                            }
                        } catch (Exception $e) {
                            echo "<!-- Error loading barang: " . $e->getMessage() . " -->";
                        }
                        ?>
                    </datalist>

                    <div class="table-container">
                        <h2>Detail Purchase Order</h2>
                        <div class="table-wrapper">
                            <table id="poTable">
                                <thead>
                                    <tr>
                                        <th>Barang</th>
                                        <th>Jumlah</th>
                                        <th>Harga Satuan</th>
                                        <th>Subtotal</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td>
                                            <input type="text" name="nama[]" list="barangList"
                                                class="form-select nama-input" autocomplete="off" required>
                                            <input type="hidden" name="barang_id[]" class="barang-id-hidden">
                                            <input type="hidden" class="stok-tersedia" value="0">
                                        </td>
                                        <td>
                                            <div class="input-container">
                                                <input type="number" name="jumlah[]" class="jumlah" min="1" value="1"
                                                    onchange="updateSubtotal(this)" required>
                                                <div class="stock-info" style="display: none;"></div>
                                            </div>
                                        </td>
                                        <td><input type="number" name="harga[]" class="harga" min="0" step="0.01"
                                                onchange="updateSubtotal(this)" required></td>
                                        <td><input type="number" name="subtotal[]" class="subtotal" readonly></td>
                                        <td><button type="button" class="btn btn-danger btn-sm"
                                                onclick="hapusRow(this)">Hapus</button></td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div style="margin: 16px 0;">
                        <button type="button" class="btn btn-success" onclick="tambahRow()">Tambah Item</button>
                    </div>

                    <div class="form-grid" style="margin-top: 24px;">
                        <div class="form-group">
                            <label style="font-size: 1.125rem; font-weight: 600;">Total Purchase Order</label>
                            <input type="number" id="total" name="total" value="0" readonly
                                style="font-size: 1.25rem; font-weight: 600; background-color: #f8f9fa;">
                        </div>
                    </div>

                    <div style="margin-top: 24px; display: flex; gap: 12px;">
                        <button type="submit" class="btn btn-primary">Simpan Purchase Order</button>
                        <a href="index.php" class="btn btn-warning">Kembali</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        // Fungsi untuk update field barang ketika dipilih dari datalist
        function updateBarangFields(input) {
            const datalist = document.getElementById('barangList');
            const options = datalist.options;
            const row = input.closest("tr");

            for (let i = 0; i < options.length; i++) {
                if (options[i].value === input.value) {
                    // Set nilai hidden field barang_id
                    row.querySelector(".barang-id-hidden").value = options[i].dataset.id || '';

                    // Set stok tersedia
                    row.querySelector(".stok-tersedia").value = options[i].dataset.stok || 0;

                    // Set harga otomatis
                    row.querySelector(".harga").value = options[i].dataset.harga || 0;

                    // Update subtotal dan validasi stok
                    updateSubtotal(row.querySelector(".jumlah"));
                    validateStock(row.querySelector(".jumlah"));
                    break;
                }
            }
        }

        // Fungsi untuk validasi dan tampilkan info stok
        function validateStock(jumlahInput) {
            const row = jumlahInput.closest("tr");
            const stokTersedia = parseInt(row.querySelector(".stok-tersedia").value) || 0;
            const jumlahDiminta = parseInt(jumlahInput.value) || 0;
            const stockInfo = row.querySelector(".stock-info");
            const namaBarang = row.querySelector(".nama-input").value;

            if (!namaBarang || stokTersedia === 0) {
                stockInfo.style.display = 'none';
                jumlahInput.className = 'jumlah';
                return;
            }

            stockInfo.style.display = 'block';

            if (jumlahDiminta > stokTersedia) {
                stockInfo.textContent = `❌ Stok tidak cukup! Tersedia: ${stokTersedia}`;
                stockInfo.className = 'stock-info danger';
                jumlahInput.className = 'jumlah insufficient';
            } else if (jumlahDiminta > stokTersedia * 0.8) {
                stockInfo.textContent = `⚠️ Stok terbatas! Tersedia: ${stokTersedia}`;
                stockInfo.className = 'stock-info warning';
                jumlahInput.className = 'jumlah warning';
            } else {
                stockInfo.textContent = `✅ Stok cukup! Tersedia: ${stokTersedia}`;
                stockInfo.className = 'stock-info available';
                jumlahInput.className = 'jumlah sufficient';
            }
        }

        // Event listener untuk input nama barang
        document.addEventListener('input', function (e) {
            if (e.target.classList.contains('nama-input')) {
                updateBarangFields(e.target);
            }
        });

        // Event listener untuk input jumlah
        document.addEventListener('input', function (e) {
            if (e.target.classList.contains('jumlah')) {
                validateStock(e.target);
                updateSubtotal(e.target);
            }
        });

        // Validasi sebelum submit
        document.getElementById("poForm").addEventListener("submit", function (e) {
            let valid = true;
            let errorMessages = [];

            // Validasi semua barang_id terisi
            document.querySelectorAll('.barang-id-hidden').forEach((input, index) => {
                if (!input.value) {
                    const namaInput = document.querySelectorAll('.nama-input')[index];
                    errorMessages.push(`Barang "${namaInput.value}" tidak terdaftar di sistem`);
                    valid = false;
                }
            });

            // Validasi stok mencukupi
            document.querySelectorAll('.jumlah').forEach((jumlahInput, index) => {
                const row = jumlahInput.closest("tr");
                const stokTersedia = parseInt(row.querySelector(".stok-tersedia").value) || 0;
                const jumlahDiminta = parseInt(jumlahInput.value) || 0;
                const namaBarang = row.querySelector(".nama-input").value;

                if (namaBarang && jumlahDiminta > stokTersedia) {
                    errorMessages.push(`Stok "${namaBarang}" tidak mencukupi! Diminta: ${jumlahDiminta}, Tersedia: ${stokTersedia}`);
                    valid = false;
                }
            });

            if (!valid) {
                e.preventDefault();
                alert('Error:\n' + errorMessages.join('\n'));
            } else {
                // Konfirmasi sebelum menyimpan
                const totalItems = document.querySelectorAll('.nama-input').length;
                const totalValue = document.getElementById("total").value;

                if (!confirm(`Konfirmasi Purchase Order:\n- Jumlah item: ${totalItems}\n- Total nilai: Rp ${parseFloat(totalValue).toLocaleString('id-ID')}\n\nStok akan dikurangi otomatis. Lanjutkan?`)) {
                    e.preventDefault();
                }
            }
        });

        // Fungsi lainnya
        function updateSubtotal(el) {
            let row = el.closest("tr");
            let jumlah = parseFloat(row.querySelector(".jumlah").value) || 0;
            let harga = parseFloat(row.querySelector(".harga").value) || 0;
            let subtotal = jumlah * harga;
            row.querySelector(".subtotal").value = subtotal.toFixed(2);
            updateTotal();
        }

        function updateTotal() {
            let total = 0;
            document.querySelectorAll(".subtotal").forEach(s => {
                total += parseFloat(s.value) || 0;
            });
            document.getElementById("total").value = total.toFixed(2);
        }

        function tambahRow() {
            let table = document.getElementById("poTable").getElementsByTagName("tbody")[0];
            let newRow = table.rows[0].cloneNode(true);

            // Reset values
            newRow.querySelector('.nama-input').value = '';
            newRow.querySelector('.barang-id-hidden').value = '';
            newRow.querySelector('.stok-tersedia').value = '0';
            newRow.querySelector('.jumlah').value = '1';
            newRow.querySelector('.jumlah').className = 'jumlah';
            newRow.querySelector('.harga').value = '';
            newRow.querySelector('.subtotal').value = '';
            newRow.querySelector('.stock-info').style.display = 'none';
            newRow.querySelector('.stock-info').textContent = '';

            // Tambahkan event listener untuk input nama baru
            newRow.querySelector('.nama-input').addEventListener('input', function () {
                updateBarangFields(this);
            });

            // Tambahkan event listener untuk input jumlah baru
            newRow.querySelector('.jumlah').addEventListener('input', function () {
                validateStock(this);
                updateSubtotal(this);
            });

            table.appendChild(newRow);
        }

        function hapusRow(btn) {
            let row = btn.closest("tr");
            let table = document.getElementById("poTable").getElementsByTagName("tbody")[0];
            if (table.rows.length > 1) {
                row.remove();
                updateTotal();
            } else {
                alert("Minimal 1 baris barang harus ada!");
            }
        }

        // Initialize
        document.addEventListener("DOMContentLoaded", function () {
            // Set minimum date untuk due date
            const tanggalOrder = document.querySelector('input[name="tanggal_order"]');
            const tanggalDue = document.querySelector('input[name="tanggal_due"]');

            tanggalOrder.addEventListener('change', function () {
                tanggalDue.min = this.value;
                if (tanggalDue.value && new Date(tanggalDue.value) < new Date(this.value)) {
                    tanggalDue.value = this.value;
                }
            });

            // Set initial min date
            if (tanggalOrder.value) {
                tanggalDue.min = tanggalOrder.value;
            }

            // Inisialisasi subtotal untuk row pertama
            updateSubtotal(document.querySelector('.jumlah'));

            // Tambahkan event listener untuk semua input nama yang sudah ada
            document.querySelectorAll('.nama-input').forEach(input => {
                input.addEventListener('input', function () {
                    updateBarangFields(this);
                });
            });

            // Tambahkan event listener untuk semua input jumlah yang sudah ada
            document.querySelectorAll('.jumlah').forEach(input => {
                input.addEventListener('input', function () {
                    validateStock(this);
                    updateSubtotal(this);
                });
            });

            // Hide all stock info initially
            document.querySelectorAll('.stock-info').forEach(info => {
                info.style.display = 'none';
            });
        });
    </script>

</body>

</html>