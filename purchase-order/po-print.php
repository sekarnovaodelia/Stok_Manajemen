<?php
require_once '../config/database.php';

// Ambil data PO
$po_id = $_GET['id'] ?? null;
if ($po_id) {
    $stmt = $conn->prepare("SELECT * FROM purchase_order WHERE id_po = ?");
    $stmt->execute([$po_id]);
} else {
    $stmt = $conn->prepare("SELECT * FROM purchase_order ORDER BY id_po DESC LIMIT 1");
    $stmt->execute();
}
$po = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$po) die("ERROR: PO tidak ditemukan!");

$stmt_detail = $conn->prepare("SELECT * FROM purchase_order_detail WHERE id_po = ?");
$stmt_detail->execute([$po['id_po']]);
$details = $stmt_detail->fetchAll(PDO::FETCH_ASSOC);

// ====================== SETUP FOLDER =======================
$todayFolder = "D:\\Aplikasi Invoice\\invoices\\" . date('Y-m-d');
if (!is_dir($todayFolder)) mkdir($todayFolder, 0777, true);
$filePath = $todayFolder . "\\" . $po['nomor_po'] . ".txt";

// ====================== FUNGSI BANTU =======================
$MAX_WIDTH = 81;

function centerText($text, $width = 81){
    $len = strlen($text);
    return ($len >= $width) ? $text : str_repeat(' ', floor(($width - $len)/2)) . $text;
}

function padRight($text, $width){
    return str_pad($text, $width, ' ');
}

function formatNumber($number){
    return number_format($number,0,',','.');
}

function wrapText($text,$width){
    $lines = [];
    while(strlen($text) > $width){
        $cutPos = $width;
        $lastSpace = strrpos(substr($text,0,$width),' ');
        if($lastSpace !== false && $lastSpace > $width*0.7) $cutPos = $lastSpace;
        $lines[] = substr($text,0,$cutPos);
        $text = ltrim(substr($text,$cutPos));
    }
    if(!empty($text)) $lines[] = $text;
    return $lines;
}

// ====================== HEADER/FOOTER/ITEM =======================
function printHeader($po){
    global $MAX_WIDTH;
    echo centerText("INVOICE",$MAX_WIDTH)."\n";
    echo padRight("TB SINAR KALIMUTU",50)."TANGGAL : ".date('d-m-Y',strtotime($po['tanggal_order']))."\n";
    echo padRight("JL PANGERAN TIRTAYASA RUKO GRIYA BUKIT KENCANA",50)."KEPADA : \n";
    echo padRight("BLOK A6, SUKABUMI, BANDAR LAMPUNG",50).$po['customer']."\n";
    echo padRight("081369302888",50)."\n";
    echo "PO NO : ".$po['nomor_po']."\n";
    echo str_repeat("_",$MAX_WIDTH)."\n";
    echo padRight("NO",3).' '.padRight("NAMA BARANG",35).' '.padRight("KUANTITAS",9).' '.padRight("HARGA",11).' '.padRight("TOTAL",11)."\n";
    echo str_repeat("_",$MAX_WIDTH)."\n";
}

function printFooter(){
    echo "\n";
    echo padRight("TANDA TERIMA",35).padRight("HORMAT KAMI",30)."\n\n\n";
    echo padRight(str_repeat("_",16),35).str_repeat("_",16)."\n";
}

function printItem($no,$nama,$jumlah,$harga,$subtotal){
    $maxLines = 2;
    $namaLines = wrapText($nama,35);
    if(count($namaLines) > $maxLines){
        $namaLines = array_slice($namaLines,0,$maxLines);
        $last = $namaLines[$maxLines-1];
        $namaLines[$maxLines-1] = (strlen($last)>32) ? substr($last,0,32).'...' : $last.'...';
    }

    echo padRight($no,3).' '.padRight($namaLines[0],35).' '.padRight($jumlah,9).' '.padRight(formatNumber($harga),11).' '.padRight(formatNumber($subtotal),11)."\n";
    for($i=1;$i<count($namaLines);$i++){
        echo padRight('',3).' '.padRight($namaLines[$i],35).' '.padRight('',9).' '.padRight('',11).' '.padRight('',11)."\n";
    }
    return count($namaLines);
}

// ====================== CETAK ISI =======================
ob_start();
printHeader($po);

$grand_total = 0;
$no=1;
$line_count=0;
$max_lines_per_page=5;
$current_page_total=0;

foreach($details as $d){
    $subtotal = $d['jumlah']*$d['harga'];
    $grand_total += $subtotal;
    $linesNeeded = count(wrapText($d['nama'],35));

    if($line_count+$linesNeeded > $max_lines_per_page && $line_count>0){
        echo str_repeat("_",$MAX_WIDTH)."\n";
        echo padRight('',51).'SUBTOTAL '.formatNumber($current_page_total);
        printFooter();
        // Form feed untuk pindah halaman printer dot matrix
        echo "\f";
        printHeader($po);
        $line_count=0;
        $current_page_total=0;
    }

    $current_page_total += $subtotal;
    $used = printItem($no++,$d['nama'],$d['jumlah'],$d['harga'],$subtotal);
    $line_count += $used;
}

echo str_repeat("_",$MAX_WIDTH)."\n";
echo padRight('',51).'TOTAL '.formatNumber($grand_total);
printFooter();

$output = ob_get_clean();
file_put_contents($filePath, $output);

echo "Invoice siap dicetak: ".$filePath."\n";

$printerName = "EPSON LX-310(Salin 1)"; // ganti sesuai printer
exec("powershell -Command \"Start-Process -FilePath '$filePath' -Verb Print -PrinterName '$printerName' -PassThru | Out-Null\"");

?>
