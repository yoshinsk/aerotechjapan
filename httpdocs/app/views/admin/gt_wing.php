<?php
/** httpdocs/app/views/admin/gt_wing.php — 下書きの編集、プレビュー、公開用の画面です。 */
$local = defined('GT_LOCAL_DIR');
?>
<link rel="stylesheet" href="<?= e(url('/gt-wing/admin.css')) ?>">
<div id="wingAdmin" data-token="<?= e(csrf_token()) ?>" data-root="<?= e(url('/gt-wing/')) ?>">
<h1>GT-WING <small>掲載管理</small></h1>
<?php if ($local): ?><p class="local">ローカル確認用　｜　GT-WINGのみ操作できます。保存・公開しても本番サイトには反映されません。</p><?php endif ?>
<div class="tools">
<button id="saveWing">下書き保存</button>
<button id="previewWing">保存してプレビュー</button>
<a target="_blank" rel="noopener" href="<?=e(url('/gt-wing/'))?>">公開版を見る ↗</a>
<button id="publishWing"><?= $local ? 'ローカルで公開' : '公開する' ?></button>
<span role="status" id="wingStatus"><?= $state['draft']===$state['live']?'公開版と同じ内容です':'未公開の下書きがあります' ?></span>
</div>
<p>項目を開いて編集してください。車種一覧と装着写真は個別に管理できます。画像を選ぶとファイルをアップロードし、保存後に表示を更新します。</p>
<div id="wingTabs"></div><div id="wingList"></div>
<dialog id="wingDialog"><button id="closeWing">編集に戻る</button><iframe title="下書きプレビュー"></iframe></dialog>
<script type="application/json" id="wingData"><?= json_encode(['revision'=>$state['revision'],'draft'=>$state['draft']], JSON_HEX_TAG | JSON_THROW_ON_ERROR) ?></script>
<script src="<?= e(url('/gt-wing/admin.js')) ?>?v=20261225" defer></script>
</div>
