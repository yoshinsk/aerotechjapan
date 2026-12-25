<?php
/** httpdocs/app/Seo.php — 公開ページの正規URL、説明文、XMLサイトマップを生成します。 */
declare(strict_types=1);

final class Seo
{
    public const WING = '/gt-wing/';
    public const OLD_WING = '/category/gt-wing-3d-gt-wing-edition-s-wing';
    private const ORIGIN = 'https://www.aero-tech.co.jp';

    // 言語以外のクエリやセッション情報は正規URLに含めません。特集は日本語のみです。
    public static function urls(string $path): array
    {
        $url = self::ORIGIN . $path;
        return $path === self::WING ? ['ja' => $url] : ['ja' => $url, 'en' => $url . '?lang=en'];
    }

    // 製品や記事では公開本文を優先し、未入力ならページ名を使います。
    public static function description(string $view, array $params): string
    {
        $name = $params['title'] ?? config_value('app.name');
        $body = match ($view) {
            'product' => localized($params['product'], 'summary'),
            'news_detail' => localized($params['post'], 'body'),
            'page' => localized($params['page'], 'body'),
            'products' => localized($params['category'] ?? [], 'description'),
            default => '',
        };
        $text = html_entity_decode(excerpt($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (trim($text) !== '') {
            return excerpt($name . ' — ' . $text, 160);
        }
        return match ($view) {
            'home' => t('エアロテックジャパン公式サイト。車種別のエアロパーツ、ボディキット、GT-WINGの製品情報や販売代理店をご案内します。',
                'Explore aero parts, body kits and GT wings by vehicle, and find AERO TECH JAPAN distributors.'),
            'products', 'product' => t($name . 'の製品情報、仕様、装着写真をご覧いただけます。', 'Explore ' . $name . ' specifications and installation photos.'),
            'price_lists' => t('ブランド別の製品価格表をPDFでご覧いただけます。', 'View PDF price lists by brand.'),
            'site_map' => t('メーカーと車種からエアロパーツの製品ページを探せます。', 'Find aero parts by vehicle make and model.'),
            'distributors' => t('エアロテックジャパンの販売代理店をご案内します。', 'Find AERO TECH JAPAN distributors.'),
            'news' => t('エアロテックジャパンからのお知らせを掲載しています。', 'Read the latest news from AERO TECH JAPAN.'),
            'contact' => t('製品の仕様や適合車種についてエアロテックジャパンにお問い合わせいただけます。', 'Contact AERO TECH JAPAN about specifications and vehicle fitment.'),
            default => $name . ' | ' . config_value('app.name'),
        };
    }

    // 一覧と公開中の詳細ページをまとめ、転送元とトップページの別名は除外します。
    public static function sitemap(array $records): string
    {
        $paths = ['/', self::WING, '/products', '/price-lists', '/site-map', '/distributors', '/news', '/pages', '/contact'];
        foreach ($records as $row) {
            $slug = trim($row['slug']);
            if ($slug === '' || strpbrk($slug, '/?#') !== false || in_array($slug, ['.', '..'], true)) {
                continue;
            }
            $path = '/' . $row['section'] . '/' . rawurlencode($slug);
            if (!in_array($path, [self::OLD_WING, '/page/home'], true)) {
                $paths[] = $path;
            }
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (array_unique($paths) as $path) {
            foreach (self::urls($path) as $url) {
                $xml .= '<url><loc>' . htmlspecialchars($url, ENT_XML1, 'UTF-8') . "</loc></url>\n";
            }
        }
        return $xml . '</urlset>';
    }
}
