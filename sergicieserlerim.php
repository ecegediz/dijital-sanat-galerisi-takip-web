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

/*
  ✅ ESERLERİ ÇEK
  - "Durum" mantığı her projede farklı olur.
  - Ben 2 şekilde destekliyorum:
    1) eserler.Durum = 'Aktif' / 'Gecmis'
    2) eserler.AktifMi = 1/0
  Hangisi varsa ona göre filtreleyelim diye aşağıda esnek bir sorgu yaptım.
*/

// kolon var mı kontrol (esnek)
$cols = $pdo->query("SHOW COLUMNS FROM eserler")->fetchAll(PDO::FETCH_ASSOC);
$colNames = array_map(fn($c) => $c['Field'], $cols);

$hasDurum   = in_array('Durum', $colNames, true);
$hasAktifMi = in_array('AktifMi', $colNames, true);

// görsel kolon adı (Gorsel / ResimYolu / KapakGorsel vb)
$imgCol = null;
foreach (['Gorsel','ResimYolu','KapakGorsel','GorselYolu','Foto'] as $cand) {
  if (in_array($cand, $colNames, true)) { $imgCol = $cand; break; }
}
// eser adı kolon adı
$nameCol = null;
foreach (['EserAdi','Baslik','Ad','EserIsmi'] as $cand) {
  if (in_array($cand, $colNames, true)) { $nameCol = $cand; break; }
}
if (!$nameCol) $nameCol = 'EserID'; // fallback

// Aktif & Geçmiş sorguları
if ($hasDurum) {
  $sqlAktif  = "SELECT * FROM eserler WHERE SergiciID = :sid AND Durum IN ('Aktif','Yayinda','Sergide') ORDER BY EserID DESC";
  $sqlGecmis = "SELECT * FROM eserler WHERE SergiciID = :sid AND Durum IN ('Gecmis','Arsiv','Pasif') ORDER BY EserID DESC";
} elseif ($hasAktifMi) {
  $sqlAktif  = "SELECT * FROM eserler WHERE SergiciID = :sid AND AktifMi = 1 ORDER BY EserID DESC";
  $sqlGecmis = "SELECT * FROM eserler WHERE SergiciID = :sid AND AktifMi = 0 ORDER BY EserID DESC";
} else {
  // Durum kolonu yoksa: hepsini aktifte gösterelim (sen söyle, ayırmayı kurarız)
  $sqlAktif  = "SELECT * FROM eserler WHERE SergiciID = :sid ORDER BY EserID DESC";
  $sqlGecmis = "SELECT * FROM eserler WHERE SergiciID = :sid AND 1=0";
}

$stmt = $pdo->prepare($sqlAktif);
$stmt->execute([':sid' => $sergiciId]);
$aktifEserler = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare($sqlGecmis);
$stmt->execute([':sid' => $sergiciId]);
$gecmisEserler = $stmt->fetchAll(PDO::FETCH_ASSOC);

// görsel yolu helper
function eser_img($row, $imgCol){
  // proje klasörüne göre ayarla: uploads/, images/ vb.
  $default = "https://via.placeholder.com/600x600?text=Eser";
  if (!$imgCol) return $default;

  $v = trim((string)($row[$imgCol] ?? ''));
  if ($v === '') return $default;

  // Eğer DB'de sadece dosya adı varsa:
  // return "uploads/eserler/" . $v;
  // Eğer DB'de zaten tam/relative path varsa:
  return $v;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Sergici Eserlerim - Art Flow</title>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">

  <style>
    :root{
      --bg: #f2f2f2;
      --ink: #1a1a1a;
      --muted: #6b7280;
      --nav: #1d2733;
      --accent: #F8D8A0;
      --accent-2: #385A7E;
      --card: #ffffff;
      --soft: #f8f1dd;
      --line: rgba(0,0,0,.08);
      --shadow: 0 10px 25px rgba(0,0,0,.08);
      --radius: 22px;
    }

    *{ box-sizing: border-box; }

    body{
      font-family: 'Poppins', sans-serif;
      margin:0;
      padding:0;
      background: var(--bg);
      color: var(--ink);
      min-height: 100vh;
      display:flex;
      flex-direction:column;
    }

    header.header{
      width:100%;
      background: var(--nav);
      border-bottom: 3px solid var(--accent);
      padding: 12px 36px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      position: sticky;
      top:0;
      z-index:999;
    }

    header.header .logo{
      display:flex;
      flex-direction:column;
      line-height:1.1;
    }
    header.header .logo .logo-text{
      color:#fff;
      font-weight:800;
      letter-spacing:2px;
      font-size:22px;
    }
    header.header .logo .logo-subtext{
      color: rgba(255,255,255,.75);
      font-size:12px;
      letter-spacing:1px;
      margin-top:2px;
    }

    nav.sergicidashboard-nav{
      display:flex;
      align-items:center;
      gap:18px;
      flex-wrap:wrap;
    }

    nav.sergicidashboard-nav .nav-item{
      color:#fff;
      text-decoration:none;
      font-weight:600;
      font-size:14px;
      padding:10px 14px;
      border-radius:999px;
      transition: background .15s ease, opacity .15s ease, color .15s ease;
    }
    nav.sergicidashboard-nav .nav-item:hover{
      background: rgba(255,255,255,.08);
      opacity:.95;
    }
    nav.sergicidashboard-nav .nav-item.active-dash-nav{
      background: var(--accent);
      color:#000;
      font-weight:700;
    }
    nav.sergicidashboard-nav .logout-btn{
      background:#000;
      color:#fff;
      padding:10px 18px;
      border-radius:999px;
    }
    nav.sergicidashboard-nav .logout-btn:hover{
      background: rgba(0,0,0,.85);
    }

    @media (max-width: 900px){
      header.header{
        padding: 10px 18px;
        flex-direction:column;
        align-items:flex-start;
        gap:10px;
      }
      nav.sergicidashboard-nav{ gap:12px; }
    }

    main{
      width: 92%;
      max-width: 1200px;
      margin: 28px auto 36px;
      flex:1;
    }

    .page-head{
      display:flex;
      align-items:flex-end;
      justify-content:space-between;
      gap:16px;
      margin-bottom: 16px;
    }

    .page-head h1{
      margin:0;
      font-size:24px;
      font-weight:800;
      letter-spacing:.2px;
    }

    .page-head .sub{
      margin:0;
      color: var(--muted);
      font-size: 13px;
      font-weight: 500;
    }

    .section-card{
      background: var(--card);
      border: 1px solid var(--line);
      border-radius: var(--radius);
      box-shadow: var(--shadow);
      padding: 18px;
      margin-top: 16px;
    }

    .section-title{
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:10px;
      margin-bottom: 14px;
    }

    .section-title h2{
      margin:0;
      font-size: 16px;
      font-weight: 800;
      letter-spacing: .2px;
    }

    .badge{
      font-size: 12px;
      font-weight: 700;
      padding: 6px 10px;
      border-radius: 999px;
      background: rgba(56,90,126,.10);
      color: var(--accent-2);
      border: 1px solid rgba(56,90,126,.18);
      white-space: nowrap;
    }

    .eser-grid{
      display:grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      gap: 18px;
    }

    @media (max-width: 1100px){
      .eser-grid{ grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
    @media (max-width: 800px){
      .eser-grid{ grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
    @media (max-width: 520px){
      .eser-grid{ grid-template-columns: 1fr; }
    }

    .eser-item{
      background: #fff;
      border: 1px solid var(--line);
      border-radius: 18px;
      overflow:hidden;
      transition: transform .15s ease, box-shadow .15s ease;
      box-shadow: 0 8px 16px rgba(0,0,0,.06);
    }
    .eser-item:hover{
      transform: translateY(-2px);
      box-shadow: 0 14px 26px rgba(0,0,0,.10);
    }

    .eser-media{
      position:relative;
      width:100%;
      aspect-ratio: 1 / 1;
      background: #f3f4f6;
      overflow:hidden;
    }
    .eser-media img{
      width:100%;
      height:100%;
      object-fit: cover;
      display:block;
    }

    .eser-chip{
      position:absolute;
      top:10px;
      left:10px;
      padding:6px 10px;
      border-radius:999px;
      font-size:12px;
      font-weight:800;
      background: rgba(0,0,0,.72);
      color:#fff;
      letter-spacing:.3px;
    }

    .eser-body{
      padding: 12px 12px 14px;
    }

    .eser-name{
      margin:0 0 6px;
      font-size: 14px;
      font-weight: 800;
      color:#111827;
      min-height: 20px;
    }

    .eser-meta{
      margin:0;
      font-size: 12px;
      color: var(--muted);
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:10px;
    }

    .empty-item{
      border: 2px dashed rgba(56,90,126,.35);
      background: rgba(56,90,126,.04);
      border-radius: 18px;
      min-height: 100%;
      aspect-ratio: 1 / 1;
      display:flex;
      align-items:center;
      justify-content:center;
      color: rgba(56,90,126,.75);
      font-weight: 700;
      text-align:center;
      padding: 16px;
    }

    .empty-item.past{
      border-color: rgba(107,114,128,.35);
      color: rgba(107,114,128,.85);
      background: rgba(107,114,128,.06);
    }

    footer{
      background: var(--nav);
      color:#fff;
      padding: 12px 22px;
      font-size: 12px;
      display:flex;
      align-items:center;
      justify-content:space-between;
      gap:10px;
      border-top: 3px solid var(--accent);
    }

    footer a{
      color:#fff;
      text-decoration:none;
      opacity:.9;
    }
    footer a:hover{ opacity:1; }

    .help-icon{
      background:#fff;
      color:#111827;
      border-radius:50%;
      width:20px;
      height:20px;
      display:inline-flex;
      align-items:center;
      justify-content:center;
      font-weight:900;
      font-size:11px;
      margin-left:10px;
    }

    .social-icons{
      display:flex;
      align-items:center;
      gap:8px;
    }
    .social-icons span{
      border: 1px solid rgba(255,255,255,.7);
      border-radius: 6px;
      padding: 2px 7px;
      font-weight: 700;
      font-size: 11px;
      opacity: .95;
    }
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
      <a href="sergicieserlerim.php" class="nav-item active-dash-nav">Eserlerim</a>
      <a href="sergiciraporlar.php" class="nav-item">Raporlar</a>
      <a href="sergiciprofilim.php" class="nav-item">Profilim</a>
      <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
    </nav>
  </header>

  <main>
    <div class="page-head">
      <div>
        <h1>Eserlerim</h1>
        <p class="sub">Bu sayfada aktif ve geçmiş eserlerini düzenli şekilde görebilirsin.</p>
      </div>
    </div>

    <!-- AKTİF ESERLER -->
    <section class="section-card">
      <div class="section-title">
        <h2>Aktif Eserler</h2>
        <span class="badge">Sergide / Yayında • <?= (int)count($aktifEserler) ?></span>
      </div>

      <div class="eser-grid">
        <?php if (empty($aktifEserler)): ?>
          <div class="empty-item">Yeni eser henüz yok<br>(Boş alan)</div>
        <?php else: ?>
          <?php foreach ($aktifEserler as $row): ?>
            <?php
              $id = (int)($row['EserID'] ?? 0);
              $name = $row[$nameCol] ?? ('Eser #' . $id);
              $img = eser_img($row, $imgCol);
            ?>
            <div class="eser-item">
              <div class="eser-media">
                <span class="eser-chip">#<?= str_pad((string)$id, 3, '0', STR_PAD_LEFT) ?></span>
                <img src="<?= e($img) ?>" alt="<?= e($name) ?>">
              </div>
              <div class="eser-body">
                <p class="eser-name"><?= e($name) ?></p>
                <p class="eser-meta">
                  <span>Kod: <?= str_pad((string)$id, 3, '0', STR_PAD_LEFT) ?></span>
                  <span>Aktif</span>
                </p>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>

    <!-- GEÇMİŞ ESERLER -->
    <section class="section-card">
      <div class="section-title">
        <h2>Geçmiş Eserlerim</h2>
        <span class="badge">Arşiv • <?= (int)count($gecmisEserler) ?></span>
      </div>

      <div class="eser-grid">
        <?php if (empty($gecmisEserler)): ?>
          <div class="empty-item past">Arşivde başka eser yok<br>(Boş alan)</div>
        <?php else: ?>
          <?php foreach ($gecmisEserler as $row): ?>
            <?php
              $id = (int)($row['EserID'] ?? 0);
              $name = $row[$nameCol] ?? ('Eser #' . $id);
              $img = eser_img($row, $imgCol);
            ?>
            <div class="eser-item">
              <div class="eser-media">
                <span class="eser-chip">#<?= str_pad((string)$id, 3, '0', STR_PAD_LEFT) ?></span>
                <img src="<?= e($img) ?>" alt="<?= e($name) ?>">
              </div>
              <div class="eser-body">
                <p class="eser-name"><?= e($name) ?></p>
                <p class="eser-meta">
                  <span>Kod: <?= str_pad((string)$id, 3, '0', STR_PAD_LEFT) ?></span>
                  <span>Geçmiş</span>
                </p>
              </div>
            </div>
          <?php endforeach; ?>
        <?php endif; ?>
      </div>
    </section>

  </main>

  <footer>
    <p>@2025 Tüm Hakları Saklıdır</p>
    <a href="#">Hakkımızda</a>
    <span class="help-icon">?</span>
    <div class="social-icons">
      <span>X</span>
      <span>İ</span>
      <span>f</span>
      <span>▶️</span>
    </div>
  </footer>

</body>
</html>
