<?php
/**
 * httpdocs/app/views/layouts/site.php
 * 公開サイトの共通HTML、ヘッダー、ナビゲーション、フッターを描画します。
 */
require_once __DIR__ . '/../../Seo.php';
$brand = config_value('app.name');
$pageTitle = empty($title) || $title === $brand ? $brand : $title . ' | ' . $brand;
// エラー、送信完了、サイト内検索結果には検索用の別URLを作りません。
$indexable = !in_array($view, ['error', 'contact_done'], true)
    && !($view === 'products' && ($params['keyword'] ?? '') !== '');
$urls = Seo::urls($path === '/page/home' ? '/' : $path);
?>
<!doctype html>
<html lang="<?= e(current_locale()) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?></title>
    <?php if ($indexable): ?>
    <meta name="description" content="<?= e(Seo::description($view, $params)) ?>">
    <link rel="canonical" href="<?= e($urls[current_locale()]) ?>">
    <?php foreach ($urls as $language => $href): ?>
    <link rel="alternate" hreflang="<?= e($language) ?>" href="<?= e($href) ?>">
    <?php endforeach; ?>
    <?php else: ?>
    <meta name="robots" content="noindex">
    <?php endif; ?>
    <link rel="icon" href="<?= e(url('/favicon.ico')) ?>?v=20260709" sizes="any">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= e(asset_url('img/favicon-32x32.png')) ?>?v=20260709">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= e(asset_url('img/favicon-16x16.png')) ?>?v=20260709">
    <link rel="apple-touch-icon" href="<?= e(asset_url('img/apple-touch-icon.png')) ?>?v=20260709">
    <link rel="manifest" href="<?= e(url('/site.webmanifest')) ?>?v=20260709">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= e(asset_url('css/public.css')) ?>?v=20261027-site-directories">
</head>
<body class="site-body">
<header class="site-header navbar navbar-expand-lg">
    <div class="container-fluid site-header-inner">
        <a class="navbar-brand brand" href="<?= e(url('/')) ?>" aria-label="AERO TECH JAPAN">
            <img class="brand-logo" src="<?= e(asset_url('img/aerotech-company-title.png')) ?>" alt="AERO TECH JAPAN" width="1200" height="180">
        </a>
        <button class="navbar-toggler nav-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#siteNav" aria-controls="siteNav" aria-expanded="false" aria-label="<?= e(t('メニュー', 'Menu')) ?>">
            <span></span><span></span><span></span>
        </button>
        <nav id="siteNav" class="collapse navbar-collapse site-nav" data-nav>
            <div class="navbar-nav ms-lg-auto flex-lg-wrap text-nowrap row-gap-lg-1 justify-content-lg-end">
                <a class="nav-link" href="<?= e(url('/products')) ?>"><?= e(t('製品', 'Products')) ?></a>
                <a class="nav-link" href="<?= e(url('/gt-wing/')) ?>">GT-WING</a>
                <a class="nav-link" href="<?= e(url('/price-lists')) ?>"><?= e(t('価格表リスト', 'Price Lists')) ?></a>
                <a class="nav-link" href="<?= e(url('/site-map')) ?>"><?= e(t('車種別サイトマップ', 'Site Map')) ?></a>
                <a class="nav-link" href="<?= e(url('/distributors')) ?>"><?= e(t('販売代理店', 'Distributors')) ?></a>
                <a class="nav-link" href="<?= e(url('/news')) ?>"><?= e(t('ニュース', 'News')) ?></a>
                <a class="nav-link" href="<?= e(url('/page/about')) ?>"><?= e(t('会社情報', 'About')) ?></a>
                <a class="nav-link" href="<?= e(url('/contact')) ?>"><?= e(t('お問い合わせ', 'Contact')) ?></a>
                <a class="nav-link lang-link" href="?lang=<?= current_locale() === 'en' ? 'ja' : 'en' ?>"><?= current_locale() === 'en' ? 'JP' : 'EN' ?></a>
            </div>
        </nav>
    </div>
</header>

<main>
    <?= $content ?>
</main>

<footer class="site-footer">
    <div>
        <strong>AERO TECH JAPAN CO., LTD.</strong>
        <span><?= e(t('大阪府高槻市下田部町2丁目54番1号', '2-54-1 Shimotanabe-cho, Takatsuki, Osaka, Japan')) ?></span>
    </div>
    <nav>
        <a href="<?= e(url('/pages')) ?>"><?= e(t('サイトマップ', 'Sitemap')) ?></a>
        <a href="<?= e(url('/page/privacy')) ?>"><?= e(t('プライバシーポリシー', 'Privacy Policy')) ?></a>
        <a href="<?= e(url('/admin')) ?>">CMS</a>
    </nav>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= e(asset_url('js/site.js')) ?>?v=20261027-site-directories"></script>
</body>
</html>
