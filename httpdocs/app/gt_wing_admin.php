<?php
/** httpdocs/app/gt_wing_admin.php — ログイン確認後に画像、下書き、公開操作を処理します。 */
declare(strict_types=1);

require_once APP_ROOT . '/GtWing.php';
header('Cache-Control: no-store');
if ($path === '/admin/gt-wing/preview') {
    GtWing::page(true);
    return;
}
if (is_post()) {
    verify_csrf();
    header('Content-Type: application/json; charset=utf-8');
    try {
        $action = $_POST['action'] ?? '';
        if ($action === 'image') {
            // 共通の画像処理に渡す前に、ファイル容量と展開後の画素数を制限します。
            $file = $_FILES['image'] ?? [];
            $size = !empty($file['tmp_name']) ? @getimagesize($file['tmp_name']) : false;
            if (!$size || $size[0]*$size[1] > 20000000 || $file['size'] > 8388608 ||
                !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                throw new InvalidArgumentException('JPEG、PNG、WebP（8MB、2000万画素以内）を選択してください。');
            }
            $file['name'] = 'wing.jpg';
            $image = (new ImageService())->storeUpload($file, 'gt-wing');
            if (!$image) throw new RuntimeException('画像を保存できませんでした。');
            echo json_encode(['image'=>'../'.$image]);
        } elseif (in_array($action, ['draft','publish'], true)) {
            $data = json_decode($_POST['data'] ?? '', true, 32, JSON_THROW_ON_ERROR);
            $revision = filter_var($_POST['revision'] ?? null, FILTER_VALIDATE_INT);
            if (!is_array($data) || $revision === false || $revision < 0) {
                throw new InvalidArgumentException('編集内容を確認し、画面を再読み込みしてください。');
            }
            $state = GtWing::save($data, $revision, $action === 'publish');
            echo json_encode(['revision'=>$state['revision']]);
        } else {
            throw new InvalidArgumentException('操作を確認してください。');
        }
    } catch (Throwable $error) {
        http_response_code(422);
        echo json_encode(['error'=>$error instanceof RuntimeException || $error instanceof InvalidArgumentException
            ? $error->getMessage() : '保存できませんでした。入力内容と保存先を確認してください。']);
    }
    return;
}
admin_render('gt_wing', ['title'=>'GT-WING', 'state'=>GtWing::read()]);
