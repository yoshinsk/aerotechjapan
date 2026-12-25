<?php
/** httpdocs/app/GtWing.php — GT-WINGの初期データ、下書き、公開版を管理します。 */
declare(strict_types=1);

require_once __DIR__ . '/Seo.php';

final class GtWing
{
    // 状態ファイルと更新前の控えは公開ルートの外に置きます。
    private static function folder(): string
    {
        return defined('GT_LOCAL_DIR') ? GT_LOCAL_DIR : dirname(__DIR__) . '/storage/uploads/gt-wing';
    }

    // 初回は静的プレビューと同じデータを使い、保存後は編集内容を優先します。
    public static function read(): array
    {
        $path = self::folder() . '/state.json';
        if (is_file($path)) {
            return json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        }
        $seed = trim(file_get_contents(dirname(__DIR__) . '/public/gt-wing/lineup.js'));
        if (!preg_match('/window\.GT_WING_DATA\s*=\s*(\{.*\});?$/sD', $seed, $matches)) {
            throw new RuntimeException('GT-WINGの初期データを読み込めません。');
        }
        $data = json_decode($matches[1], true, 32, JSON_THROW_ON_ERROR);
        return ['revision'=>0, 'draft'=>$data, 'live'=>$data];
    }

    // ロック取得後に世代を照合し、別画面の変更を上書きしないようにします。
    public static function save(array $data, int $revision, bool $publish): array
    {
        self::validate($data);
        $dir = self::folder();
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new RuntimeException('保存先を作成できません。');
        }
        $lock = fopen("$dir/write.lock", 'c');
        if (!$lock || !flock($lock, LOCK_EX)) {
            throw new RuntimeException('保存先をロックできません。');
        }
        try {
            $state = self::read();
            if ($state['revision'] !== $revision) {
                throw new RuntimeException('別の画面で更新されました。再読み込みして確認してください。');
            }
            $backup = $dir . '/' . date('Ymd-His') . "-$revision-" . bin2hex(random_bytes(4)) . '.json';
            self::write($backup, $state);
            $state['revision']++;
            $state['draft'] = $data;
            if ($publish) {
                $state['live'] = $data;
            }
            $tmp = $dir . '/state.tmp';
            self::write($tmp, $state);
            if (!rename($tmp, "$dir/state.json")) {
                throw new RuntimeException('更新できませんでした。');
            }
            return $state;
        } finally {
            fclose($lock);
        }
    }

    // 保存内容を読み戻してから、呼び出し側で状態ファイルを置き換えます。
    private static function write(string $path, array $state): void
    {
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        if (file_put_contents($path, $json) !== strlen($json) || file_get_contents($path) !== $json) {
            throw new RuntimeException('保存データの照合に失敗しました。');
        }
    }

    // 画面で扱う文字列、公式サイトのリンク、保存済みの画像だけを受け付けます。
    private static function validate(array $data): void
    {
        $fields = [
            'hero'=>['image','alt','caption'],
            'series'=>['image','alt','title','description','label'],
            'vehicles'=>['id','maker','name','model','series','spec','keywords','url','extraLabel','extraUrl'],
            'gallery'=>['id','maker','name','caption','image','alt','url']
        ];
        foreach ($fields as $group=>$keys) {
            $items = $group === 'hero' ? [$data['hero'] ?? null] : ($data[$group] ?? null);
            if (!is_array($items) || !array_is_list($items) || ($group === 'series' && count($items)!==3)) {
                throw new InvalidArgumentException('データの形式が正しくありません。');
            }
            $ids = [];
            foreach ($items as $i=>$item) {
                $label = ['hero'=>'メイン写真','series'=>'製品紹介','vehicles'=>'車種','gallery'=>'装着写真'][$group] . ($i+1);
                foreach ($keys as $key) {
                    if (!is_string($item[$key] ?? null) || mb_strlen($item[$key]) > 2000) {
                        throw new InvalidArgumentException("$label の入力形式または文字数を確認してください。");
                    }
                }
                if (in_array($group, ['vehicles', 'gallery'], true)) {
                    if (!trim($item['id']) || isset($ids[$item['id']]) || !is_bool($item['visible'] ?? null)) {
                        throw new InvalidArgumentException("$label の識別子または表示設定が正しくありません。");
                    }
                    $ids[$item['id']] = true;
                    if (!trim($item['maker']) || !trim($item['name']) || !trim($item['url'])) {
                        throw new InvalidArgumentException("$label のメーカー・車種名・製品URLを入力してください。");
                    }
                }
                if ($group === 'vehicles' && !in_array($item['series'], ['3D', 'Edition-S', '3D / Edition-S'], true)) {
                    throw new InvalidArgumentException("$label のシリーズを選択してください。");
                }
                foreach (['url','extraUrl'] as $key) {
                    if (($item[$key] ?? '') !== '' && !preg_match('~^https://(?:www\.)?aero-tech\.co\.jp/[^\s]+$~iD', $item[$key])) {
                        throw new InvalidArgumentException("$label のURLは公式サイトの https:// から入力してください。");
                    }
                }
                if (isset($item['image'])) {
                    $file = $item['image'];
                    if (!preg_match('~^(?:images/[\w-]+|\.\./uploads/gt-wing/\d{4}/\d{2}/[a-z0-9-]+)\.(?:jpg|jpeg|png|webp)$~iD', $file)
                        || !is_file(dirname(__DIR__) . '/public/gt-wing/' . $file)) {
                        throw new InvalidArgumentException("$label の画像を選択してください。");
                    }
                }
            }
        }
    }

    // JavaScriptを使わない閲覧環境にも、公開車種の仕様と製品リンクを提供します。
    private static function productLinks(array $vehicles): string
    {
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<noscript><ul>';
        foreach ($vehicles as $car) {
            $html .= '<li>' . $escape($car['model'] . ' ' . $car['series'] . ' ' . $car['spec']);
            foreach (['url' => $car['name'], 'extraUrl' => $car['extraLabel'] ?: '別仕様'] as $key => $label) {
                if (preg_match('~^https://(?:www\.)?aero-tech\.co\.jp/[^\s]+$~iD', $car[$key])) {
                    $html .= ' <a href="' . $escape($car[$key]) . '">' . $escape($label) . '</a>';
                }
            }
            $html .= '</li>';
        }
        return $html . '</ul></noscript>';
    }

    // 下書きプレビューでも公開時と同じ表示条件を使い、非表示の項目はHTMLに埋め込みません。
    public static function page(bool $draft = false): void
    {
        header('Content-Type: text/html; charset=UTF-8');
        header('Cache-Control: no-store');
        $data = self::read()[$draft ? 'draft' : 'live'];
        foreach (['vehicles', 'gallery'] as $group) {
            $data[$group] = array_values(array_filter(
                $data[$group],
                static fn(array $item): bool => ($item['visible'] ?? false) === true
            ));
        }
        $html = file_get_contents(dirname(__DIR__) . '/public/gt-wing/index.html');
        // 公開版だけに正規URLを指定し、プレビューはHTTPとHTMLの両方で除外します。
        if ($draft || defined('GT_LOCAL_DIR')) {
            header('X-Robots-Tag: noindex, nofollow');
            $seo = '<meta name="robots" content="noindex,nofollow">';
        } else {
            $seo = '<link rel="canonical" href="' . Seo::urls(Seo::WING)['ja'] . '">';
        }
        $html = strtr($html, [
            '<!-- GT-WING:SEO -->' => $seo,
            '<!-- GT-WING:PRODUCTS -->' => self::productLinks($data['vehicles']),
        ]);
        $notice = $draft ? '下書きプレビュー' : '公開版';
        if (defined('GT_LOCAL_DIR')) {
            $notice = 'ローカル確認用　｜　' . $notice . '（本番には反映されません）';
        } elseif (!$draft) {
            $notice = '';
        }
        $html = preg_replace('~<div class="notice">.*?</div>~', $notice ? '<div class="notice">'.$notice.'</div>' : '', $html);
        if ($draft) {
            $html = str_replace('<head>', '<head><base href="'.e(url('/gt-wing/')).'">', $html);
            $html = str_replace('href="#', 'href="'.e(url('/admin/gt-wing/preview')).'#', $html);
        }
        echo str_replace('<script src="lineup.js"></script>', '<script>window.GT_WING_DATA=' .
            json_encode($data, JSON_HEX_TAG | JSON_THROW_ON_ERROR) . ';</script>', $html);
    }
}
