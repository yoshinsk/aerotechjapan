# エアロテックジャパン Webサイト

[エアロテックジャパン](https://www.aero-tech.co.jp/) の製品情報、販売代理店、価格表、ニュース、営業日を管理するPHPとMariaDBのCMSです。公開ルートは `httpdocs/public/` です。公開サイトは日本語と英語に対応しています。GT-WINGの特集ページは日本語で表示します。

## GT-WINGの車種別ラインナップ（2026年12月25日追加）

[GT-WING](https://www.aero-tech.co.jp/gt-wing/) では、車種名や型式を検索し、メーカーとシリーズで絞り込めます。初期データは7メーカー、15車種区分、装着写真15点です。各行と写真から製品ページを開けます。旧カテゴリURLからも特集ページに移動できます。

- ZC6 BRZとZN8 GR86には共通製品の参考写真を掲載しています。
- FD3S RX-7の掲載仕様は[製品ページ](https://www.aero-tech.co.jp/products/bk-fd3s-rx7?lang=ja)に合わせ、1550mmと1680mmに統一しました。
- 価格や取付条件は各製品ページでご確認ください。製品ページの変更は特集ページに自動で反映されません。

### 掲載内容を更新する手順

1. 管理画面の「GT-WING」を開き、車種別ラインナップ、装着写真、メイン写真、製品紹介を編集します。車種と装着写真は別々に表示や並び順を設定できます。
2. 「下書き保存」で作業を中断できます。「保存してプレビュー」で製品へのリンク、仕様、写真、絞り込み結果を確認します。
3. 「公開する」を選ぶと編集内容が公開版に反映されます。別の画面で先に保存された場合は、画面を再読み込みして変更内容を確認してください。

画像はJPEG、PNG、WebPに対応し、上限は1枚あたり8MiB、2,000万画素です。画像は選択時にアップロードされます。製品へのリンクには公式サイトのHTTPS URLを指定します。

### データの保存と移行

`httpdocs/public/gt-wing/lineup.js` は初回表示と静的プレビュー用のデータです。管理画面で保存した後は `httpdocs/storage/uploads/gt-wing/state.json` の下書きと公開版を使います。更新前の控えも同じディレクトリに保存します。

環境を移すときは、データベースに加えて `storage/uploads/gt-wing/` と `public/uploads/` を一緒にバックアップしてください。Gitのファイルだけでは管理画面での変更や追加画像を復元できません。

## CMSの構成

| ディレクトリ | 用途 |
| --- | --- |
| `httpdocs/public/` | 公開サイトと管理画面のリクエストを処理するPHP、CSS、JavaScript、画像 |
| `httpdocs/app/` | ルーティング、認証、データ処理、テンプレート |
| `httpdocs/config/` | 環境別の設定と設定例 |
| `httpdocs/database/` | スキーマ、マイグレーション、初期データの登録処理 |
| `httpdocs/storage/` | 下書き、更新前の控え、ログなどの非公開データ |
| `httpdocs/prototype/data/` | 初期登録に使う旧サイトの商品データ |

- 商品管理ではカテゴリ、画像の掲載順、メイン画像、公開状態を編集できます。公開商品の設定に応じて車種別サイトマップも更新します。商品を完全に削除すると関連画像も削除されます。
- 販売代理店、ブランド別の価格表PDF、固定ページ、ニュース、営業日の例外を管理できます。翻訳と価格表の入力には任意でAI補助を使えます。
- 問い合わせフォームはCSRFトークン、ハニーポット、送信までの時間、ALTCHAの認証結果を確認してから履歴を保存し、メールを送信します。認証は同じセッションで発行から10分間、1回だけ有効です。
- 同じIPアドレスからの問い合わせは全商品・両言語を通じて直近10分間に3件までです。超過時は入力内容を残し、HTTP 429と `Retry-After` で再送までの秒数を返します。削除した履歴は集計から外れます。
- [ALTCHAウィジェット](https://www.npmjs.com/package/altcha/v/3.9.1) と[PHPライブラリ](https://github.com/altcha-org/altcha-lib-php/tree/v2.5.0)の必要なクラスを同梱し、自サイトから配信します。

## 新しい環境でのセットアップ

1. PHP 8.1以上、PDO MySQL、mbstring、GD、DOM、MariaDBを用意します。HTTPSを有効にし、Apacheで `httpdocs/public/.htaccess` のリライト設定を有効にします。旧サイトのファイルを含む `httpdocs/` 全体は公開しないでください。
2. `httpdocs/config/config.sample.php` を参考に `config.local.php` を同じディレクトリに作成し、接続先とメール設定を指定します。環境変数は `httpdocs/app/config.default.php` で確認できます。
3. 空のデータベースに `httpdocs/database/schema.sql` を適用します。初期データが必要な場合は、環境変数 `AEROTECH_ADMIN_EMAIL` と `AEROTECH_ADMIN_PASSWORD` を設定して `php httpdocs/database/seed.php` を実行します。既存環境で再実行すると同じメールアドレスの管理者のパスワードも更新されます。
4. PHPから `httpdocs/storage/` と `httpdocs/public/uploads/` に書き込めるようにします。環境別設定、認証情報、ログ、問い合わせ履歴、運用中の保存データやバックアップはGitに登録しないでください。

## テスト

リポジトリのルートで次のコマンドを実行します。PHPのテストは一時ディレクトリを使い、初期データの整合性、下書きと公開版の分離、非表示項目の除外、保存の競合、入力エラーを確認します。

```sh
php tests/gt-wing.php
node --check httpdocs/public/gt-wing/wing.js
node --check httpdocs/public/gt-wing/admin.js
```

表示確認ではPCとスマートフォンの両方で、型式検索、メーカーとシリーズの組み合わせ、該当なしの表示、絞り込みの解除、装着写真からのリンクを確認してください。
