<?php
// Variabel $active_menu harus di-set di setiap halaman sebelum include navbar
// Contoh: $active_menu = 'dashboard';
?>

<nav class="sidebar">
    <div class="sidebar-header">
        <h2>Stok Barang</h2>
    </div>
    <ul class="nav-menu">
        <li>
            <a href="index.php" class="<?= (isset($active_menu) && $active_menu == 'dashboard') ? 'active' : '' ?>">
                Dashboard
            </a>
        </li>
        <li>
            <a href="data-barang.php" class="<?= (isset($active_menu) && $active_menu == 'data-barang') ? 'active' : '' ?>">
                Data Barang
            </a>
        </li>
        <li>
            <a href="barang-masuk.php" class="<?= (isset($active_menu) && $active_menu == 'barang-masuk') ? 'active' : '' ?>">
                Barang Masuk
            </a>
        </li>
        <li>
            <a href="barang-keluar.php" class="<?= (isset($active_menu) && $active_menu == 'barang-keluar') ? 'active' : '' ?>">
                Barang Keluar
            </a>
        </li>
        <li>
            <a href="purchase-order/index.php" class="<?= (isset($active_menu) && $active_menu == 'purchase-orders') ? 'active' : '' ?>">
                Purchase Orders
            </a>
        </li>
    </ul>
</nav>