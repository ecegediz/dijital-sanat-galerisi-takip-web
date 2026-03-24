<?php
session_start();
require 'config.php';

/* ---- SADECE GALERİCİ ---- */
if (!isset($_SESSION['kullanici_rol']) || $_SESSION['kullanici_rol'] !== 'galerici') {
    header("Location: giris.php");
    exit;
}

function e($str){ return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8'); }

/* ---- 1. aşama yoksa geri yolla ---- */
if (!isset($_SESSION['yeni_sergi'])) {
    header("Location: galericisergiekle.php");
    exit;
}

/* ---- İPTAL (GET ile) ---- */
if (isset($_GET['action']) && $_GET['action'] === 'iptal') {
    unset($_SESSION['yeni_sergi'], $_SESSION['yeni_sergi_tarih'], $_SESSION['yeni_sergi_maliyet']);
    header("Location: galericisergiler.php");
    exit;
}

/* ---- Varsayılan değerler ---- */
$baslangic = $_SESSION['yeni_sergi_tarih']['BaslangicTarihi'] ?? '';
$bitis     = $_SESSION['yeni_sergi_tarih']['BitisTarihi'] ?? '';

$mesaj = '';
$mesaj_tur = '';

/* ---- Form işle (İLERİ) ---- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $baslangic = trim($_POST['BaslangicTarihi'] ?? '');
    $bitis     = trim($_POST['BitisTarihi'] ?? '');

    if ($baslangic === '' || $bitis === '') {
        $mesaj = "Lütfen başlangıç ve bitiş tarihlerini seçin.";
        $mesaj_tur = "error";
    } elseif ($baslangic > $bitis) {
        $mesaj = "Başlangıç tarihi, bitiş tarihinden büyük olamaz.";
        $mesaj_tur = "error";
    } else {
        $_SESSION['yeni_sergi_tarih'] = [
            'BaslangicTarihi' => $baslangic,
            'BitisTarihi'     => $bitis
        ];
        header("Location: galericisergimaaliyethesap.php");
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sergi Tarihi Planı - ART FLOW</title>

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">

    <style>
        :root{
            --nav-pill:#f3f1ea;
            --nav-border:#f2c24a;
            --logo-box:#5f7096;
            --panel:#ebe4d5;
            --footer:#5f6f8a;
            --text-dark:#1a1a1a;
        }

        *{ box-sizing:border-box; }
        body{
            margin:0;
            font-family: Arial, sans-serif;
            background: var(--bg-dark);
            color:#fff;
            min-height:100vh;
        }

        .top-caption{
            padding:18px 28px 0;
            font-size:12px;
            opacity:.65;
            letter-spacing:.5px;
        }

        .headerbar{
            width:100%;
            background: var(--header-dark);
            border-bottom: 3px solid var(--nav-border);
            padding: 10px 22px;
            display:flex;
            align-items:center;
            gap:18px;
        }

        .logo-box{
            width: 210px;
            height: 62px;
            background: var(--logo-box);
            border: 3px solid #2c8cff;
            display:flex;
            align-items:center;
            justify-content:center;
            flex-direction:column;
        }
        .logo-box .logo-title{
            font-weight:800;
            font-size:18px;
            letter-spacing:2px;
            line-height:1.1;
        }
        .logo-box .logo-sub{
            font-size:9px;
            opacity:.7;
            margin-top:2px;
            letter-spacing:1px;
        }

        .nav-pill{
            flex:1;
            background: var(--nav-pill);
            border: 3px solid var(--nav-border);
            border-radius: 40px;
            padding: 10px 22px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            gap:14px;
            min-height:62px;
        }

        .nav-left{
            display:flex;
            gap:26px;
            align-items:center;
            flex-wrap:wrap;
        }

        .nav-pill a{
            text-decoration:none;
            color:#222;
            font-weight:600;
            font-size:14px;
            padding:6px 10px;
            border-radius:10px;
        }

        .nav-pill a.active{ color:#f2a300; }

        .nav-right a.logout{
            color:#222;
            font-weight:700;
            padding:8px 14px;
            border-radius:18px;
        }

        .content{
            width:100%;
            display:flex;
            justify-content:center;
            padding: 26px 16px 90px;
        }

        .panel{
            width: 760px;
            background: #fff;
            border-radius: 10px;
            padding: 22px 18px;
        }

        .panel-inner{
            background: var(--panel);
            border-radius: 28px;
            padding: 28px 34px 36px;
            min-height: 410px;
            position:relative;
        }

        .panel-title{
            text-align:center;
            font-size:20px;
            font-weight:800;
            color: var(--text-dark);
            letter-spacing:.6px;
            margin: 4px 0 22px;
        }

        .dates-wrap{
            display:flex;
            justify-content:space-between;
            gap:28px;
            align-items:flex-start;
            margin-top: 10px;
        }

        .left-dates{
            width: 46%;
            padding-left: 26px;
            padding-top: 40px;
        }

        .date-row{
            display:flex;
            align-items:center;
            gap:14px;
            margin: 26px 0;
        }

        .date-row label{
            width: 150px;
            color:#222;
            font-weight:700;
            font-size:15px;
        }

        .date-row input[type="date"]{
            width: 165px;
            padding: 10px 10px;
            border: none;
            border-bottom: 2px solid #bdbdbd;
            background: transparent;
            outline:none;
            font-size:14px;
            color:#333;
        }
        .date-row input[type="date"]:focus{
            border-bottom-color:#7b5cff;
        }

        .calendar-mock{
            width: 285px;
            background:#fff;
            border-radius:6px;
            box-shadow:0 8px 18px rgba(0,0,0,.12);
            padding: 12px 12px 14px;
        }

        .cal-top{
            border-bottom:1px solid #eee;
            padding-bottom:8px;
            margin-bottom:10px;
            color:#444;
            font-size:12px;
            text-align:left;
        }
        .cal-top b{ display:block; color:#7b5cff; font-size:11px; margin-bottom:2px; }

        .cal-month{
            display:flex;
            justify-content:space-between;
            align-items:center;
            font-weight:700;
            color:#333;
            margin-bottom:10px;
        }

        .cal-grid{
            display:grid;
            grid-template-columns: repeat(7, 1fr);
            gap:6px;
            font-size:12px;
            color:#333;
            text-align:center;
            align-items:center;
        }

        .cal-grid .dn{ font-weight:700; color:#666; font-size:11px; }
        .cal-grid .off{ color:#b7b7b7; }
        .cal-grid .sel{
            background:#7b5cff;
            color:#fff;
            border-radius: 999px;
            padding:6px 0;
        }

        .btn-row{
            position:absolute;
            left:0;
            right:0;
            bottom: 18px;
            display:flex;
            justify-content:center;
            gap: 46px;
        }

        .btn{
            display:inline-flex;
            align-items:center;
            justify-content:center;
            text-decoration:none;
            border:none;
            border-radius: 999px;
            padding: 10px 42px;
            font-weight:800;
            cursor:pointer;
            background:#ded6c6;
            color:#222;
        }
        .btn:hover{ opacity:.9; }

        .alert{
            margin: 0 auto 12px;
            width: 740px;
            padding: 10px 12px;
            border-radius: 10px;
            font-size: 14px;
        }
        .alert-error{ background:#ffd4d4; color:#7c1d1d; }

        .footer{
            position: fixed;
            left:0;
            right:0;
            bottom:0;
            background: var(--footer);
            color:#fff;
            height: 48px;
            display:flex;
            align-items:center;
            justify-content:space-between;
            padding: 0 22px;
            font-size: 13px;
        }

        .footer-center{
            display:flex;
            align-items:center;
            gap:14px;
        }

        .qmark{
            width: 22px;
            height: 22px;
            border-radius: 50%;
            border: 2px solid #111;
            display:flex;
            align-items:center;
            justify-content:center;
            color:#111;
            background:#7f8faa;
            font-weight:900;
        }

        .footer-right{
            display:flex;
            gap:10px;
            align-items:center;
        }
        .footer-right i{ color:#111; }

        @media (max-width: 880px){
            .logo-box{ display:none; }
            .nav-pill{ border-radius:18px; }
            .panel{ width:100%; }
            .panel-inner{ padding: 22px 18px 90px; }
            .dates-wrap{ flex-direction:column; align-items:center; }
            .left-dates{ width:100%; padding-left:0; padding-top:0; }
            .calendar-mock{ width:100%; max-width:320px; }
            .alert{ width: calc(100% - 32px); }
        }
    </style>
</head>
<body>

<div class="top-caption">SERGİ TARİHİ</div>

<div class="headerbar">
    <div class="logo-box">
        <div class="logo-title">ART FLOW</div>
        <div class="logo-sub">DİJİTAL SANAT GALERİSİ</div>
    </div>

    <div class="nav-pill">
        <div class="nav-left">
            <a href="galericidashboard.php">Dashboard</a>
            <a href="galericisergicitanimlama.php">Sergici Tanımlama</a>
            <a href="galericimusteribilgileri.php">Müşteri Bilgileri</a>
            <a class="active" href="galericisergiler.php">Sergiler</a>
            <a href="galericiraporlar.php">Raporlar</a>
            <a href="galericiprofilim.php">Profilim</a>
        </div>
        <div class="nav-right">
            <a class="logout" href="cikis.php">Çıkış Yap</a>
        </div>
    </div>
</div>

<?php if ($mesaj): ?>
  <div class="alert alert-error"><?= e($mesaj) ?></div>
<?php endif; ?>

<div class="content">
    <div class="panel">
        <div class="panel-inner">

            <div class="panel-title">SERGİ TARİHİ PLANI</div>

            <form method="post">
                <div class="dates-wrap">

                    <div class="left-dates">
                        <div class="date-row">
                            <label for="BaslangicTarihi">Başlangıç Tarihi :</label>
                            <input type="date" id="BaslangicTarihi" name="BaslangicTarihi" value="<?= e($baslangic) ?>">
                        </div>

                        <div class="date-row">
                            <label for="BitisTarihi">Bitiş Tarihi :</label>
                            <input type="date" id="BitisTarihi" name="BitisTarihi" value="<?= e($bitis) ?>">
                        </div>
                    </div>

                    <div class="calendar-mock">
                        <div class="cal-top">
                            <b>Date</b>
                            Oct 12, 2018
                        </div>
                        <div class="cal-month">
                            <span>October 2021</span>
                            <span class="arrows"><span>&lt;</span><span>&gt;</span></span>
                        </div>

                        <div class="cal-grid">
                            <div class="dn">M</div><div class="dn">T</div><div class="dn">W</div><div class="dn">T</div><div class="dn">F</div><div class="dn">S</div><div class="dn">S</div>
                            <div class="off"></div><div class="off"></div><div class="off"></div><div class="off"></div><div class="off"></div><div class="off">1</div><div class="off">2</div>
                            <div>3</div><div>4</div><div>5</div><div>6</div><div>7</div><div>8</div><div>9</div>
                            <div>10</div><div>11</div><div>12</div><div>13</div><div>14</div><div>15</div><div>16</div>
                            <div class="sel">17</div><div>18</div><div>19</div><div>20</div><div>21</div><div>22</div><div>23</div>
                            <div>24</div><div>25</div><div>26</div><div>27</div><div>28</div><div>29</div><div>30</div>
                        </div>
                    </div>

                </div>

                <div class="btn-row">
                    <a class="btn" href="galericisergiekle.php">GERİ</a>
                    <a class="btn" href="?action=iptal" onclick="return confirm('İptal edilsin mi?')">İPTAL</a>
                    <button class="btn" type="submit">İLERİ</button>
                </div>
            </form>

        </div>
    </div>
</div>

<div class="footer">
    <div>@2025 Tüm Hakları Saklıdır</div>

    <div class="footer-center">
        <div>Hakkımızda</div>
        <div class="qmark">?</div>
    </div>

    <div class="footer-right">
        <i class="fa-brands fa-x-twitter"></i>
        <i class="fa-brands fa-instagram ig"></i>
        <i class="fa-brands fa-facebook-f fb"></i>
        <i class="fa-brands fa-youtube yt"></i>
    </div>
</div>

</body>
</html>
