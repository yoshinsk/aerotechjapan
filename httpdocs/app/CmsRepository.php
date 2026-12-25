<?php
/**
 * httpdocs/app/CmsRepository.php
 * 商品、カテゴリ、ニュース、固定ページ、問い合わせのDB操作を集約します。
 */

declare(strict_types=1);

final class CmsRepository
{
    private static bool $siteDirectoryStorageReady = false;

    public function __construct(private PDO $pdo)
    {
    }

    // サイトマップには公開URLに必要な項目だけを取得し、商品画像や本文の取得を省きます。
    public function sitemapEntries(): array
    {
        return $this->pdo->query(
            "SELECT 'products' AS section, slug FROM products WHERE status = 'published'
             UNION ALL SELECT 'category', slug FROM categories WHERE is_active = 1
             UNION ALL SELECT 'news', slug FROM news_posts WHERE is_active = 1
             UNION ALL SELECT 'page', slug FROM pages WHERE is_active = 1
             ORDER BY section, slug"
        )->fetchAll(PDO::FETCH_ASSOC);
    }

    public function setting(string $key, string $default = ''): string
    {
        $stmt = $this->pdo->prepare('SELECT setting_value FROM settings WHERE setting_key = ?');
        $stmt->execute([$key]);
        $value = $stmt->fetchColumn();
        return $value === false ? $default : (string)$value;
    }

    public function saveSetting(string $key, string $value): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );
        $stmt->execute([$key, $value]);
    }

    public function counts(): array
    {
        $this->ensureSiteDirectoryStorage();
        return [
            'products' => (int)$this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn(),
            'categories' => (int)$this->pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn(),
            'news' => (int)$this->pdo->query('SELECT COUNT(*) FROM news_posts')->fetchColumn(),
            'price_lists' => (int)$this->pdo->query('SELECT COUNT(*) FROM price_lists')->fetchColumn(),
            'inquiries' => (int)$this->pdo->query('SELECT COUNT(*) FROM inquiries')->fetchColumn(),
            'distributors' => (int)$this->pdo->query('SELECT COUNT(*) FROM site_directory_entries WHERE directory_type = "distributor"')->fetchColumn(),
            'site_map_entries' => (int)$this->pdo->query('SELECT COUNT(*) FROM site_directory_entries WHERE directory_type = "sitemap"')->fetchColumn(),
        ];
    }

    /**
     * 公開用または管理用の一覧データを、紐付く公開商品と代表画像を含めて返します。
     */
    public function siteDirectoryEntries(string $type, bool $activeOnly = true): array
    {
        $this->ensureSiteDirectoryStorage();
        $where = $activeOnly ? 'AND d.is_active = 1' : '';
        $stmt = $this->pdo->prepare(
            "SELECT d.*,
                    p.id AS product_id, p.name_ja AS product_name_ja, p.status AS product_status,
                    (SELECT COALESCE(NULLIF(thumb_path, ''), NULLIF(large_path, ''), path)
                     FROM product_images WHERE product_id = p.id
                     ORDER BY is_main DESC, sort_order, id LIMIT 1) AS product_image
             FROM site_directory_entries d
             LEFT JOIN products p ON p.slug = d.product_slug AND p.status = 'published'
             WHERE d.directory_type = ? {$where}
             ORDER BY d.sort_order, d.id"
        );
        $stmt->execute([$type]);
        return $stmt->fetchAll();
    }

    public function siteDirectoryEntryById(int $id, string $type): ?array
    {
        $this->ensureSiteDirectoryStorage();
        $stmt = $this->pdo->prepare('SELECT * FROM site_directory_entries WHERE id = ? AND directory_type = ? LIMIT 1');
        $stmt->execute([$id, $type]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * 商品slugに紐付くサイトマップ項目を取得します。
     * 商品編集画面で既存の掲載内容を維持して再編集するために使います。
     */
    public function siteMapEntryByProductSlug(string $productSlug): ?array
    {
        $this->ensureSiteDirectoryStorage();
        $stmt = $this->pdo->prepare(
            'SELECT * FROM site_directory_entries
             WHERE directory_type = "sitemap" AND product_slug = ?
             ORDER BY id LIMIT 1'
        );
        $stmt->execute([$productSlug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * 販売代理店またはサイトマップ項目を新規作成・更新します。
     */
    public function saveSiteDirectoryEntry(array $data): int
    {
        $this->ensureSiteDirectoryStorage();
        $fields = ['directory_type', 'group_name', 'title', 'detail', 'product_slug', 'sort_order', 'is_active', 'is_enabled'];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }
        $values['is_enabled'] = $data['is_enabled'] ?? 1;
        if (!empty($data['id'])) {
            $values['id'] = (int)$data['id'];
            $assignments = implode(', ', array_map(static fn(string $field): string => "{$field} = :{$field}", $fields));
            $this->pdo->prepare("UPDATE site_directory_entries SET {$assignments}, updated_at = NOW() WHERE id = :id")->execute($values);
            return $values['id'];
        }
        $this->pdo->prepare(
            'INSERT INTO site_directory_entries (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')'
        )->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function deleteSiteDirectoryEntry(int $id, string $type): bool
    {
        $this->ensureSiteDirectoryStorage();
        $stmt = $this->pdo->prepare('DELETE FROM site_directory_entries WHERE id = ? AND directory_type = ?');
        $stmt->execute([$id, $type]);
        return $stmt->rowCount() > 0;
    }

    /**
     * 商品保存時に、同じslugのサイトマップ項目を新規作成または更新します。
     * 商品を非公開にした場合はサイトマップ項目も非公開にし、到達不能なリンクを防ぎます。
     */
    public function syncProductSiteMapEntry(
        ?string $previousSlug,
        string $productSlug,
        bool $shouldList,
        string $groupName,
        string $title,
        string $detail,
        int $sortOrder,
        bool $isProductPublished
    ): void {
        $this->ensureSiteDirectoryStorage();
        $previousSlug = trim((string)$previousSlug);
        $productSlug = trim($productSlug);
        $slugs = array_values(array_unique(array_filter([$previousSlug, $productSlug])));
        if (!$slugs) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($slugs), '?'));
        $find = $this->pdo->prepare(
            "SELECT * FROM site_directory_entries
             WHERE directory_type = 'sitemap' AND product_slug IN ({$placeholders})
             ORDER BY id LIMIT 1"
        );
        $find->execute($slugs);
        $entry = $find->fetch() ?: null;
        $isActive = $shouldList && $isProductPublished ? 1 : 0;

        if ($entry) {
            $this->saveSiteDirectoryEntry([
                'id' => (int)$entry['id'],
                'directory_type' => 'sitemap',
                'group_name' => $shouldList ? $groupName : $entry['group_name'],
                'title' => $shouldList ? $title : $entry['title'],
                'detail' => $shouldList ? $detail : $entry['detail'],
                'product_slug' => $productSlug,
                'sort_order' => $shouldList ? $sortOrder : (int)$entry['sort_order'],
                'is_active' => $isActive,
                'is_enabled' => $shouldList ? 1 : 0,
            ]);
            return;
        }

        if (!$shouldList) {
            return;
        }

        $this->saveSiteDirectoryEntry([
            'directory_type' => 'sitemap',
            'group_name' => $groupName,
            'title' => $title,
            'detail' => $detail,
            'product_slug' => $productSlug,
            'sort_order' => $sortOrder,
            'is_active' => $isActive,
            'is_enabled' => 1,
        ]);
    }

    /**
     * 商品の公開状態に合わせ、関連するサイトマップ項目をまとめて更新します。
     */
    public function setProductSiteMapEntryActive(string $productSlug, bool $isActive): void
    {
        $this->ensureSiteDirectoryStorage();
        $stmt = $this->pdo->prepare(
            'UPDATE site_directory_entries SET is_active = ? WHERE directory_type = "sitemap" AND product_slug = ?'
        );
        $stmt->execute([$isActive ? 1 : 0, $productSlug]);
    }

    /**
     * 商品を完全削除したとき、対応するサイトマップ項目も削除します。
     */
    public function deleteProductSiteMapEntries(string $productSlug): void
    {
        $this->ensureSiteDirectoryStorage();
        $stmt = $this->pdo->prepare(
            'DELETE FROM site_directory_entries WHERE directory_type = "sitemap" AND product_slug = ?'
        );
        $stmt->execute([$productSlug]);
    }

    /**
     * 本番反映時に管理テーブルと提供済みの初期一覧を一度だけ準備します。
     * 既存データがある場合は追加・更新しません。
     */
    private function ensureSiteDirectoryStorage(): void
    {
        if (self::$siteDirectoryStorageReady) {
            return;
        }
        $this->pdo->exec(
            'CREATE TABLE IF NOT EXISTS site_directory_entries (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                directory_type VARCHAR(32) NOT NULL,
                group_name VARCHAR(190) NOT NULL DEFAULT \'\',
                title VARCHAR(255) NOT NULL,
                detail VARCHAR(255) NOT NULL DEFAULT \'\',
                product_slug VARCHAR(190) NOT NULL DEFAULT \'\',
                sort_order INT NOT NULL DEFAULT 100,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY idx_site_directory_type (directory_type, is_active, group_name, sort_order),
                KEY idx_site_directory_product_slug (product_slug)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
        $column = $this->pdo->query("SHOW COLUMNS FROM site_directory_entries LIKE 'is_enabled'")->fetch();
        if (!$column) {
            $this->pdo->exec('ALTER TABLE site_directory_entries ADD COLUMN is_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER is_active');
        }
        $hasEntries = (int)$this->pdo->query('SELECT COUNT(*) FROM site_directory_entries')->fetchColumn() > 0;
        if (!$hasEntries) {
            $seedPath = HTTPDOCS_ROOT . '/database/site_directory_seed.json';
            $entries = json_decode((string)file_get_contents($seedPath), true, 512, JSON_THROW_ON_ERROR);
            $insert = $this->pdo->prepare(
                'INSERT INTO site_directory_entries (directory_type, group_name, title, detail, product_slug, sort_order, is_active)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            foreach ($entries as $entry) {
                $insert->execute([
                    $entry['type'], $entry['group'], $entry['title'], $entry['detail'],
                    $entry['product_slug'], $entry['sort_order'], $entry['is_active'],
                ]);
            }
        }
        self::$siteDirectoryStorageReady = true;
    }

    public function categories(bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        return $this->pdo->query("SELECT * FROM categories {$where} ORDER BY sort_order, name_ja")->fetchAll();
    }

    public function categoryBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE slug = ? AND is_active = 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function categoryById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM categories WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function products(array $filters = [], ?int $limit = null): array
    {
        $where = ['p.status = "published"'];
        $params = [];

        if (!empty($filters['category_id'])) {
            $where[] = 'p.category_id = ?';
            $params[] = (int)$filters['category_id'];
        }
        if (!empty($filters['keyword'])) {
            $where[] = '(p.name_ja LIKE ? OR p.name_en LIKE ? OR p.model_year_ja LIKE ?)';
            $keyword = '%' . $filters['keyword'] . '%';
            array_push($params, $keyword, $keyword, $keyword);
        }
        if (!empty($filters['featured'])) {
            $where[] = 'p.is_featured = 1';
        }

        $sql = 'SELECT p.*, c.slug AS category_slug, c.name_ja AS category_name_ja, c.name_en AS category_name_en,
                (SELECT COALESCE(NULLIF(large_path, ""), path) FROM product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order, id LIMIT 1) AS main_image,
                (SELECT COALESCE(NULLIF(thumb_path, ""), NULLIF(large_path, ""), path) FROM product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order, id LIMIT 1) AS main_image_thumb
                FROM products p LEFT JOIN categories c ON c.id = p.category_id
                WHERE ' . implode(' AND ', $where) . '
                ORDER BY p.is_featured DESC, p.sort_order, p.updated_at DESC, p.id DESC';
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function adminProducts(?string $keyword = null, string $categoryFilter = 'all', string $statusFilter = 'active'): array
    {
        $params = [];
        $where = [];

        if ($keyword !== null && trim($keyword) !== '') {
            $where[] = '(p.name_ja LIKE ? OR p.name_en LIKE ? OR p.slug LIKE ?)';
            $needle = '%' . trim($keyword) . '%';
            $params = [$needle, $needle, $needle];
        }

        $categoryFilter = trim($categoryFilter);
        if ($categoryFilter === 'uncategorized') {
            $where[] = 'p.category_id IS NULL';
        } elseif (ctype_digit($categoryFilter) && (int)$categoryFilter > 0) {
            $where[] = 'p.category_id = ?';
            $params[] = (int)$categoryFilter;
        }

        if ($statusFilter === 'deleted') {
            $where[] = 'p.status = "deleted"';
        } elseif ($statusFilter !== 'all') {
            $where[] = 'p.status <> "deleted"';
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $this->pdo->prepare(
            "SELECT p.*, c.name_ja AS category_name_ja,
                    (SELECT COALESCE(NULLIF(thumb_path, ''), NULLIF(large_path, ''), path) FROM product_images WHERE product_id = p.id ORDER BY is_main DESC, sort_order, id LIMIT 1) AS main_image
             FROM products p LEFT JOIN categories c ON c.id = p.category_id
             {$whereSql}
             ORDER BY p.updated_at DESC, p.id DESC
             LIMIT 300"
        );
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function adminProductCategoryCounts(string $statusFilter = 'active'): array
    {
        $counts = [
            'all' => 0,
            'uncategorized' => 0,
            'categories' => [],
        ];
        $where = $statusFilter === 'deleted' ? 'WHERE status = "deleted"' : 'WHERE status <> "deleted"';
        if ($statusFilter === 'all') {
            $where = '';
        }
        $rows = $this->pdo->query("SELECT category_id, COUNT(*) AS total FROM products {$where} GROUP BY category_id")->fetchAll();
        foreach ($rows as $row) {
            $total = (int)$row['total'];
            $counts['all'] += $total;
            if ($row['category_id'] === null) {
                $counts['uncategorized'] = $total;
                continue;
            }
            $counts['categories'][(int)$row['category_id']] = $total;
        }
        return $counts;
    }

    public function productBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.*, c.slug AS category_slug, c.name_ja AS category_name_ja, c.name_en AS category_name_en
             FROM products p LEFT JOIN categories c ON c.id = p.category_id
             WHERE p.slug = ? AND p.status = "published" LIMIT 1'
        );
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function productById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function productImages(int $productId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_images WHERE product_id = ? ORDER BY is_main DESC, sort_order, id');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public function productImage(int $imageId, int $productId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_images WHERE id = ? AND product_id = ? LIMIT 1');
        $stmt->execute([$imageId, $productId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function deleteProductImage(int $imageId, int $productId): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM product_images WHERE id = ? AND product_id = ?');
        $stmt->execute([$imageId, $productId]);
        return $stmt->rowCount() > 0;
    }

    public function productSpecs(int $productId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM product_specs WHERE product_id = ? ORDER BY sort_order, id');
        $stmt->execute([$productId]);
        return $stmt->fetchAll();
    }

    public function saveProduct(array $data): int
    {
        $fields = [
            'category_id', 'slug', 'name_ja', 'name_en', 'model_year_ja', 'model_year_en',
            'summary_ja', 'summary_en', 'notes_ja', 'notes_en', 'status', 'is_featured', 'sort_order',
        ];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }

        if (!empty($data['id'])) {
            $assignments = implode(', ', array_map(fn($field) => "{$field} = :{$field}", $fields));
            $sql = "UPDATE products SET {$assignments}, updated_at = NOW() WHERE id = :id";
            $stmt = $this->pdo->prepare($sql);
            $values['id'] = (int)$data['id'];
            $stmt->execute($values);
            return (int)$data['id'];
        }

        $columns = implode(', ', $fields);
        $placeholders = ':' . implode(', :', $fields);
        $stmt = $this->pdo->prepare("INSERT INTO products ({$columns}) VALUES ({$placeholders})");
        $stmt->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function replaceSpecs(int $productId, array $specs): void
    {
        $this->pdo->prepare('DELETE FROM product_specs WHERE product_id = ?')->execute([$productId]);
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_specs (product_id, label_ja, label_en, value_ja, value_en, sort_order)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($specs as $index => $spec) {
            $stmt->execute([
                $productId,
                $spec['label_ja'] ?? '',
                $spec['label_en'] ?? ($spec['label_ja'] ?? ''),
                $spec['value_ja'] ?? '',
                $spec['value_en'] ?? ($spec['value_ja'] ?? ''),
                $index + 1,
            ]);
        }
    }

    public function updateProductImages(int $productId, array $orderedIds, int $mainImageId, array $alts): void
    {
        $orderedIds = array_values(array_filter(array_map('intval', $orderedIds), static fn(int $id): bool => $id > 0));
        if (!in_array($mainImageId, $orderedIds, true)) {
            $mainImageId = $orderedIds[0] ?? 0;
        }

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('UPDATE product_images SET is_main = 0 WHERE product_id = ?')->execute([$productId]);
            $sort = 10;
            $stmt = $this->pdo->prepare(
                'UPDATE product_images
                 SET sort_order = ?, is_main = ?, alt_ja = ?, alt_en = ?
                 WHERE id = ? AND product_id = ?'
            );
            foreach ($orderedIds as $imageId) {
                $alt = trim((string)($alts[$imageId] ?? ''));
                $stmt->execute([$sort, $imageId === $mainImageId ? 1 : 0, $alt, $alt, $imageId, $productId]);
                $sort += 10;
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    public function updateProductImageFiles(int $imageId, int $productId, array $paths): void
    {
        $stmt = $this->pdo->prepare(
            'UPDATE product_images
             SET path = ?, original_path = ?, large_path = ?, thumb_path = ?, source_type = "upload"
             WHERE id = ? AND product_id = ?'
        );
        $stmt->execute([
            $paths['path'] ?? $paths['large_path'] ?? '',
            $paths['original_path'] ?? '',
            $paths['large_path'] ?? $paths['path'] ?? '',
            $paths['thumb_path'] ?? '',
            $imageId,
            $productId,
        ]);
    }

    public function addProductImage(int $productId, string|array $path, string $alt = '', bool $main = false): void
    {
        $paths = is_array($path) ? $path : ['path' => $path, 'large_path' => $path];
        $stmt = $this->pdo->prepare(
            'INSERT INTO product_images (product_id, path, original_path, large_path, thumb_path, alt_ja, alt_en, source_type, sort_order, is_main)
             VALUES (?, ?, ?, ?, ?, ?, ?, "upload", 999, ?)'
        );
        $stmt->execute([
            $productId,
            $paths['path'] ?? $paths['large_path'] ?? '',
            $paths['original_path'] ?? '',
            $paths['large_path'] ?? $paths['path'] ?? '',
            $paths['thumb_path'] ?? '',
            $alt,
            $alt,
            $main ? 1 : 0,
        ]);
    }

    public function softDeleteProduct(int $productId): void
    {
        $stmt = $this->pdo->prepare('UPDATE products SET status = "deleted", updated_at = NOW() WHERE id = ?');
        $stmt->execute([$productId]);
    }

    public function restoreProduct(int $productId): void
    {
        $stmt = $this->pdo->prepare('UPDATE products SET status = "draft", updated_at = NOW() WHERE id = ? AND status = "deleted"');
        $stmt->execute([$productId]);
    }

    public function permanentlyDeleteProduct(int $productId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM products WHERE id = ?');
        $stmt->execute([$productId]);
    }

    public function news(?int $limit = null, bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        $sql = "SELECT * FROM news_posts {$where} ORDER BY published_at DESC, id DESC";
        if ($limit !== null) {
            $sql .= ' LIMIT ' . max(1, $limit);
        }
        return $this->pdo->query($sql)->fetchAll();
    }

    public function newsBySlug(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM news_posts WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function newsById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM news_posts WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function saveNews(array $data): int
    {
        $fields = ['slug', 'title_ja', 'title_en', 'body_ja', 'body_en', 'image_path', 'published_at', 'is_active'];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }

        if (!empty($data['id'])) {
            $assignments = implode(', ', array_map(fn($field) => "{$field} = :{$field}", $fields));
            $values['id'] = (int)$data['id'];
            $stmt = $this->pdo->prepare("UPDATE news_posts SET {$assignments}, updated_at = NOW() WHERE id = :id");
            $stmt->execute($values);
            return (int)$data['id'];
        }

        $stmt = $this->pdo->prepare('INSERT INTO news_posts (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')');
        $stmt->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function pages(bool $activeOnly = false): array
    {
        $where = $activeOnly ? 'WHERE is_active = 1' : '';
        return $this->pdo->query("SELECT * FROM pages {$where} ORDER BY sort_order, title_ja")->fetchAll();
    }

    public function page(string $slug): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM pages WHERE slug = ? AND is_active = 1 LIMIT 1');
        $stmt->execute([$slug]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function pageById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM pages WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function savePage(array $data): int
    {
        $fields = ['slug', 'title_ja', 'title_en', 'body_ja', 'body_en', 'meta_description_ja', 'meta_description_en', 'sort_order', 'is_active'];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }
        if (!empty($data['id'])) {
            $assignments = implode(', ', array_map(fn($field) => "{$field} = :{$field}", $fields));
            $values['id'] = (int)$data['id'];
            $stmt = $this->pdo->prepare("UPDATE pages SET {$assignments}, updated_at = NOW() WHERE id = :id");
            $stmt->execute($values);
            return (int)$data['id'];
        }
        $stmt = $this->pdo->prepare('INSERT INTO pages (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')');
        $stmt->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function saveCategory(array $data): int
    {
        $fields = ['slug', 'name_ja', 'name_en', 'description_ja', 'description_en', 'logo_path', 'sort_order', 'is_active'];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }
        $values['logo_path'] = $values['logo_path'] ?? '';
        if (!empty($data['id'])) {
            $assignments = implode(', ', array_map(fn($field) => "{$field} = :{$field}", $fields));
            $values['id'] = (int)$data['id'];
            $stmt = $this->pdo->prepare("UPDATE categories SET {$assignments} WHERE id = :id");
            $stmt->execute($values);
            return (int)$data['id'];
        }
        $stmt = $this->pdo->prepare('INSERT INTO categories (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')');
        $stmt->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function deleteCategory(int $id): bool
    {
        if ($id <= 0) {
            return false;
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('UPDATE products SET category_id = NULL WHERE category_id = ?');
            $stmt->execute([$id]);
            $stmt = $this->pdo->prepare('UPDATE price_lists SET category_id = NULL WHERE category_id = ?');
            $stmt->execute([$id]);
            $stmt = $this->pdo->prepare('DELETE FROM categories WHERE id = ?');
            $stmt->execute([$id]);
            $deleted = $stmt->rowCount() > 0;
            $this->pdo->commit();
            return $deleted;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function priceLists(bool $activeOnly = true): array
    {
        $where = $activeOnly ? 'WHERE pl.is_active = 1' : '';
        return $this->pdo->query(
            "SELECT pl.*, c.name_ja AS category_name_ja, c.name_en AS category_name_en, c.logo_path AS category_logo_path
             FROM price_lists pl LEFT JOIN categories c ON c.id = pl.category_id
             {$where}
             ORDER BY COALESCE(c.sort_order, 9999), pl.sort_order, pl.published_at DESC, pl.id DESC"
        )->fetchAll();
    }

    public function priceListById(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM price_lists WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function savePriceList(array $data): int
    {
        $fields = ['category_id', 'title_ja', 'title_en', 'pdf_path', 'sort_order', 'is_active', 'published_at'];
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = $data[$field] ?? null;
        }

        if (!empty($data['id'])) {
            $assignments = implode(', ', array_map(fn($field) => "{$field} = :{$field}", $fields));
            $values['id'] = (int)$data['id'];
            $stmt = $this->pdo->prepare("UPDATE price_lists SET {$assignments}, updated_at = NOW() WHERE id = :id");
            $stmt->execute($values);
            return (int)$data['id'];
        }

        $stmt = $this->pdo->prepare('INSERT INTO price_lists (' . implode(', ', $fields) . ') VALUES (:' . implode(', :', $fields) . ')');
        $stmt->execute($values);
        return (int)$this->pdo->lastInsertId();
    }

    public function deletePriceList(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM price_lists WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }

    public function businessDayExceptions(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT * FROM business_day_exceptions WHERE business_date BETWEEN ? AND ? ORDER BY business_date'
        );
        $stmt->execute([$from, $to]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[(string)$row['business_date']] = $row;
        }
        return $rows;
    }

    public function saveBusinessDayExceptions(
        array $statuses,
        array $notesJa = [],
        array $notesEn = [],
        array $eventNamesJa = [],
        array $eventNamesEn = [],
        array $eventUrls = []
    ): void
    {
        $allowed = [
            BusinessCalendar::STATUS_OPEN,
            BusinessCalendar::STATUS_CLOSED,
            BusinessCalendar::STATUS_AM_CLOSED,
            BusinessCalendar::STATUS_PM_CLOSED,
        ];
        $upsert = $this->pdo->prepare(
            'INSERT INTO business_day_exceptions (business_date, status, note_ja, note_en, event_name_ja, event_name_en, event_url)
             VALUES (?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE status = VALUES(status), note_ja = VALUES(note_ja), note_en = VALUES(note_en), event_name_ja = VALUES(event_name_ja), event_name_en = VALUES(event_name_en), event_url = VALUES(event_url)'
        );
        $delete = $this->pdo->prepare('DELETE FROM business_day_exceptions WHERE business_date = ?');
        foreach ($statuses as $date => $status) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
                continue;
            }
            $status = trim((string)$status);
            $noteJa = trim((string)($notesJa[$date] ?? ''));
            $noteEn = trim((string)($notesEn[$date] ?? ''));
            $eventNameJa = trim((string)($eventNamesJa[$date] ?? ''));
            $eventNameEn = trim((string)($eventNamesEn[$date] ?? ''));
            $eventUrl = $this->normalizeEventUrl((string)($eventUrls[$date] ?? ''));
            if (
                $status === BusinessCalendar::STATUS_DEFAULT
                && $noteJa === ''
                && $noteEn === ''
                && $eventNameJa === ''
                && $eventNameEn === ''
                && $eventUrl === ''
            ) {
                $delete->execute([$date]);
                continue;
            }
            if ($status !== BusinessCalendar::STATUS_DEFAULT && !in_array($status, $allowed, true)) {
                continue;
            }
            $upsert->execute([
                $date,
                $status,
                $noteJa,
                $noteEn,
                $eventNameJa,
                $eventNameEn,
                $eventUrl,
            ]);
        }
    }

    private function normalizeEventUrl(string $url): string
    {
        $url = trim($url);
        if ($url === '') {
            return '';
        }
        if (!preg_match('#^https?://#i', $url)) {
            $url = 'https://' . $url;
        }
        return filter_var($url, FILTER_VALIDATE_URL) ? $url : '';
    }

    /**
     * 同じIPから直近10分間に3件まで保存します。成功なら0、上限なら再送までの秒数を返します。
     * 同じIPの件数確認と保存を直列化し、別セッションからの同時送信でも上限を守ります。
     */
    public function saveInquiryWithRateLimit(array $data): int
    {
        // Webサーバーが渡したIPだけを使い、IPv6の省略表記を統一します。
        $packed = inet_pton($data['ip_address']);
        if ($packed === false) {
            throw new RuntimeException('Invalid client address');
        }
        $data['ip_address'] = inet_ntop($packed);
        $key = 'aerotech:contact:' . bin2hex($packed);
        $lock = $this->pdo->prepare('SELECT GET_LOCK(?, 3)');
        $lock->execute([$key]);
        if ((int)$lock->fetchColumn() !== 1) {
            throw new RuntimeException('Contact lock unavailable');
        }

        try {
            // 新しい順で3件目が集計対象から外れる時刻を求めます。拒否した投稿で期限は延ばしません。
            $stmt = $this->pdo->prepare(
                'SELECT TIMESTAMPDIFF(SECOND, NOW(), created_at + INTERVAL 10 MINUTE)
                 FROM inquiries
                 WHERE ip_address = ? AND created_at > NOW() - INTERVAL 10 MINUTE
                 ORDER BY created_at DESC LIMIT 1 OFFSET 2'
            );
            $stmt->execute([$data['ip_address']]);
            $retryAfter = $stmt->fetchColumn();
            if ($retryAfter !== false) {
                return (int)$retryAfter;
            }
            $this->saveInquiry($data);
            return 0;
        } finally {
            // メール配信はロックを解放してから行います。
            $this->pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$key]);
        }
    }

    public function saveInquiry(array $data): int
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO inquiries (product_id, locale, name, email, phone, company, country, message, ip_address, user_agent, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $data['product_id'] ?: null,
            $data['locale'],
            $data['name'],
            $data['email'],
            $data['phone'],
            $data['company'],
            $data['country'],
            $data['message'],
            $data['ip_address'],
            $data['user_agent'],
        ]);
        return (int)$this->pdo->lastInsertId();
    }

    public function inquiries(): array
    {
        return $this->pdo->query(
            'SELECT i.*, p.name_ja AS product_name
             FROM inquiries i LEFT JOIN products p ON p.id = i.product_id
             ORDER BY i.created_at DESC LIMIT 200'
        )->fetchAll();
    }

    /**
     * 問い合わせ詳細を1件取得します。管理画面の詳細表示と削除前の対象確認に使います。
     */
    public function inquiryById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT i.*, p.name_ja AS product_name
             FROM inquiries i LEFT JOIN products p ON p.id = i.product_id
             WHERE i.id = ? LIMIT 1'
        );
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /**
     * 不要と判断した問い合わせ履歴を1件だけ完全削除します。
     */
    public function deleteInquiry(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM inquiries WHERE id = ?');
        $stmt->execute([$id]);
        return $stmt->rowCount() > 0;
    }
}
