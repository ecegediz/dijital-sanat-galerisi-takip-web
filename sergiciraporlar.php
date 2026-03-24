<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo

// SADECE SERGİCİ
if (!isset($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'sergici') {
  header("Location: giris.php");
  exit;
}

$sergiciId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($sergiciId <= 0) die("Geçersiz sergici oturumu.");

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

// === yardımcı: tablo var mı?
function tableExists(PDO $pdo, string $table): bool {
  $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
  $stmt->execute([$table]);
  return (bool)$stmt->fetchColumn();
}
// === yardımcı: kolon var mı?
function columnExists(PDO $pdo, string $table, string $column): bool {
  $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
  $stmt->execute([$column]);
  return (bool)$stmt->fetch(PDO::FETCH_ASSOC);
}
// === yardımcı: satislar tutar kolonunu bul (SatisFiyati/Fiyat/Tutar/ToplamTutar vs)
function findAmountColumn(PDO $pdo, string $table): ?string {
  $candidates = ['SatisFiyati','Fiyat','Tutar','ToplamTutar','Toplam','TutarTL'];
  foreach ($candidates as $col) {
    if (columnExists($pdo, $table, $col)) return $col;
  }
  return null;
}

$today = date('Y-m-d');

// ===== Sergiler (liste) =====
$stmt = $pdo->prepare("
  SELECT SergiID, GalericiID, SergiAdi, BaslangicTarihi, BitisTarihi, SergiciID
  FROM sergiler
  WHERE SergiciID = :sid
  ORDER BY BaslangicTarihi DESC, SergiID DESC
");
$stmt->execute([':sid' => $sergiciId]);
$sergiler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ===== Sergi istatistikleri =====
$stmt = $pdo->prepare("
  SELECT
    COUNT(*) AS toplam,
    SUM(CASE WHEN BaslangicTarihi <= :t AND BitisTarihi >= :t THEN 1 ELSE 0 END) AS aktif,
    SUM(CASE WHEN BaslangicTarihi > :t THEN 1 ELSE 0 END) AS gelecek,
    SUM(CASE WHEN BitisTarihi < :t THEN 1 ELSE 0 END) AS gecmis
  FROM sergiler
  WHERE SergiciID = :sid
");
$stmt->execute([':sid'=>$sergiciId, ':t'=>$today]);
$sergiStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['toplam'=>0,'aktif'=>0,'gelecek'=>0,'gecmis'=>0];

$toplamSergi  = (int)$sergiStats['toplam'];
$aktifSergi   = (int)$sergiStats['aktif'];
$gelecekSergi = (int)$sergiStats['gelecek'];
$gecmisSergi  = (int)$sergiStats['gecmis'];

// ===== Eser istatistikleri (eserler tablon var) =====
$stmt = $pdo->prepare("
  SELECT
    COUNT(*) AS toplam_eser,
    SUM(CASE WHEN SatisaAcikMI = 1 THEN 1 ELSE 0 END) AS satisa_acik,
    SUM(CASE WHEN SatisaAcikMI = 0 THEN 1 ELSE 0 END) AS kapali,
    COALESCE(SUM(Fiyat),0) AS toplam_fiyat
  FROM eserler
  WHERE SergiciID = :sid
");
$stmt->execute([':sid'=>$sergiciId]);
$eserStats = $stmt->fetch(PDO::FETCH_ASSOC) ?: ['toplam_eser'=>0,'satisa_acik'=>0,'kapali'=>0,'toplam_fiyat'=>0];

$toplamEser   = (int)$eserStats['toplam_eser'];
$satisaAcik   = (int)$eserStats['satisa_acik'];
$bekleyen     = (int)$eserStats['kapali']; // istersen adını “Satışa Kapalı” yap
$toplamEserFiyat = (float)$eserStats['toplam_fiyat'];

// ===== Satış / kazanç (satislar tablosu varsa) =====
$toplamKazanc = 0.0;
$satilanAdet  = 0;

if (tableExists($pdo, 'satislar')) {
  $amountCol = findAmountColumn($pdo, 'satislar');

  // satilan adet: satislar.EserID varsa, eserler ile joinleyip sergiciye göre say
  if (columnExists($pdo, 'satislar', 'EserID')) {
    $stmt = $pdo->prepare("
      SELECT COUNT(*) 
      FROM satislar s
      INNER JOIN eserler e ON e.EserID = s.EserID
      WHERE e.SergiciID = :sid
    ");
    $stmt->execute([':sid'=>$sergiciId]);
    $satilanAdet = (int)$stmt->fetchColumn();
  } elseif (columnExists($pdo,'satislar','SergiciID')) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM satislar WHERE SergiciID = :sid");
    $stmt->execute([':sid'=>$sergiciId]);
    $satilanAdet = (int)$stmt->fetchColumn();
  }

  // toplam kazanç
  if ($amountCol) {
    if (columnExists($pdo, 'satislar', 'EserID')) {
      $stmt = $pdo->prepare("
        SELECT COALESCE(SUM(s.`$amountCol`),0)
        FROM satislar s
        INNER JOIN eserler e ON e.EserID = s.EserID
        WHERE e.SergiciID = :sid
      ");
      $stmt->execute([':sid'=>$sergiciId]);
      $toplamKazanc = (float)$stmt->fetchColumn();
    } elseif (columnExists($pdo,'satislar','SergiciID')) {
      $stmt = $pdo->prepare("SELECT COALESCE(SUM(`$amountCol`),0) FROM satislar WHERE SergiciID = :sid");
      $stmt->execute([':sid'=>$sergiciId]);
      $toplamKazanc = (float)$stmt->fetchColumn();
    }
  }
}

// ===== Pie yüzdeleri (0'a bölme korumalı) =====
$pieTotal = max(1, $toplamSergi);
$pPast   = ($gecmisSergi / $pieTotal) * 100;
$pFuture = ($gelecekSergi / $pieTotal) * 100;
$pActive = ($aktifSergi / $pieTotal) * 100;

$monthLabel = date('F Y'); // istersen TR ay ismi yaparız
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Raporlar - Art Flow</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
  <style>
    /* SENİN CSS (AYNEN) */
    :root{ --bg:#f2f2f2; --ink:#1a1a1a; --muted:#6b7280; --nav:#1d2733; --accent:#F8D8A0; --accent-2:#385A7E; --card:#ffffff; --line:rgba(0,0,0,.08); --shadow:0 10px 25px rgba(0,0,0,.08); --radius:22px;}
    *{box-sizing:border-box;}
    body{font-family:'Poppins',sans-serif;margin:0;padding:0;background:var(--bg);color:var(--ink);min-height:100vh;display:flex;flex-direction:column;}
    header.header{width:100%;background:var(--nav);border-bottom:3px solid var(--accent);padding:12px 36px;display:flex;align-items:center;justify-content:space-between;position:sticky;top:0;z-index:999;}
    header.header .logo{display:flex;flex-direction:column;line-height:1.1;}
    header.header .logo .logo-text{color:#fff;font-weight:800;letter-spacing:2px;font-size:22px;}
    header.header .logo .logo-subtext{color:rgba(255,255,255,.75);font-size:12px;letter-spacing:1px;margin-top:2px;}
    nav.sergicidashboard-nav{display:flex;align-items:center;gap:18px;flex-wrap:wrap;}
    nav.sergicidashboard-nav .nav-item{color:#fff;text-decoration:none;font-weight:600;font-size:14px;padding:10px 14px;border-radius:999px;transition:background .15s ease,opacity .15s ease,color .15s ease;}
    nav.sergicidashboard-nav .nav-item:hover{background:rgba(255,255,255,.08);opacity:.95;}
    nav.sergicidashboard-nav .nav-item.active-dash-nav{background:var(--accent);color:#000;font-weight:700;}
    nav.sergicidashboard-nav .logout-btn{background:#000;color:#fff;padding:10px 18px;border-radius:999px;}
    nav.sergicidashboard-nav .logout-btn:hover{background:rgba(0,0,0,.85);}
    @media (max-width:900px){header.header{padding:10px 18px;flex-direction:column;align-items:flex-start;gap:10px;}nav.sergicidashboard-nav{gap:12px;}}
    main{width:92%;max-width:1200px;margin:28px auto 36px;flex:1;}
    .page-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-bottom:16px;}
    .page-head h1{margin:0;font-size:24px;font-weight:800;letter-spacing:.2px;}
    .page-head .sub{margin:0;color:var(--muted);font-size:13px;font-weight:500;}
    .actions{display:flex;gap:10px;flex-wrap:wrap;}
    .btn{border:none;cursor:pointer;border-radius:999px;padding:10px 16px;font-weight:800;font-size:13px;text-decoration:none;display:inline-flex;align-items:center;justify-content:center;transition:transform .12s ease,opacity .12s ease,box-shadow .12s ease;box-shadow:0 10px 20px rgba(0,0,0,.10);user-select:none;}
    .btn:hover{transform:translateY(-1px);opacity:.96;}
    .btn:active{transform:translateY(0px);opacity:.92;}
    .btn-excel{background:#1f7a46;color:#fff;}
    .btn-pdf{background:#c0392b;color:#fff;}
    .dashboard-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px;width:100%;margin-top:14px;}
    @media (max-width:1100px){.dashboard-grid{grid-template-columns:repeat(2,minmax(0,1fr));}}
    @media (max-width:700px){.dashboard-grid{grid-template-columns:1fr;}}
    .card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);padding:18px;position:relative;overflow:hidden;}
    .card h3{font-size:14px;color:#111827;font-weight:700;margin:0 0 12px 0;}
    .card-options{position:absolute;top:12px;right:14px;color:rgba(0,0,0,.35);font-weight:900;letter-spacing:2px;user-select:none;}
    .earnings-amount{font-size:28px;font-weight:800;color:#0d1a26;margin-bottom:10px;}
    .chart-placeholder{height:110px;background:linear-gradient(to right,#e0e0e0 0%,#eee 100%);border-radius:14px;position:relative;overflow:hidden;}
    .earnings-chart::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 25' preserveAspectRatio='none'%3E%3Cpath fill='none' stroke='%237a52a3' stroke-width='0.9' d='M0 20 Q10 10, 20 18 T40 12 T60 18 T80 8 T100 15' /%3E%3C/svg%3E") no-repeat center bottom;background-size:100% 110px;opacity:.9;}
    .exhibitions h3{display:flex;justify-content:space-between;align-items:center;gap:10px;}
    .exhibitions h3 span{font-size:12px;font-weight:600;color:var(--muted);}
    .pie-chart-area{display:flex;justify-content:center;align-items:center;height:160px;position:relative;margin-top:4px;}
    .pie-chart{width:120px;height:120px;border-radius:50%;box-shadow:0 0 0 10px #f1f1f1 inset;}
    .pie-chart-area > div.count{position:absolute;font-size:14px;font-weight:800;color:#111827;}
    .past-count{right:58px;top:32px;color:#fff;text-shadow:0 2px 6px rgba(0,0,0,.35);}
    .future-count{left:58px;bottom:30px;color:#fff;text-shadow:0 2px 6px rgba(0,0,0,.35);}
    .active-count{right:52px;top:64px;color:#111827;}
    .legend{display:flex;justify-content:center;gap:16px;margin-top:12px;font-size:12px;color:#374151;font-weight:600;}
    .legend-item{display:flex;align-items:center;gap:6px;}
    .legend-color{width:10px;height:10px;border-radius:50%;display:inline-block;}
    .legend-color.active{background:#7ac3e9;}
    .legend-color.future{background:#f7a2b9;}
    .legend-color.past{background:#7a52a3;}
    .bar-chart-area{height:120px;display:flex;align-items:flex-end;justify-content:space-between;padding-top:6px;}
    .bar-group{width:100%;display:flex;justify-content:space-around;height:100%;align-items:flex-end;gap:6px;}
    .bar{width:10px;background:#7a52a3;border-radius:10px 10px 0 0;opacity:.85;}
    .bar-labels{display:flex;justify-content:space-around;margin-top:10px;font-size:11px;color:#6b7280;gap:10px;}
    .bar-label-item{width:33%;text-align:center;font-weight:700;}
    .bar-value{font-weight:900;font-size:12px;color:#111827;margin-top:4px;}
    .bar-value.up{color:#16a34a;}
    .bar-value.down{color:#dc2626;}
    .summary-cards{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:16px;margin-top:8px;}
    @media (max-width:900px){.summary-cards{grid-template-columns:repeat(2,minmax(0,1fr));}}
    @media (max-width:520px){.summary-cards{grid-template-columns:1fr;}}
    .summary-card-item{background:#efece2;border:1px solid rgba(0,0,0,.06);border-radius:18px;padding:16px 12px;text-align:center;font-size:14px;font-weight:800;color:#5d4037;box-shadow:0 10px 20px rgba(0,0,0,.06);}
    .summary-card-item span{display:block;font-size:28px;font-weight:900;color:#111827;margin-top:6px;}
    .section-card{background:var(--card);border:1px solid var(--line);border-radius:var(--radius);box-shadow:var(--shadow);padding:18px;margin-top:18px;}
    .section-title{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;}
    .section-title h2{margin:0;font-size:16px;font-weight:900;}
    .table-wrap{overflow:auto;border-radius:16px;border:1px solid rgba(0,0,0,.06);}
    table.data-table{width:100%;border-collapse:collapse;min-width:900px;background:#fff;}
    table.data-table thead th{text-align:left;font-size:12px;letter-spacing:.2px;padding:12px 12px;background:rgba(56,90,126,.08);color:#0d1a26;border-bottom:1px solid rgba(0,0,0,.08);white-space:nowrap;}
    table.data-table tbody td{padding:12px 12px;border-bottom:1px solid rgba(0,0,0,.06);font-size:13px;color:#111827;white-space:nowrap;}
    table.data-table tbody tr:hover{background:rgba(248,216,160,.22);}
    .pill{display:inline-flex;align-items:center;padding:6px 10px;border-radius:999px;font-size:12px;font-weight:800;border:1px solid rgba(56,90,126,.18);background:rgba(56,90,126,.08);color:var(--accent-2);}
    footer{background:var(--nav);color:#fff;padding:12px 22px;font-size:12px;display:flex;align-items:center;justify-content:space-between;gap:10px;border-top:3px solid var(--accent);}
    footer a{color:#fff;text-decoration:none;opacity:.9;}
    footer a:hover{opacity:1;}
    .help-icon{background:#fff;color:#111827;border-radius:50%;width:20px;height:20px;display:inline-flex;align-items:center;justify-content:center;font-weight:900;font-size:11px;margin-left:10px;}
    .social-icons{display:flex;align-items:center;gap:8px;}
    .social-icons span{border:1px solid rgba(255,255,255,.7);border-radius:6px;padding:2px 7px;font-weight:700;font-size:11px;opacity:.95;}
  </style>
</head>
<body>

<header class="header">
  <div class="logo">
    <span class="logo-text">ART FLOW</span>
    <span class="logo-subtext">DİJİTAL SANAT GALERİSİ</span>
  </div>

  <nav class="sergicidashboard-nav">
    <a href="sergicidashboard.php" class="nav-item">Dashboard</a>
    <a href="sergicieserlerim.php" class="nav-item">Eserlerim</a>
    <a href="sergiciraporlar.php" class="nav-item active-dash-nav">Raporlar</a>
    <a href="sergiciprofilim.php" class="nav-item">Profilim</a>
    <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main>
  <div class="page-head">
    <div>
      <h1>Raporlar</h1>
      <p class="sub">Raporlarını dışa aktarabilir veya PDF/Excel olarak indirebilirsin.</p>
    </div>

    <div class="actions">
      <a class="btn btn-excel" href="sergici_rapor_excel.php">Excel'e Dönüştür</a>
      <a class="btn btn-pdf" href="sergici_rapor_pdf.php">PDF'e Dönüştür</a>
    </div>
  </div>

  <div class="dashboard-grid">
    <div class="card total-earnings">
      <span class="card-options">...</span>
      <h3>Toplam Kazanç</h3>
      <div class="earnings-amount">₺<?= number_format($toplamKazanc, 2, ',', '.') ?></div>
      <div class="chart-placeholder earnings-chart"></div>
    </div>

    <div class="card exhibitions">
      <span class="card-options">...</span>
      <h3>Sergiler <span><?= e($monthLabel) ?></span></h3>

      <div class="pie-chart-area">
        <div class="pie-chart" style="background: conic-gradient(
          #7a52a3 0% <?= $pPast ?>%,
          #f7a2b9 <?= $pPast ?>% <?= ($pPast+$pFuture) ?>%,
          #7ac3e9 <?= ($pPast+$pFuture) ?>% 100%
        )"></div>

        <div class="count past-count"><?= (int)$gecmisSergi ?></div>
        <div class="count future-count"><?= (int)$gelecekSergi ?></div>
        <div class="count active-count"><?= (int)$aktifSergi ?></div>
      </div>

      <div class="legend">
        <div class="legend-item"><span class="legend-color active"></span> Aktif</div>
        <div class="legend-item"><span class="legend-color future"></span> Gelecek</div>
        <div class="legend-item"><span class="legend-color past"></span> Geçmiş</div>
      </div>
    </div>

    <div class="card total-exhibitions">
      <span class="card-options">...</span>
      <h3>Satış Özeti</h3>

      <div style="font-weight:800; color:#111827; margin-bottom:8px;">
        Satılan: <?= (int)$satilanAdet ?> • Satışa Açık: <?= (int)$satisaAcik ?> • Kapalı: <?= (int)$bekleyen ?>
      </div>

      <div class="bar-chart-area">
        <div class="bar-group">
          <?php
            // basit bar: satilan/satisaAcik/toplamEser oranı
            $b1 = $toplamEser ? min(100, ($satilanAdet/$toplamEser)*100) : 10;
            $b2 = $toplamEser ? min(100, ($satisaAcik/$toplamEser)*100) : 30;
            $b3 = 80; // görsel amaçlı
          ?>
          <div class="bar" style="height: <?= (int)$b1 ?>%;"></div>
          <div class="bar" style="height: <?= (int)$b2 ?>%;"></div>
          <div class="bar" style="height: <?= (int)$b3 ?>%;"></div>
        </div>
      </div>

      <div class="bar-labels">
        <div class="bar-label-item">Satılan <div class="bar-value up"><?= (int)$satilanAdet ?></div></div>
        <div class="bar-label-item">Satışa Açık <div class="bar-value up"><?= (int)$satisaAcik ?></div></div>
        <div class="bar-label-item">Toplam Eser <div class="bar-value up"><?= (int)$toplamEser ?></div></div>
      </div>
    </div>
  </div>

  <div class="summary-cards">
    <div class="summary-card-item">Toplam Sergi <span><?= (int)$toplamSergi ?></span></div>
    <div class="summary-card-item">Toplam Eser <span><?= (int)$toplamEser ?></span></div>
    <div class="summary-card-item">Satılan <span><?= (int)$satilanAdet ?></span></div>
    <div class="summary-card-item">Satışa Kapalı <span><?= (int)$bekleyen ?></span></div>
  </div>

  <section class="section-card">
    <div class="section-title">
      <h2>Sergilerim</h2>
      <span class="pill">Toplam: <?= (int)count($sergiler) ?></span>
    </div>

    <div class="table-wrap">
      <table class="data-table">
        <thead>
          <tr>
            <th>SergiID</th>
            <th>GalericiID</th>
            <th>Sergi Adı</th>
            <th>Başlangıç</th>
            <th>Bitiş</th>
            <th>SergiciID</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($sergiler)): ?>
          <tr>
            <td colspan="8" style="text-align:center; padding:16px; color:#6b7280; font-weight:700;">
              Bu sergiciye ait sergi kaydı bulunamadı.
            </td>
          </tr>
        <?php else: ?>
          <?php foreach ($sergiler as $s): ?>
            <tr>
              <td><?= (int)$s['SergiID'] ?></td>
              <td><?= (int)$s['GalericiID'] ?></td>
              <td><?= e($s['SergiAdi']) ?></td>
              <td><?= e($s['BaslangicTarihi']) ?></td>
              <td><?= e($s['BitisTarihi']) ?></td>
              <td><?= (int)$s['SergiciID'] ?></td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  </section>

</main>

<footer>
  <p>@2025 Tüm Hakları Saklıdır</p>
  <a href="#">Hakkımızda</a>
  <span class="help-icon">?</span>
  <div class="social-icons">
    <span>X</span><span>İ</span><span>f</span><span>▶️</span>
  </div>
</footer>

</body>
</html>
