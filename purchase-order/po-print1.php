<?php
require_once '../config/database.php';

// ====================== AMBIL DATA PO =======================
$po_id = $_GET['id'] ?? null;
if ($po_id) {
    $stmt = $conn->prepare("SELECT * FROM purchase_order WHERE id_po = ?");
    $stmt->execute([$po_id]);
} else {
    $stmt = $conn->prepare("SELECT * FROM purchase_order ORDER BY id_po DESC LIMIT 1");
    $stmt->execute();
}
$po = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$po)
    die("ERROR: PO tidak ditemukan!");

$stmt_detail = $conn->prepare("SELECT * FROM purchase_order_detail WHERE id_po = ?");
$stmt_detail->execute([$po['id_po']]);
$details = $stmt_detail->fetchAll(PDO::FETCH_ASSOC);

// ====================== SETUP FILE =======================
$folder = "C:\\Aplikasi Invoice\\invoices\\proses";
if (!is_dir($folder)) mkdir($folder, 0777, true);
$filePath = $folder . "\\" . $po['nomor_po'] . ".txt";

// ====================== FUNGSI BANTU =======================
$MAX_WIDTH = 81;

function centerText($text, $width = 81)
{
    $len = strlen($text);
    return ($len >= $width) ? $text : str_repeat(' ', floor(($width - $len) / 2)) . $text;
}

function padRight($text, $width)
{
    return str_pad($text, $width, ' ');
}

function formatNumber($number)
{
    return number_format($number, 0, ',', '.');
}

function wrapText($text, $width)
{
    $lines = [];
    while (strlen($text) > $width) {
        $cutPos = $width;
        $lastSpace = strrpos(substr($text, 0, $width), ' ');
        if ($lastSpace !== false && $lastSpace > $width * 0.7)
            $cutPos = $lastSpace;
        $lines[] = substr($text, 0, $cutPos);
        $text = ltrim(substr($text, $cutPos));
    }
    if (!empty($text))
        $lines[] = $text;
    return $lines;
}

// ====================== HEADER / FOOTER / ITEM =======================
function printHeader($po, $page, $totalPages)
{
    global $MAX_WIDTH;

    // cuma kasih spasi tambahan kalau halaman > 1
    if ($page > 1) {
        echo "\n\n\n\n\n\n\n";
    }

    echo centerText("INVOICE", $MAX_WIDTH) . "\n";
    echo padRight("TB SINAR KALIMUTU", 50) . "TANGGAL : " . date('d-m-Y', strtotime($po['tanggal_order'])) . "\n";
    echo padRight("JL PANGERAN TIRTAYASA RUKO GRIYA BUKIT KENCANA", 50) . "KEPADA : \n";
    echo padRight("BLOK A6, SUKABUMI, BANDAR LAMPUNG", 50) . $po['customer'] . "\n";
    echo padRight("081369302888", 50) . "\n";
    echo "PO NO : " . $po['nomor_po'];
    echo str_repeat("_", $MAX_WIDTH) . "\n";
    echo padRight("NO", 3) . ' ' . padRight("NAMA BARANG", 35) . ' ' . padRight("KUANTITAS", 12) . ' ' . padRight("HARGA", 11) . ' ' . padRight("TOTAL", 11) . "\n";
    echo str_repeat("_", $MAX_WIDTH) . "\n";
}

function printFooter()
{
    echo "\n";
    echo padRight("TANDA TERIMA", 35) . padRight("HORMAT KAMI", 30) . "\n\n\n";
    echo padRight(str_repeat("_", 16), 35) . str_repeat("_", 16) . "\n\n\n\n\n";
}

function printItem($no, $nama, $jumlah, $harga, $subtotal)
{
    $maxLines = 2;
    $namaLines = wrapText($nama, 35);
    if (count($namaLines) > $maxLines) {
        $namaLines = array_slice($namaLines, 0, $maxLines);
        $last = $namaLines[$maxLines - 1];
        $namaLines[$maxLines - 1] = (strlen($last) > 32) ? substr($last, 0, 32) . '...' : $last . '...';
    }

    echo padRight($no, 3) . ' ' . padRight($namaLines[0], 35) . ' ' . padRight($jumlah, 12) . ' ' . padRight(formatNumber($harga), 11) . ' ' . padRight(formatNumber($subtotal), 11) . "\n";
    for ($i = 1; $i < count($namaLines); $i++) {
        echo padRight('', 3) . ' ' . padRight($namaLines[$i], 35) . "\n";
    }
    return count($namaLines);
}

// ====================== HITUNG TOTAL HALAMAN DULU =======================
$line_count = 0;
$max_lines_per_page = 5;
$totalLines = 0;
foreach ($details as $d) {
    $totalLines += count(wrapText($d['nama'], 35));
}
$totalPages = ceil($totalLines / $max_lines_per_page);

// ====================== CETAK ISI =======================
ob_start();
$grand_total = 0;
$no = 1;
$page = 1;
$line_count = 0;

printHeader($po, $page, $totalPages);

foreach ($details as $d) {
    $subtotal = $d['jumlah'] * $d['harga'];
    $grand_total += $subtotal;
    $linesNeeded = count(wrapText($d['nama'], 35));

    if ($line_count + $linesNeeded > $max_lines_per_page && $line_count > 0) {
        echo str_repeat("_", $MAX_WIDTH) . "\n";
        printFooter();
        echo "\f";
        $page++;
        printHeader($po, $page, $totalPages);
        $line_count = 0;
    }

    $used = printItem($no++, $d['nama'], $d['jumlah'], $d['harga'], $subtotal);
    $line_count += $used;
}

echo str_repeat("_", $MAX_WIDTH) . "\n";
echo padRight('', 53) . 'SUBTOTAL  ' . formatNumber($grand_total) . "\n";
printFooter();

$output = ob_get_clean();
file_put_contents($filePath, $output);

echo "Invoice berhasil dibuat: " . $filePath . "\n";
?>
