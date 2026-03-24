<?php
session_start();
require_once __DIR__ . '/config.php';

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
  header("Location: giris.php"); exit;
}
if (!isset($pdo) || !($pdo instanceof PDO)) die("config.php içinde \$pdo bulunamadı.");
function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz oturum.");

$q = trim($_GET['q'] ?? '');
$sergiciFiltre = (int)($_GET['sergici_id'] ?? 0);


/* === Sergici listesi (dropdown) === */
$sergiciListeStmt = $pdo->prepare("
  SELECT SergiciID, AdSoyad
  FROM sergiciler
  WHERE GalericiID = :gid
  ORDER BY AdSoyad
");
$sergiciListeStmt->execute([':gid'=>$galericiId]);
$sergiciListesi = $sergiciListeStmt->fetchAll(PDO::FETCH_ASSOC);

/* === Müşteri listesi (ALIAS ile karışma yok) === */
$sql = "
  SELECT
    m.MusteriID,
    m.AdSoyad   AS MusteriAdSoyad,
    m.Eposta,
    m.Notlar,
    m.Fiyat,
    m.KayitTarihi,
    e.Baslik    AS EserBaslik,
    s.AdSoyad   AS SergiciAdSoyad,
    s.SergiciID AS SergiciID
  FROM musteriler m
  LEFT JOIN eserler e     ON e.EserID = m.EserID
  LEFT JOIN sergiciler s  ON s.SergiciID = m.SergiciID
  WHERE m.GalericiID = :gid
";
$params = [':gid' => $galericiId];

if ($sergiciFiltre > 0) {
  $sql .= " AND m.SergiciID = :sid ";
  $params[':sid'] = $sergiciFiltre;
}


if ($q !== '') {
  $sql .= " AND (
      m.AdSoyad LIKE :q OR m.Eposta LIKE :q OR m.Notlar LIKE :q
      OR e.Baslik LIKE :q OR s.AdSoyad LIKE :q
  )";
  $params[':q'] = "%$q%";
}

$sql .= " ORDER BY s.AdSoyad ASC, m.MusteriID DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!doctype html>
<html lang="tr">
<head>
  <meta charset="utf-8">
  <title>Müşteriler</title>

<style>
:root{--primary:#1d2733;--accent:#F8D8A0;--panel:#4b6789;--text:#333;--bg:#f2f2f2}
*{box-sizing:border-box}
body{margin:0;font-family:Arial,sans-serif;background:var(--bg);color:var(--text);padding-top:78px}
a{text-decoration:none;color:inherit}

header.navbar{
  width:100%;background:var(--primary);border-bottom:3px solid var(--accent);
  padding:12px 36px;display:flex;align-items:center;justify-content:space-between;
  position:fixed;top:0;left:0;z-index:999;color:#fff
}
header.navbar .logo{display:flex;flex-direction:column;line-height:1.1}
header.navbar .logo .art-flow-logo{display:flex;gap:10px;align-items:baseline}
header.navbar .logo .art-text,header.navbar .logo .flow-text{color:#fff;font-weight:800;letter-spacing:2px;font-size:22px}
header.navbar .logo .slogan{margin-top:2px;color:rgba(255,255,255,.75);font-size:12px;letter-spacing:1px}
header.navbar .nav-links{display:flex;align-items:center;gap:18px;flex-wrap:wrap}
header.navbar .nav-links a{color:#fff;font-weight:600;font-size:14px;padding:10px 14px;border-radius:999px}
header.navbar .nav-links a:hover{background:rgba(255,255,255,.08)}
header.navbar .nav-links a.active{background:var(--accent);color:#000;font-weight:700}
header.navbar .nav-links a[href="cikis.php"]{background:#000;color:#fff;padding:10px 18px;border-radius:999px}

.main-content{padding:40px 20px;display:flex;justify-content:center}
.form-page-container{width:95%;max-width:1200px}
.box{
  width:100%;
  max-width:1100px;
  margin:0 auto;
  background:#fff;
  border-radius:22px;
  padding:18px;
  box-shadow:0 10px 26px rgba(0,0,0,.12);
}
.top{
  display:flex;align-items:center;justify-content:space-between;
  gap:14px;flex-wrap:wrap;margin-bottom:14px;
}
.page-title{margin:0;font-size:22px;font-weight:800}
.search{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
.search form{display:flex;gap:10px;align-items:center;margin:0;flex-wrap:wrap}
.search input[type="text"]{
  padding:10px 12px;border-radius:10px;border:1px solid #ccc;min-width:260px;outline:none
}
.search select{
  padding:10px 12px;border-radius:10px;border:1px solid #ccc;outline:none;min-width:220px
}
.btn{
  background:#385A7E;color:#fff;border:0;padding:10px 16px;border-radius:10px;
  cursor:pointer;display:inline-block;font-weight:700
}
.btn:hover{opacity:.95}
.btn-disabled{opacity:.5;cursor:not-allowed}


table{width:100%;border-collapse:collapse}
th,td{padding:12px 10px;border-bottom:1px solid #eee;text-align:left;font-size:14px;vertical-align:top}
th{background:#f3f3f3;color:#111;font-weight:800}
.actions{display:flex;gap:8px}
.money{white-space:nowrap;font-weight:800}

@media (max-width:900px){
  header.navbar{padding:10px 18px;flex-direction:column;align-items:flex-start;gap:10px}
  .search input[type="text"]{min-width:200px}
}
</style>
</head>

<body>

<header class="navbar">
  <div class="logo">
    <div class="art-flow-logo">
      <span class="art-text">ART</span>
      <span class="flow-text">FLOW</span>
    </div>
    <p class="slogan">DİJİTAL SANAT GALERİSİ</p>
  </div>

  <nav class="nav-links">
    <a href="galericidashboard.php">Dashboard</a>
    <a href="galericisergicitanimlama.php">Sergici Tanımlama</a>
    <a href="galericimusteribilgileri.php" class="active">Müşteri Bilgileri</a>
    <a href="galericisergiler.php">Sergiler</a>
    <a href="galericiraporlar.php">Raporlar</a>
    <a href="galericiprofilim.php">Profilim</a>
    <a href="cikis.php" class="logout-btn">Çıkış Yap</a>
  </nav>
</header>

<main class="main-content">
  <div class="form-page-container">

    <div class="box">
      <div class="top">
        <h2 class="page-title">MÜŞTERİLER</h2>

       <div class="search">

  <!-- 1) Arama / Filtre Formu -->
  <form method="get" action="galericimusteribilgileri.php" id="filterForm"
        style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin:0">

    <input type="text" name="q"
           placeholder="Ara (ad, eser, sergici, e-posta...)"
           value="<?= e($q) ?>">
 <!-- ARA BUTONU -->
  <button class="btn" type="submit">Ara</button>
  
    <select name="sergici_id" id="sergiciSelect"
            style="padding:10px 12px;border-radius:10px;border:1px solid #ccc;outline:none;min-width:220px">
      <option value="0">Tüm Sergiciler</option>
      <?php foreach($sergiciListesi as $sx): ?>
        <option value="<?= (int)$sx['SergiciID'] ?>" <?= ($sergiciFiltre==(int)$sx['SergiciID']) ? 'selected' : '' ?>>
          <?= e($sx['AdSoyad']) ?>
        </option>
      <?php endforeach; ?>
    </select>

    <button class="btn" type="submit">Filtrele</button>
    <a class="btn" href="galericimusteribilgileri.php">Temizle</a>
  </form>

  <!-- 2) PDF Formu (AYRI!) -->
  <form method="get" action="galericimusteribilgileripdf.php"
        target="_blank" rel="noopener"
        style="margin:0;display:inline-block">

    <input type="hidden" name="sergici_id" value="<?= (int)$sergiciFiltre ?>">
    <input type="hidden" name="q" value="<?= e($q) ?>">

    <button class="btn <?= $sergiciFiltre>0 ? '' : 'btn-disabled' ?>"
            type="submit" <?= $sergiciFiltre>0 ? '' : 'disabled' ?>>
      PDF Al
    </button>
  </form>

  <a class="btn" href="galericimusteriekle.php">+ Müşteri Ekle</a>

</div>



      <table>
        <thead>
          <tr>
            <th>#</th>
            <th>Müşteri</th>
            <th>E-posta</th>
            <th>Eser</th>
            <th>Sergici</th>
            <th>Fiyat</th>
            <th>Notlar</th>
            <th>Kayıt</th>
            <th>İşlem</th>
          </tr>
        </thead>
        <tbody>
        <?php if (!$rows): ?>
          <tr><td colspan="9" style="text-align:center;padding:18px">Henüz müşteri kaydı yok.</td></tr>
        <?php else: ?>
          <?php foreach($rows as $r): ?>
            <tr>
              <td><?= (int)$r['MusteriID'] ?></td>
              <td><?= e($r['MusteriAdSoyad']) ?></td>
              <td><?= e($r['Eposta']) ?></td>
              <td><?= e($r['EserBaslik'] ?? '') ?></td>
              <td><?= e($r['SergiciAdSoyad'] ?? '') ?></td>
              <td class="money">₺ <?= number_format((float)$r['Fiyat'], 2, ',', '.') ?></td>
              <td><?= e($r['Notlar']) ?></td>
              <td><?= e($r['KayitTarihi']) ?></td>
              <td>
                <div class="actions">
                  <a class="btn" href="galericimusteriduzenle.php?id=<?= (int)$r['MusteriID'] ?>">Düzenle / Sil</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

  </div>
</main>

</body>

<script>
const sel = document.getElementById('sergiciSelect');
if (sel) {
  sel.addEventListener('change', () => document.getElementById('filterForm').submit());
}
</script>

</html>
