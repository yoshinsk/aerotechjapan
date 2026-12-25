<?php
/** tests/gt-wing.php — 一時領域で初期データと下書き・公開の分離を検証します。 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../httpdocs/app/functions.php';
require_once __DIR__ . '/../httpdocs/app/GtWing.php';

// 実際の保存先を使用しないよう、テストごとに空のディレクトリを用意します。
define('GT_LOCAL_DIR', sys_get_temp_dir() . '/gt-wing-' . bin2hex(random_bytes(8)));
$_SERVER['SCRIPT_NAME'] = '/index.php';

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new LogicException($message);
    }
}

// ブラウザーに渡すJSONを含むHTML全体を調べます。
function renderedWing(bool $draft): string
{
    ob_start();
    GtWing::page($draft);
    return ob_get_clean();
}

try {
    $initial = GtWing::read();
    $data = $initial['live'];
    check($initial['revision'] === 0 && $data === $initial['draft'], '初期状態');
    check(count($data['vehicles']) === 15 && count($data['gallery']) === 15, '初期件数');
    $vehicles = array_column($data['vehicles'], null, 'id');
    foreach ($data['gallery'] as $photo) {
        $car = $vehicles['v' . substr($photo['id'], 1)];
        check($car['url'] === $photo['url'], $photo['id'] . ' のリンク');
        check(str_contains($photo['caption'], $car['spec']), $photo['id'] . ' の掲載仕様');
    }
    check(str_contains($vehicles['v11']['spec'], '1550・1680mm'), 'FD3Sの幅');

    // 一覧と写真を個別に非表示にし、公開前後のHTMLに残らないことを確認します。
    $data['vehicles'][0]['name'] = 'hidden-vehicle';
    $data['vehicles'][0]['visible'] = false;
    $data['gallery'][1]['name'] = 'hidden-photo';
    $data['gallery'][1]['visible'] = false;
    $data['hero']['caption'] = 'draft-only</script>';
    $saved = GtWing::save($data, 0, false);
    check($saved['live'] === $initial['live'] && !str_contains(renderedWing(false), 'draft-only'), '下書き分離');
    $preview = renderedWing(true);
    check(str_contains($preview, 'noindex,nofollow') && !str_contains($preview, 'rel="canonical"'), '下書きの検索除外');
    check(str_contains($preview, '<base href="/gt-wing/">') && str_contains($preview, '/admin/gt-wing/preview#gallery'), 'プレビュー内リンク');
    check(str_contains($preview, 'draft-only\u003C') && !str_contains($preview, 'hidden-'), 'プレビューの出力');

    // 古い世代や不正な入力を拒否し、保存済みの内容を維持します。
    try {
        GtWing::save($data, 0, true);
        throw new LogicException('競合を検出できませんでした。');
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), '別の画面'), '競合以外のエラー');
    }
    foreach (['url' => 'https://example.org/', 'id' => 'v02', 'series' => 'unknown', 'visible' => 'false'] as $key => $value) {
        $invalid = $data;
        $invalid['vehicles'][0][$key] = $value;
        try {
            GtWing::save($invalid, 1, true);
            throw new LogicException("不正な入力を受理しました。$key");
        } catch (InvalidArgumentException $e) {
            check(GtWing::read() === $saved, '不正入力後の状態');
        }
    }
    GtWing::save($data, 1, true);
    $html = renderedWing(false);
    check(str_contains($html, 'noindex,nofollow') && str_contains($html, '<noscript>'), 'ローカル表示の検索除外と製品リンク');
    check(str_contains($html, 'draft-only') && !str_contains($html, 'hidden-'), '公開後の表示');
    check(count(glob(GT_LOCAL_DIR . '/*.json')) === 3, '更新前の控え');
    echo "GT-WING OK\n";
} finally {
    foreach (glob(GT_LOCAL_DIR . '/*') as $path) {
        unlink($path);
    }
    if (is_dir(GT_LOCAL_DIR)) {
        rmdir(GT_LOCAL_DIR);
    }
}
