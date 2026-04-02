<?php
/**
 * Database Configuration with Fallback to JSON Dummy Data
 * File: config/database.php
 */

// Database Configuration
$host = 'localhost';
$username = 'root';
$password = '';
$database = 'stok_barang';

// Flag untuk tracking status koneksi
$useDatabase = false;
$dummyData = null;

try {
    // Membuat koneksi PDO dengan nama variabel $conn
    $conn = new PDO("mysql:host=$host;dbname=$database;charset=utf8", $username, $password);
    $conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $conn->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

    // Juga buat variabel $pdo untuk kompatibilitas dengan kode lama
    $pdo = $conn;

    // Set timezone
    $conn->exec("SET time_zone = '+07:00'");

    $useDatabase = true;

} catch (PDOException $e) {
    // Fallback ke JSON data dummy
    $dummyJsonPath = dirname(__DIR__) . '/data/dummy.json';
    if (file_exists($dummyJsonPath)) {
        $dummyData = json_decode(file_get_contents($dummyJsonPath), true);
        $useDatabase = false;
        // Buat dummy PDO wrapper untuk kompatibilitas
        $conn = null;
        $pdo = null;
    } else {
        die("Connection failed: " . $e->getMessage() . " | Dummy data file not found: " . $dummyJsonPath);
    }
}

// ===== Dummy Data Query Functions =====
function queryFromJSON($table, $conditions = [])
{
    global $dummyData;

    if (!isset($dummyData[$table])) {
        return [];
    }

    $results = $dummyData[$table];

    foreach ($conditions as $field => $value) {
        $results = array_filter($results, function ($item) use ($field, $value) {
            return isset($item[$field]) && $item[$field] == $value;
        });
    }

    return array_values($results);
}

function getJSON($table)
{
    global $dummyData;
    return isset($dummyData[$table]) ? $dummyData[$table] : [];
}

function sumJSON($table, $field, $conditions = [])
{
    global $dummyData;

    if (!isset($dummyData[$table])) {
        return 0;
    }

    $results = $dummyData[$table];

    foreach ($conditions as $cond_field => $cond_value) {
        $results = array_filter($results, function ($item) use ($cond_field, $cond_value) {
            return isset($item[$cond_field]) && $item[$cond_field] == $cond_value;
        });
    }

    return array_sum(array_column($results, $field));
}

// ===== Query Wrapper Functions =====
function dbQuery($sql, $type = 'fetch_assoc')
{
    global $useDatabase, $pdo;

    if ($useDatabase && $pdo) {
        $stmt = $pdo->query($sql);
        if ($type === 'fetch_assoc') {
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } elseif ($type === 'fetch_all') {
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
    return [];
}

// Helper Functions
function formatRupiah($angka)
{
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

function formatTanggal($tanggal)
{
    return date('d/m/Y', strtotime($tanggal));
}

function formatDateTime($datetime)
{
    return date('d/m/Y H:i', strtotime($datetime));
}

function generateNomorInvoice()
{
    global $pdo;

    $current_date = date('Ymd');
    $prefix = "INV-{$current_date}-";

    // Cari nomor terakhir hari ini
    $stmt = $pdo->prepare("SELECT nomor_invoice FROM invoice WHERE nomor_invoice LIKE ? ORDER BY nomor_invoice DESC LIMIT 1");
    $stmt->execute([$prefix . '%']);
    $last_invoice = $stmt->fetch();

    if ($last_invoice) {
        $last_number = (int) substr($last_invoice['nomor_invoice'], -4);
        $new_number = $last_number + 1;
    } else {
        $new_number = 1;
    }

    return $prefix . str_pad($new_number, 4, '0', STR_PAD_LEFT);
}
?>