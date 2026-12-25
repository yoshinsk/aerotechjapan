<?php
/** tests/seo.php — 公開URL、言語切替、検索対象、サイトマップの整合性を確認します。 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
$root = __DIR__ . '/../httpdocs/app';
require_once $root . '/functions.php';
require_once $root . '/Seo.php';
require_once $root . '/CmsRepository.php';
$GLOBALS['aerotech_config'] = require $root . '/config.default.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

function expectSeo(bool $ok, string $test): void
{
    if (!$ok) {
        throw new LogicException($test);
    }
}

// 公開レイアウトに実際の表示パラメーターを渡し、生成したheadを検査します。
function siteHead(string $path, string $view, array $params): string
{
    $title = $params['title'] ?? '';
    $content = '';
    ob_start();
    require __DIR__ . '/../httpdocs/app/views/layouts/site.php';
    return explode('</head>', ob_get_clean())[0];
}

foreach (['ja', 'en'] as $lang) {
    $_SESSION['locale'] = $lang;
    $home = siteHead('/', 'home', ['title' => 'AERO TECH JAPAN']);
    expectSeo(str_contains($home, '<title>AERO TECH JAPAN</title>'), '社名の重複');
    $url = 'https://www.aero-tech.co.jp/' . ($lang === 'en' ? '?lang=en' : '');
    expectSeo(str_contains($home, 'rel="canonical" href="' . $url . '"'), '正規URL');
    expectSeo(substr_count($home, 'hreflang=') === 2, '言語別URL');
}
foreach (['contact_done', 'error', 'products'] as $view) {
    $head = siteHead('/products', $view, ['keyword' => 'test']);
    expectSeo(str_contains($head, 'noindex') && !str_contains($head, 'canonical'), $view);
}
$head = siteHead('/products/sample', 'product', ['title' => 'Example', 'product' => ['summary_en' => '<p>A &amp; "B"</p>']]);
expectSeo(str_contains($head, 'A &amp; &quot;B&quot;'), '説明文のエスケープ');

// 本番と切り離したインメモリDBで公開・非公開・旧URLの混在を再現します。
$db = new PDO('sqlite::memory:');
$db->exec("CREATE TABLE products(slug TEXT, status TEXT);
    INSERT INTO products VALUES ('sample','published'),('private','draft');
    CREATE TABLE categories(slug TEXT, is_active INTEGER);
    INSERT INTO categories VALUES ('series',1),('gt-wing-3d-gt-wing-edition-s-wing',1);
    CREATE TABLE news_posts(slug TEXT, is_active INTEGER);
    INSERT INTO news_posts VALUES ('private',0),('release',1);
    CREATE TABLE pages(slug TEXT, is_active INTEGER);
    INSERT INTO pages VALUES ('home',1),('about',1)");
$repo = new CmsRepository($db);
$path = '/sitemap.xml';
ob_start();
require $root . '/routes_public.php';
$map = ob_get_clean();
$doc = new DOMDocument();
expectSeo($doc->loadXML($map), 'XML形式');
$urls = [];
foreach ($doc->getElementsByTagName('loc') as $loc) {
    $urls[] = $loc->textContent;
}
expectSeo(count($urls) === 25 && count(array_unique($urls)) === 25, '重複・件数');
expectSeo(!preg_match('~private|/admin|/page/home|/category/gt-wing|/gt-wing/\?~', $map), '除外対象');
foreach (['/gt-wing/', '/products/sample?lang=en', '/category/series', '/news/release', '/page/about'] as $path) {
    expectSeo(in_array('https://www.aero-tech.co.jp' . $path, $urls, true), $path);
}
echo "SEO OK\n";
