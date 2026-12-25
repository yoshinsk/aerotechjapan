<?php
/**
 * httpdocs/app/routes_public.php
 * 公開サイト側のURLを解決し、必要なデータをビューへ渡します。
 */

declare(strict_types=1);

require_once __DIR__ . '/Seo.php';

// 公開内容の変更を次の取得から反映します。
if ($path === '/sitemap.xml') {
    $xml = Seo::sitemap($repo->sitemapEntries());
    header('Content-Type: application/xml; charset=UTF-8');
    echo $xml;
    return;
}

// 旧カテゴリへのリンクは、特集ページの正規URLに恒久転送します。
if ($path === Seo::OLD_WING) {
    header('Location: ' . url(Seo::WING), true, 301);
    exit;
}

if (!function_exists('public_calendar_start_month')) {
    function public_calendar_start_month(): DateTimeImmutable
    {
        $requestedMonth = trim((string)($_GET['calendar_month'] ?? date('Y-m')));
        if (!preg_match('/^\d{4}-\d{2}$/', $requestedMonth)) {
            $requestedMonth = date('Y-m');
        }
        [$year, $month] = array_map('intval', explode('-', $requestedMonth));
        if (!checkdate($month, 1, $year)) {
            $requestedMonth = date('Y-m');
        }

        try {
            return (new DateTimeImmutable($requestedMonth . '-01'))->modify('first day of this month');
        } catch (Throwable) {
            return new DateTimeImmutable('first day of this month');
        }
    }
}

if ($path === '/favicon.ico') {
    $faviconPath = PUBLIC_ROOT . '/favicon.ico';
    if (is_file($faviconPath)) {
        header_remove('Content-Type');
        header('Content-Type: image/x-icon');
        header('Content-Length: ' . filesize($faviconPath));
        readfile($faviconPath);
    }
    return;
}

if ($path === '/') {
    $calendar = new BusinessCalendar($repo);
    $calendarStart = public_calendar_start_month();
    render('home', [
        'repo' => $repo,
        'home' => $repo->page('home'),
        'categories' => $repo->categories(),
        'featuredProducts' => $repo->products(['featured' => true], 8),
        'latestProducts' => $repo->products([], 8),
        'newsPosts' => $repo->news(5),
        'businessCalendarMonth' => $calendar->months(1, $calendarStart)[0] ?? null,
        'businessStatusLabels' => BusinessCalendar::statusLabels(),
        'title' => config_value('app.name'),
    ]);
    return;
}

$legacyPageMap = [
    '/index.html' => '/',
    '/index.php' => '/',
    '/f-main.html' => '/',
    '/about.html' => '/page/about',
    '/privacy.html' => '/page/privacy',
    '/news-window.html' => '/news',
    '/Afmail-order.html' => '/contact',
    '/newAfmail-order.html' => '/contact',
    '/postmail.cgi' => '/contact',
    '/event/event.html' => '/page/events',
    '/magazine.html' => '/page/magazine',
    '/link.html' => '/page/links',
    '/distributor-oversea.html' => '/distributors',
];
if (isset($legacyPageMap[$path])) {
    redirect_to($legacyPageMap[$path]);
}

$legacyCategoryMap = [
    '/aero-parts/aero-parts-01.html' => '/category/rando',
    '/aero-parts/aero-parts-06.html' => '/category/rando-black-edition',
    '/aero-parts/aero-parts-08.html' => '/category/direct',
    '/aero-parts/aero-parts-07.html' => '/category/avant',
    '/aero-parts/aero-parts-02.html' => '/category/rando-style',
    '/aero-parts/aero-parts-03.html' => '/category/rando-sports',
    '/aero-parts/aero-parts-04.html' => '/category/rando-ryu-sports',
    '/aero-parts/aero-parts-05.html' => '/category/rando-ryu-lux',
];
if (isset($legacyCategoryMap[$path])) {
    redirect_to($legacyCategoryMap[$path]);
}

if ($path === '/pages') {
    render('pages_index', [
        'pages' => $repo->pages(true),
        'title' => t('サイトマップ', 'Sitemap'),
    ]);
    return;
}

if ($path === '/distributors') {
    render('distributors', [
        'entries' => $repo->siteDirectoryEntries('distributor'),
        'title' => t('販売代理店', 'Distributors'),
    ]);
    return;
}

if ($path === '/site-map') {
    render('site_map', [
        'entries' => $repo->siteDirectoryEntries('sitemap'),
        'title' => t('サイトマップ', 'Site Map'),
    ]);
    return;
}

if (preg_match('#^/garage-file/([^/]+)\.html$#', $path, $matches)) {
    redirect_to('/products/' . $matches[1]);
}

if ($path === '/products') {
    render('products', [
        'repo' => $repo,
        'categories' => $repo->categories(),
        'products' => $repo->products(['keyword' => $_GET['q'] ?? '']),
        'keyword' => trim((string)($_GET['q'] ?? '')),
        'title' => t('製品一覧', 'Products'),
    ]);
    return;
}

if ($path === '/price-lists') {
    render('price_lists', [
        'priceLists' => $repo->priceLists(),
        'title' => t('価格表リスト', 'Price Lists'),
    ]);
    return;
}

if (preg_match('#^/category/([^/]+)$#', $path, $matches)) {
    $category = $repo->categoryBySlug($matches[1]);
    if (!$category) {
        http_response_code(404);
        render('error', ['message' => 'カテゴリが見つかりません。']);
        return;
    }
    render('products', [
        'repo' => $repo,
        'categories' => $repo->categories(),
        'category' => $category,
        'products' => $repo->products(['category_id' => (int)$category['id']]),
        'keyword' => '',
        'title' => localized($category, 'name'),
    ]);
    return;
}

if (preg_match('#^/products/([^/]+)$#', $path, $matches)) {
    $product = $repo->productBySlug($matches[1]);
    if (!$product) {
        http_response_code(404);
        render('error', ['message' => '商品が見つかりません。']);
        return;
    }
    render('product', [
        'repo' => $repo,
        'product' => $product,
        'images' => $repo->productImages((int)$product['id']),
        'specs' => $repo->productSpecs((int)$product['id']),
        'title' => localized($product, 'name'),
    ]);
    return;
}

if ($path === '/news') {
    render('news', [
        'posts' => $repo->news(),
        'title' => t('ニュース', 'News'),
    ]);
    return;
}

if (preg_match('#^/news/([^/]+)$#', $path, $matches)) {
    $post = $repo->newsBySlug($matches[1]);
    if (!$post) {
        http_response_code(404);
        render('error', ['message' => 'ニュースが見つかりません。']);
        return;
    }
    render('news_detail', ['post' => $post, 'title' => localized($post, 'title')]);
    return;
}

if ($path === '/contact/challenge') {
    require_once APP_ROOT . '/ContactAltcha.php';
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: private, no-store');
    echo ContactAltcha::issue();
    return;
}

if ($path === '/contact') {
    $product = null;
    $productId = (int)($_GET['product_id'] ?? $_POST['product_id'] ?? 0);
    if ($productId > 0) {
        $product = $repo->productById($productId);
    }

    if (is_post()) {
        verify_csrf();
        $honeypot = (string)($_POST[config_value('security.honeypot_field')] ?? '');
        $startedAt = (int)($_POST['form_started_at'] ?? 0);
        if ($honeypot !== '') {
            render('contact_done', ['title' => t('送信完了', 'Sent')]);
            return;
        }

        $inquiry = [
            'product_id' => $product ? (int)$product['id'] : null,
            'locale' => current_locale(),
            'name' => trim((string)($_POST['name'] ?? '')),
            'email' => trim((string)($_POST['email'] ?? '')),
            'phone' => trim((string)($_POST['phone'] ?? '')),
            'company' => trim((string)($_POST['company'] ?? '')),
            'country' => trim((string)($_POST['country'] ?? '')),
            'message' => trim((string)($_POST['message'] ?? '')),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
        ];

        // 認証が完了するまで履歴の保存とメール送信を行いません。
        require_once APP_ROOT . '/ContactAltcha.php';
        $error = null;
        if ($inquiry['name'] === '' || !filter_var($inquiry['email'], FILTER_VALIDATE_EMAIL) || $inquiry['message'] === '') {
            $error = t('必須項目を確認してください。', 'Please check the required fields.');
        } elseif ($startedAt <= 0 || time() - $startedAt < (int)config_value('security.minimum_form_seconds', 3)) {
            $error = t('送信が早すぎます。数秒待ってからもう一度送信してください。', 'Please wait a few seconds and try again.');
        } elseif (!ContactAltcha::verify($_POST['altcha'] ?? null)) {
            $error = t('認証に失敗しました。もう一度認証してから送信してください。', 'Verification failed. Please verify again and resend your message.');
        }
        $status = 422;
        if ($error === null) {
            try {
                $retryAfter = $repo->saveInquiryWithRateLimit($inquiry);
                if ($retryAfter > 0) {
                    $status = 429;
                    header('Retry-After: ' . $retryAfter);
                    $error = sprintf(t(
                        '同じIPアドレスから送信できるのは10分間に3件までです。%d秒後にもう一度送信してください。',
                        'You can send up to 3 inquiries per IP address in 10 minutes. Please try again in %d seconds.'
                    ), $retryAfter);
                }
            } catch (RuntimeException $e) {
                // 保存できなかった場合は入力内容を残し、メールも送信しません。
                error_log('Contact submission failed: ' . get_class($e) . ' ' . $e->getCode());
                $status = 503;
                $error = t('現在、お問い合わせを受け付けられません。しばらくしてからもう一度送信してください。', 'Unable to accept your inquiry. Please try again later.');
            }
        }
        if ($error !== null) {
            http_response_code($status);
            render('contact', [
                'product' => $product,
                'input' => $inquiry,
                'error' => $error,
                'title' => t('お問い合わせ', 'Contact'),
            ]);
            return;
        }

        (new Mailer())->sendInquiry($inquiry, $product);
        render('contact_done', ['title' => t('送信完了', 'Sent')]);
        return;
    }

    render('contact', [
        'product' => $product,
        'input' => [],
        'error' => null,
        'title' => t('お問い合わせ', 'Contact'),
    ]);
    return;
}

if (preg_match('#^/page/([^/]+)$#', $path, $matches)) {
    $page = $repo->page($matches[1]);
    if (!$page) {
        http_response_code(404);
        render('error', ['message' => 'ページが見つかりません。']);
        return;
    }
    $params = ['page' => $page, 'title' => localized($page, 'title')];
    if ($matches[1] === 'about') {
        $calendar = new BusinessCalendar($repo);
        $params['businessCalendarMonths'] = $calendar->months(2, public_calendar_start_month());
        $params['businessStatusLabels'] = BusinessCalendar::statusLabels();
    }
    render('page', $params);
    return;
}

http_response_code(404);
render('error', ['message' => 'ページが見つかりません。']);
