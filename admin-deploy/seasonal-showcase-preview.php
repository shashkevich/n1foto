<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth.php';
adminRequireLogin();
require __DIR__ . '/includes/pages.php';
header('X-Frame-Options: SAMEORIGIN');
header("Content-Security-Policy: frame-ancestors 'self'");
// Rendering the iframe must not hold the session lock while the editor saves a draft.
session_write_close();
$publicSiteUrl = adminPublicSiteUrl('/');
if ($isHttps && strpos($publicSiteUrl, 'http://n1foto-test/') === 0) {
    $publicSiteUrl = 'https://' . substr($publicSiteUrl, strlen('http://'));
}
$publicAssetBase = rtrim($publicSiteUrl, '/');
$assetVersion = '20261211-3';
$scriptVersion = '20261215-1';
?>
<!doctype html>
<html lang="ru">
<head>
  <meta charset="utf-8">
  <meta name="robots" content="noindex, nofollow, noarchive">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Предпросмотр сезонной витрины</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Geologica:wght@300;400;500;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= adminEscape($publicAssetBase . '/css/seasonal-showcase.css') ?>?v=<?= $assetVersion ?>">
  <style>
    html { background: transparent; }
    body { display: flow-root; margin: 0; background: transparent; font-family: "Geologica", sans-serif; }
    .seasonal-preview-placeholder { max-width: 500px; margin: 24px auto; padding: 18px; color: #62536e; font-size: 13px; line-height: 1.6; text-align: center; }
    .seasonal-preview-placeholder[hidden] { display: none; }
  </style>
  <script src="<?= adminEscape($publicAssetBase . '/js/seasonal-showcase.js') ?>?v=<?= $scriptVersion ?>" defer></script>
  <script src="/assets/seasonal-showcase-preview.js?v=<?= $assetVersion ?>" defer></script>
</head>
<body data-seasonal-asset-base="<?= adminEscape($publicSiteUrl) ?>">
  <section id="seasonal-showcase" class="seasonal-showcase" data-seasonal-preview aria-labelledby="seasonal-showcase-title" hidden></section>
  <p class="seasonal-preview-placeholder" data-seasonal-preview-placeholder role="status">Предпросмотр появится после загрузки настроек редактора.</p>
</body>
</html>
