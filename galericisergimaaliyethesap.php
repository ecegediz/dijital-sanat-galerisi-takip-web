<?php
session_start();
require 'config.php'; // $pdo bekleniyor (PDO)

if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

$galericiId = (int)($_SESSION['kullanici_id'] ?? 0);
if ($galericiId <= 0) { die("Geçersiz oturum."); }

/* ✅ doğru adımlar: yeni_sergi + yeni_sergi_tarih */
if (!isset($_SESSION['yeni_sergi'])) {
    header("Location: galericisergiekle.php");
    exit;
}
if (!isset($_SESSION['yeni_sergi_tarih'])) {
    header("Location: galericisergitarihplanlama.php");
    exit;
}

$step1 = $_SESSION['yeni_sergi'];
$step2 = $_SESSION['yeni_sergi_tarih'];

/* sergi bilgileri (session’dan) */
$sergiAdi  = trim($step1['SergiAdi'] ?? '');
$sergiciId = (int)($step1['SergiciID'] ?? 0);
$kapak     = $step1['KapakGorsel'] ?? null; // dosya adı/string

$baslangic = trim($step2['BaslangicTarihi'] ?? '');
$bitis     = trim($step2['BitisTarihi'] ?? '');

$eserSayisi = (int)($step1['EserSayisi'] ?? 0);

$mesaj = '';
$mesaj_tur = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'iptal') {
        unset($_SESSION['yeni_sergi'], $_SESSION['yeni_sergi_tarih'], $_SESSION['yeni_sergi_maliyet']);
        header("Location: galericisergiler.php");
        exit;
    }

    if ($action === 'geri') {
        header("Location: galericisergitarihplanlama.php");
        exit;
    }

    if ($action === 'onayla') {
        $galeriKirasi  = trim($_POST['GaleriKirasi'] ?? '');
        $eserBasiUcret = trim($_POST['EserBasiUcret'] ?? '');

        // zorunlu kontrol
        if ($sergiAdi === '' || $baslangic === '' || $bitis === '' || $sergiciId <= 0) {
            $mesaj = "Eksik adım verisi var. (Sergi Adı / Tarihler / Sergici boş)";
            $mesaj_tur = "error";
        } else {
            try {
                $stmt = $pdo->prepare("
                    INSERT INTO sergiler
                        (GalericiID, SergiAdi, BaslangicTarihi, BitisTarihi,KapakGorsel, SergiciID)
                    VALUES
                        (:gid, :ad, :bas, :bit, :kapak, :sid)
                ");

                $stmt->execute([
                    ':gid'    => $galericiId,
                    ':ad'     => $sergiAdi,
                    ':bas'    => $baslangic,
                    ':bit'    => $bitis,
                    ':kapak'  => ($kapak !== '' ? $kapak : null),
                    ':sid'    => $sergiciId
                ]);

                $yeniSergiId = (int)$pdo->lastInsertId();

                // maliyeti session’da tut (istersen sonra tabloda da saklarız)
                $_SESSION['yeni_sergi_maliyet'] = [
                    'GaleriKirasi'   => $galeriKirasi,
                    'EserBasiUcret'  => $eserBasiUcret,
                    'SergiID'        => $yeniSergiId
                ];

                // işlem bitti -> adımları temizle
                unset($_SESSION['yeni_sergi'], $_SESSION['yeni_sergi_tarih']);

                header("Location: galericisergiler.php?ok=1");
                exit;

            } catch (PDOException $ex) {
                $mesaj = "Kayıt sırasında hata: " . $ex->getMessage();
                $mesaj_tur = "error";
            }
        }
    }
}

/* süre hesapla */
$sureGun = '';
if ($baslangic && $bitis) {
    try{
        $d1 = new DateTime($baslangic);
        $d2 = new DateTime($bitis);
        $diff = $d1->diff($d2);
        $sureGun = (int)$diff->format('%a') + 1;
    }catch(Exception $e){ $sureGun=''; }
}
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Maliyet Hesaplama - ART FLOW</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

<style>
body{margin:0;font-family:Arial;background:#1a1a1a;color:#fff;}
.headerbar{background:#0f141a;border-bottom:3px solid #f2c24a;padding:10px 22px;display:flex;gap:18px;align-items:center;}
.logo-box{width:210px;height:62px;background:#5f7096;border:3px solid #2c8cff;display:flex;flex-direction:column;justify-content:center;align-items:center;}
.logo-box .t{font-weight:800;letter-spacing:2px;}
.logo-box .s{font-size:9px;opacity:.7;letter-spacing:1px;}
.nav-pill{flex:1;background:#f3f1ea;border:3px solid #f2c24a;border-radius:40px;padding:10px 22px;display:flex;justify-content:space-between;align-items:center;min-height:62px;}
.nav-pill a{text-decoration:none;color:#222;font-weight:700;font-size:14px;padding:6px 10px;border-radius:10px;}
.nav-pill a.active{color:#f2a300;}
.content{display:flex;justify-content:center;padding:26px 16px 90px;}
.panel{width:760px;background:#fff;border-radius:10px;padding:18px;}
.inner{background:#ebe4d5;border-radius:8px;padding:22px 26px 26px;color:#222;}
h2{margin:0 0 16px;text-align:center;letter-spacing:.6px;}
.section{font-weight:800;font-size:14px;margin:10px 0;}
.row{display:flex;gap:18px;justify-content:space-between;margin-bottom:16px;}
.row .item{display:flex;gap:8px;align-items:center;flex:1;font-weight:800;font-size:13px;}
.row input{width:120px;height:22px;border:1px solid #cfcfcf;padding:2px 6px;font-size:12px;}
.cost{width:420px;margin:0 auto;}
.cost .c{display:flex;justify-content:space-between;align-items:center;margin:12px 0;gap:12px;}
.cost label{width:170px;font-weight:800;font-size:13px;}
.cost input{width:210px;height:24px;border:1px solid #cfcfcf;padding:2px 8px;font-size:12px;}
.btns{display:flex;justify-content:center;gap:46px;margin-top:30px;}
.btn{border:none;border-radius:999px;padding:10px 42px;font-weight:900;background:#ded6c6;color:#222;cursor:pointer;}
.btn:hover{opacity:.9;}
.alert{margin:12px auto 0;width:760px;padding:10px 12px;border-radius:10px;font-size:14px;}
.alert-error{background:#ffd4d4;color:#7c1d1d;}
</style>
</head>
<body>

<div class="headerbar">
  <div class="logo-box">
    <div class="t">ART FLOW</div>
    <div class="s">DİJİTAL SANAT GALERİSİ</div>
  </div>
  <div class="nav-pill">
    <div>
      <a href="galericidashboard.php">Dashboard</a>
      <a href="galericisergiler.php" class="active">Sergiler</a>
      <a href="galericiraporlar.php">Raporlar</a>
      <a href="galericiprofilim.php">Profilim</a>
    </div>
    <div><a href="cikis.php">Çıkış Yap</a></div>
  </div>
</div>

<?php if($mesaj): ?>
  <div class="alert <?= $mesaj_tur==='error'?'alert-error':'' ?>"><?= e($mesaj) ?></div>
<?php endif; ?>

<div class="content">
  <div class="panel">
    <div class="inner">
      <h2>MAALİYET HESAPLAMA</h2>

      <div class="section">SERGİ ÖZET BİLGİLER</div>

      <div class="row">
        <div class="item">Sergi Adı: <input type="text" value="<?= e($sergiAdi) ?>" ></div>
        <div class="item">Süresi: <input type="text" value="<?= e($sureGun) ?>" ></div>
        <div class="item">Eser Sayısı: <input id="eserSayisi" type="text" value="<?= (int)$eserSayisi ?>" ></div>
      </div>

      <div class="section" style="text-align:center;margin-top:20px;">MAALİYET</div>

      <form method="post" id="costForm">
        <div class="cost">
          <div class="c">
            <label for="GaleriKirasi">Galeri Kirası:</label>
            <input type="text" id="GaleriKirasi" name="GaleriKirasi" placeholder="0">
          </div>

          <div class="c">
            <label for="EserBasiUcret">Eser Başı Ücret:</label>
            <input type="text" id="EserBasiUcret" name="EserBasiUcret" placeholder="0">
          </div>

          <div class="c">
            <label for="ToplamFiyat">Toplam Fiyat:</label>
            <input type="text" id="ToplamFiyat" name="ToplamFiyat" readonly>
          </div>
        </div>

        <div class="btns">
          <button class="btn" type="submit" name="action" value="geri">GERİ</button>
          <button class="btn" type="submit" name="action" value="iptal">İPTAL</button>
          <button class="btn" type="submit" name="action" value="onayla">ONAYLA</button>
        </div>
      </form>

    </div>
  </div>
</div>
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
<script>
(function(){
  const eserEl = document.getElementById('eserSayisi');
  const gk = document.getElementById('GaleriKirasi');
  const eb = document.getElementById('EserBasiUcret');
  const tf = document.getElementById('ToplamFiyat');

  function toNum(v){
    v = (v||'').toString().trim();
    // sayı dışı karakterleri temizle (₺, TL, harf vs)
    v = v.replace(/[^\d,.\-]/g,'').replace(/\s/g,'');
    if(!v) return 0;
    // 1.234,56 -> 1234.56
    v = v.replace(/\./g,'').replace(/,/g,'.');
    const n = parseFloat(v);
    return isNaN(n) ? 0 : n;
  }

  function formatTR(n){
    try { return n.toLocaleString('tr-TR',{minimumFractionDigits:2,maximumFractionDigits:2}); }
    catch(e){ return (Math.round(n*100)/100).toFixed(2); }
  }

  function calc(){
    const eser = toNum(eserEl.value);          // ✅ her seferinde oku
    const toplam = toNum(gk.value) + (eser * toNum(eb.value));
    tf.value = formatTR(toplam);
  }

  gk.addEventListener('input', calc);
  eb.addEventListener('input', calc);
  eserEl.addEventListener('input', calc);      // ✅ eser sayısı değişirse de hesapla
  calc();
})();
</script>


</body>
</html>
