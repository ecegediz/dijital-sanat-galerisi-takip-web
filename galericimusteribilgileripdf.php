<?php
error_reporting(0);
ini_set('display_errors', 0);

ob_start();

session_start();
// Buffer açıksa temizle (WAMP bazen otomatik açıyor)
if (ob_get_length()) { @ob_end_clean(); }

session_start();
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/tfpdf/tfpdf.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
  header("Location: giris.php"); exit;
}
if (!isset($pdo) || !($pdo instanceof PDO)) die("config.php içinde \$pdo bulunamadı.");

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
$sergiciId  = (int)($_GET['sergici_id'] ?? 0);
$q          = trim($_GET['q'] ?? '');

if ($galericiId <= 0) die("Geçersiz oturum.");
if ($sergiciId <= 0) die("PDF için sergici seçmelisin.");

/* Sergici doğrula */
$st = $pdo->prepare("
  SELECT AdSoyad
  FROM sergiciler
  WHERE SergiciID=:sid AND GalericiID=:gid
  LIMIT 1
");
$st->execute([':sid'=>$sergiciId, ':gid'=>$galericiId]);
$sergiciAdi = $st->fetchColumn();
if (!$sergiciAdi) die("Sergici bulunamadı.");

/* Müşteriler */
$sql = "
  SELECT
    m.MusteriID,
    m.AdSoyad AS MusteriAdSoyad,
    m.Eposta,
    m.Notlar,
    m.Fiyat,
    m.KayitTarihi,
    e.Baslik AS EserBaslik
  FROM musteriler m
  LEFT JOIN eserler e ON e.EserID = m.EserID
  WHERE m.GalericiID = :gid AND m.SergiciID = :sid
";
$params = [':gid'=>$galericiId, ':sid'=>$sergiciId];

if ($q !== '') {
  $sql .= " AND (
    m.AdSoyad LIKE :q OR m.Eposta LIKE :q OR m.Notlar LIKE :q OR e.Baslik LIKE :q
  )";
  $params[':q'] = "%$q%";
}

$sql .= " ORDER BY m.MusteriID DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* PDF */
$pdf = new tFPDF('P','mm','A4');
$pdf->SetAutoPageBreak(true, 12);
$pdf->AddPage();

/* Türkçe font: DejaVuSans.ttf /tfpdf/font/unifont/ içinde olmalı */
$pdf->AddFont('DejaVu','','DejaVuSans.ttf',true);
$pdf->SetFont('DejaVu','',12);

/* Başlık */
$pdf->Cell(0, 8, "Sergici: ".$sergiciAdi." - Musteri Listesi", 0, 1, 'L');
$pdf->SetFont('DejaVu','',9);
$pdf->Cell(0, 6, "Olusturma: ".date('Y-m-d H:i')." | Kayit: ".count($rows), 0, 1, 'L');
$pdf->Ln(2);
// --- TABLO HELPER (MultiCell ile taşma çözümü) ---
function nbLines(tFPDF $pdf, $w, $txt){
  $cw = $pdf->CurrentFont['cw'];
  if($w==0) $w = $pdf->w - $pdf->rMargin - $pdf->x;
  $wmax = ($w - 2*$pdf->cMargin) * 1000 / $pdf->FontSize;
  $s = str_replace("\r",'',(string)$txt);
  $nb = strlen($s);
  if($nb>0 && $s[$nb-1]=="\n") $nb--;
  $sep = -1; $i=0; $j=0; $l=0; $nl=1;
  while($i<$nb){
    $c = $s[$i];
    if($c=="\n"){ $i++; $sep=-1; $j=$i; $l=0; $nl++; continue; }
    if($c==' ') $sep=$i;
    $l += $cw[$c] ?? 0;
    if($l > $wmax){
      if($sep==-1){
        if($i==$j) $i++;
      } else {
        $i = $sep+1;
      }
      $sep=-1; $j=$i; $l=0; $nl++;
    } else {
      $i++;
    }
  }
  return $nl;
}

function row(tFPDF $pdf, array $widths, array $data, $lineH = 7){
  // satır kaç satıra taşacak?
  $nb = 1;
  for($i=0; $i<count($data); $i++){
    $nb = max($nb, nbLines($pdf, $widths[$i], $data[$i]));
  }
  $h = $lineH * $nb;

  // sayfa sonu kontrol
  if($pdf->GetY() + $h > ($pdf->h - $pdf->bMargin)){
    $pdf->AddPage();
  }

  // hücreleri çiz
  $x = $pdf->GetX();
  $y = $pdf->GetY();

  for($i=0; $i<count($data); $i++){
    $w = $widths[$i];
    // çerçeve
    $pdf->Rect($x, $y, $w, $h);
    // yazı (MultiCell)
    $pdf->SetXY($x, $y);
    $align = 'L';
    if ($i === 0) $align = 'C';          // #
    if ($i === 4) $align = 'R';          // fiyat kolonu (aşağıda 4. index olacak)
    $pdf->MultiCell($w, $lineH, (string)$data[$i], 0, $align);
    $x += $w;
  }

  // bir sonraki satıra geç
  $pdf->SetXY($pdf->lMargin, $y + $h);
}

/* Tablo başlıkları */
$pdf->SetFont('DejaVu','',9);
$w = [
  'id'    => 10,
  'ad'    => 35,
  'mail'  => 42,
  'eser'  => 30,
  'fiyat' => 22,
  'kayit' => 32,
  'not'   => 27
];

$widths = [$w['id'],$w['ad'],$w['mail'],$w['eser'],$w['fiyat'],$w['kayit'],$w['not']];

$pdf->SetFillColor(243,243,243);
$pdf->SetFont('DejaVu','',9);

// başlık arkaplanı için önce boş kutular
$y0 = $pdf->GetY();
$x0 = $pdf->GetX();
$hHead = 8;
$pdf->Rect($x0, $y0, array_sum($widths), $hHead, 'F'); // fill
$pdf->SetXY($x0, $y0);

// başlık yazıları
row($pdf, $widths, ["#","Musteri","E-posta","Eser","Fiyat","Kayit","Notlar"], 8);

/* Satırlar */
foreach ($rows as $r) {
  $id    = (string)(int)$r['MusteriID'];
  $ad    = (string)($r['MusteriAdSoyad'] ?? '');
  $mail  = (string)($r['Eposta'] ?? '');
  $eser  = (string)($r['EserBaslik'] ?? '');
  $fiyat = "TL ".number_format((float)$r['Fiyat'], 2, ',', '.'); // ₺ bazen fontta sorun çıkarabilir
  $kayit = (string)($r['KayitTarihi'] ?? '');
  $not   = (string)($r['Notlar'] ?? '');

  if (mb_strlen($not,'UTF-8') > 60) $not = mb_substr($not,0,60,'UTF-8').'...';

 $pdf->SetFont('DejaVu','',9);

foreach ($rows as $r) {
  $id    = (string)(int)$r['MusteriID'];
  $ad    = (string)($r['MusteriAdSoyad'] ?? '');
  $mail  = (string)($r['Eposta'] ?? '');
  $eser  = (string)($r['EserBaslik'] ?? '');
  $fiyat = "TL ".number_format((float)$r['Fiyat'], 2, ',', '.');
  $kayit = (string)($r['KayitTarihi'] ?? '');
  $not   = (string)($r['Notlar'] ?? '');

  // artık kısaltma şart değil; satır yüksekliği otomatik büyüyecek
  row($pdf, $widths, [$id,$ad,$mail,$eser,$fiyat,$kayit,$not], 7);
}

}

/* İndir (SENİN SÜRÜM: Output($name, $dest) bekliyor) */
$filename = "musteriler_sergici_".$sergiciId."_".date('Ymd_His').".pdf";

// kesin temizlik
if (ob_get_length()) { @ob_end_clean(); }

// ✅ BU SÜRÜMDE DOĞRUSU BU:
$filename = "musteriler_sergici_".$sergiciId."_".date('Ymd_His').".pdf";

/* PDF'i string olarak al (sürüm farkı için 2 deneme) */
$pdfData = @$pdf->Output('', 'S');   // bazı tFPDF sürümleri: Output($name,$dest)
if (!$pdfData) {
  $pdfData = @$pdf->Output('S');     // bazı sürümler: Output($dest)
}

if (ob_get_length()) { @ob_end_clean(); }

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="'.$filename.'"');
header('Content-Length: '.strlen($pdfData));
header('Cache-Control: private, max-age=0, must-revalidate');
header('Pragma: public');

echo $pdfData;
exit;

