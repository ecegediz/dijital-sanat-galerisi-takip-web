<?php
session_start();
require_once __DIR__ . '/config.php'; // $pdo üretiyor olmalı

// --- SADECE GALERICI ---
if (!isset($_SESSION['kullanici_id']) || ($_SESSION['kullanici_rol'] ?? '') !== 'galerici') {
    header("Location: giris.php");
    exit;
}

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) die("Geçersiz galerici oturumu.");

function e($str){ return htmlspecialchars((string)($str ?? ''), ENT_QUOTES, 'UTF-8'); }

// PDO var mı kontrol (config karıştıysa hemen gör)
if (!isset($pdo) || !($pdo instanceof PDO)) {
    die("config.php içinde \$pdo tanımlı değil. config.php PDO üretmeli.");
}

/* ---------------------------------
   SADECE BU GALERICININ ESERLERI
---------------------------------- */
try {
    $stmt = $pdo->prepare("
        SELECT EserID, Baslik, Fiyat
        FROM eserler
        WHERE GalericiID = :gid
        ORDER BY Baslik
    ");
    $stmt->execute([':gid' => $galericiId]);
    $eserler = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    die("Eserler çekilemedi: " . $ex->getMessage());
}

/* -------------------------------
   SATIŞ KAYDETME
-------------------------------- */
$mesaj = '';
$mesaj_tur = 'error';

// form geri doldurma
$old_eser_id = (int)($_POST['eser_id'] ?? 0);
$old_satisfiyati = (string)($_POST['satisfiyati'] ?? '');
$old_satistarihi = (string)($_POST['satistarihi'] ?? date('Y-m-d'));
$old_satis_durumu = (string)($_POST['satis_durumu'] ?? 'Tamamlandi');
$old_must_adsoyad = (string)($_POST['must_adsoyad'] ?? '');
$old_must_eposta  = (string)($_POST['must_eposta'] ?? '');
$old_aciklama     = (string)($_POST['aciklama'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $eserId = $old_eser_id;

    // TR virgül desteği (150,50 -> 150.50)
    $satisFiyatiRaw = str_replace(',', '.', trim($old_satisfiyati));
    $satisFiyati = ($satisFiyatiRaw === '') ? 0 : (float)$satisFiyatiRaw;

    $satisTarihi = trim($old_satistarihi);
    $satisDurumu = $old_satis_durumu;
    $mustAdSoyad = trim($old_must_adsoyad);
    $mustEposta  = trim($old_must_eposta);
    $aciklama    = trim($old_aciklama);

    if ($eserId <= 0 || $satisTarihi === '') {
        $mesaj = "Lütfen eser ve satış tarihini doldurun.";
    } else {

        // Eser gerçekten bu galericiye mi ait?
        $stmt = $pdo->prepare("
            SELECT EserID, Fiyat
            FROM eserler
            WHERE EserID = :eid AND GalericiID = :gid
            LIMIT 1
        ");
        $stmt->execute([':eid' => $eserId, ':gid' => $galericiId]);
        $eser = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$eser) {
            $mesaj = "Bu eser size ait değil veya bulunamadı.";
        } else {

            // fiyat boşsa eserin fiyatını kullan
            if ($satisFiyati <= 0) $satisFiyati = (float)$eser['Fiyat'];

            if ($satisFiyati <= 0) {
                $mesaj = "Satış fiyatı 0 olamaz.";
            } else {

                // satislar.SatisTarihi DATETIME -> date geliyorsa 00:00:00 ekleyelim
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $satisTarihi)) {
                    $satisTarihi .= ' 00:00:00';
                }

                try {
                    $stmtIns = $pdo->prepare("
                        INSERT INTO satislar
                            (EserID, GalericiID, SatisFiyati, SatisTarihi, SatisDurumu, MustAdSoyad, MustEposta, Aciklama)
                        VALUES
                            (:eserId, :galericiId, :satisFiyati, :satisTarihi, :satisDurumu, :mustAdSoyad, :mustEposta, :aciklama)
                    ");

                    $stmtIns->execute([
                        ':eserId'      => $eserId,
                        ':galericiId'  => $galericiId,
                        ':satisFiyati' => $satisFiyati,
                        ':satisTarihi' => $satisTarihi,
                        ':satisDurumu' => $satisDurumu,
                        ':mustAdSoyad' => ($mustAdSoyad === '' ? null : $mustAdSoyad),
                        ':mustEposta'  => ($mustEposta  === '' ? null : $mustEposta),
                        ':aciklama'    => ($aciklama    === '' ? null : $aciklama),
                    ]);

                    // PRG (refresh insert yapmasın)
                    header("Location: galericisatislar.php?ok=1");
                    exit;

                } catch (PDOException $e) {
                    $mesaj = "Satış kaydedilirken hata oluştu: " . $e->getMessage();
                }
            }
        }
    }
}

if (isset($_GET['ok']) && $_GET['ok'] == '1') {
    $mesaj = "Satış başarıyla kaydedildi.";
    $mesaj_tur = 'success';
}

/* ------------------------------------
   SON SATIŞLAR (SADECE BU GALERICİ)
-------------------------------------- */
try {
    $stmt = $pdo->prepare("
        SELECT
            s.SatisID, s.SatisFiyati, s.SatisTarihi, s.SatisDurumu,
            s.MustAdSoyad, s.MustEposta, s.Aciklama,
            e.Baslik AS EserBaslik
        FROM satislar s
        JOIN eserler e ON e.EserID = s.EserID
        WHERE s.GalericiID = :gid
        ORDER BY s.SatisTarihi DESC, s.SatisID DESC
        LIMIT 20
    ");
    $stmt->execute([':gid' => $galericiId]);
    $satislar = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    die("Satışlar çekilemedi: " . $ex->getMessage());
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <title>Satışlar - ART FLOW</title>
    <link rel="stylesheet" href="style.css">
    <style>
        .sales-container{ width:90%; max-width:1100px; background:#f8f1dd; border-radius:35px; padding:30px; box-shadow:0 2px 10px rgba(0,0,0,0.15); }
        .sales-title{ text-align:center; font-size:22px; font-weight:700; margin-bottom:20px; }
        .sales-form label{ font-size:14px; font-weight:bold; }
        .sales-form select,.sales-form input,.sales-form textarea{ width:100%; padding:10px; margin-top:6px; margin-bottom:15px; border-radius:10px; border:1px solid #bbb; }
        .btn-save{ width:100%; padding:10px; border-radius:999px; background: var(--primary-blue); color:#fff; border:none; cursor:pointer; font-weight:bold; }
        .btn-save:hover{ background: var(--primary-blue-dark); }
        .sales-table{ width:100%; border-collapse:collapse; margin-top:30px; font-size:14px; }
        .sales-table th{ background:#2d3948; color:#fff; padding:10px; }
        .sales-table td{ padding:10px; border-bottom:1px solid #cbb89e; }
        .alert-success{ padding:10px; background:#d8f5dc; border-left:5px solid #49a35d; margin-bottom:15px; }
        .alert-error{ padding:10px; background:#ffd4d4; border-left:5px solid #d9534f; margin-bottom:15px; }
    </style>
</head>
<body>

<header class="navbar">
    <div class="logo">
        <span class="logo-main">ART FLOW</span>
        <span class="logo-sub">DİJİTAL SANAT GALERİSİ</span>
    </div>
    <nav class="admindashboard-nav">
        <a href="galericidashboard.php" class="nav-item">Dashboard</a>
        <a href="galericisergicitanimlama.php" class="nav-item">Sergici Tanımlama</a>
        <a href="galericimusteribilgileri.php" class="nav-item">Müşteri Bilgileri</a>
        <a href="galericisergiler.php" class="nav-item">Sergiler</a>
        <a href="galericisatislar.php" class="nav-item active-dash-nav">Satışlar</a>
        <a href="galericiraporlar.php" class="nav-item">Raporlar</a>
        <a href="galericiprofilim.php" class="nav-item">Profilim</a>
        <a href="cikis.php" class="nav-item logout-btn">Çıkış Yap</a>
    </nav>
</header>

<main class="main-content">
    <div class="sales-container">

        <div class="sales-title">SATIŞ EKLE</div>

        <?php if ($mesaj): ?>
            <div class="alert-<?= ($mesaj_tur === 'success') ? 'success' : 'error' ?>">
                <?= e($mesaj) ?>
            </div>
        <?php endif; ?>

        <form method="POST" class="sales-form">
            <label>Eser Seç *</label>
            <select name="eser_id" required>
                <option value="">Seçiniz...</option>
                <?php foreach ($eserler as $eRow): ?>
                    <option value="<?= (int)$eRow['EserID'] ?>" <?= ($old_eser_id==(int)$eRow['EserID'])?'selected':'' ?>>
                        <?= e($eRow['Baslik']) ?> (<?= number_format((float)$eRow['Fiyat'], 2, ',', '.') ?> ₺)
                    </option>
                <?php endforeach; ?>
            </select>

            <label>Satış Fiyatı (₺)</label>
            <input type="text" name="satisfiyati" value="<?= e($old_satisfiyati) ?>" placeholder="Boş bırakırsan eserin fiyatını kullanır.">

            <label>Satış Tarihi *</label>
            <input type="date" name="satistarihi" value="<?= e($old_satistarihi) ?>" required>

            <label>Satış Durumu</label>
            <select name="satis_durumu">
                <option value="Tamamlandi" <?= ($old_satis_durumu==='Tamamlandi')?'selected':'' ?>>Tamamlandı</option>
                <option value="Beklemede"  <?= ($old_satis_durumu==='Beklemede')?'selected':'' ?>>Beklemede</option>
            </select>

            <label>Müşteri Ad-Soyad</label>
            <input type="text" name="must_adsoyad" value="<?= e($old_must_adsoyad) ?>" placeholder="Opsiyonel">

            <label>Müşteri E-posta</label>
            <input type="email" name="must_eposta" value="<?= e($old_must_eposta) ?>" placeholder="Opsiyonel">

            <label>Açıklama</label>
            <textarea name="aciklama" rows="2" placeholder="İsteğe bağlı"><?= e($old_aciklama) ?></textarea>

            <button type="submit" class="btn-save">Satışı Kaydet</button>
        </form>

        <h2 style="margin-top: 30px; text-align:center;">Son Satışlar</h2>

        <table class="sales-table">
            <thead>
            <tr>
                <th>#</th>
                <th>Eser</th>
                <th>Fiyat</th>
                <th>Tarih</th>
                <th>Durum</th>
                <th>Müşteri</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($satislar)): ?>
                <tr><td colspan="6" style="text-align:center;">Satış kaydı bulunmuyor.</td></tr>
            <?php else: ?>
                <?php foreach ($satislar as $row): ?>
                    <tr>
                        <td>#<?= (int)$row['SatisID'] ?></td>
                        <td><?= e($row['EserBaslik']) ?></td>
                        <td><?= number_format((float)$row['SatisFiyati'], 2, ',', '.') ?> ₺</td>
                        <td><?= $row['SatisTarihi'] ? date('d.m.Y', strtotime($row['SatisTarihi'])) : '-' ?></td>
                        <td><?= e($row['SatisDurumu']) ?></td>
                        <td><?= e($row['MustAdSoyad']) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>

    </div>
</main>
<footer class="footer">
    <p class="copyright">@2025 Tüm Hakları Saklıdır</p>
    <div class="footer-right">
        <a href="#">Hakkımızda</a>
        <span class="question-mark">?</span>
        <i class="fab fa-instagram social-icon"></i>
        <i class="fab fa-twitter social-icon"></i>
        <i class="fab fa-youtube social-icon"></i>
        <i class="fab fa-facebook-f social-icon"></i>
    </div>
</footer>
</body>
</html>
