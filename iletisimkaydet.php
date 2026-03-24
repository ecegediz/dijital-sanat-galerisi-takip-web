<?php
session_start();
require_once __DIR__ . '/config.php';

function e($s){ return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8'); }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

$adsoyad = trim($_POST['adsoyad'] ?? '');
$eposta  = trim($_POST['eposta'] ?? '');
$mesaj   = trim($_POST['mesaj'] ?? '');

if ($adsoyad === '' || $eposta === '' || $mesaj === '') {
    // istersen index.php'ye hata parametresiyle dön
    header("Location: index.php?hata=1");
    exit;
}

if (!filter_var($eposta, FILTER_VALIDATE_EMAIL)) {
    header("Location: index.php?hata=2");
    exit;
}

$stmt = $pdo->prepare("
    INSERT INTO iletisimmesajlari (AdSoyad, Eposta, Mesaj, KayitTarihi)
    VALUES (:ad, :eposta, :mesaj, NOW())
");
$stmt->execute([
    ':ad' => $adsoyad,
    ':eposta' => $eposta,
    ':mesaj' => $mesaj
]);

header("Location: index.php?ok=1");
exit;
