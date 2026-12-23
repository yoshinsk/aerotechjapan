# エアロテックジャパン Web サイト（aero-tech.co.jp）

[www.aero-tech.co.jp](https://www.aero-tech.co.jp) として公開されている
コーポレート／商品紹介サイトのソースです。公開ディレクトリは `httpdocs/` です。

## 2026-07 リニューアルCMS

新サイトは、旧プロトタイプとは別系統の **軽量な独自 PHP + MariaDB CMS** として
`httpdocs/public/` を公開ディレクトリにして構築している。

### 主要ディレクトリ

| ディレクトリ | 役割 |
| --- | --- |
| `httpdocs/public/` | Web公開ルート。`index.php` が公開画面・管理画面のフロントコントローラ。 |
| `httpdocs/app/` | CMS本体。DB接続、認証、リポジトリ、画像処理、メール送信、ビュー。 |
| `httpdocs/database/` | MariaDBスキーマと初期データ投入スクリプト。 |
| `httpdocs/config/` | 環境別設定。`config.local.php` はGit管理外。 |
| `httpdocs/storage/` | メール送信失敗ログなどの書き込み領域。 |
| `httpdocs/public/old_pages/` | 旧サイト閲覧用の静的コピー配置先。本体ファイルはGit管理外、`.htaccess` のみ管理。 |

公開サイトのCSSは `httpdocs/public/assets/css/public.css` に分離し、Bootstrap 5 + 公開サイト専用テーマで構成する。
管理画面は `httpdocs/public/assets/css/site.css` を利用する。

### 実装済み機能

- 商品、カテゴリ、ニュース、固定ページ、問い合わせ履歴をMariaDBで管理。
- 商品128件、画像1252件、SPEC919件を旧商品データから初期投入。
- 未分類商品39件は `未分類 / Uncategorized` として投入し、後で管理画面から分類・削除できる。
- 日本語/英語フィールドをDBに持ち、`Accept-Language` と `?lang=ja|en` で切替。
- 商品ページから商品ID付きで問い合わせフォームへ遷移。
- 問い合わせフォームではCSRFトークン、ハニーポット、送信までの時間に加え、履歴の保存とメール送信の前にALTCHAの認証結果を検証します。認証は発行から10分間、同じセッションで1回だけ有効です。
- 同じIPアドレス（`REMOTE_ADDR`）からの問い合わせは直近10分間に3件まで受け付けます。上限を超えると入力内容を残し、HTTP 429と`Retry-After`で再送までの秒数を返します。日本語と英語、すべての商品で上限を共有します。問い合わせ履歴を削除すると集計からも外れます。
- ALTCHAは自サイトで配信します。[公式ウィジェット](https://www.npmjs.com/package/altcha/v/3.9.1) の多言語版を public/assets/altcha に、[公式PHPライブラリ](https://github.com/altcha-org/altcha-lib-php/tree/v2.5.0) のPBKDF2に必要なクラスを app/altcha に同梱しています。PHP 8.1以上が必要です。
- 問い合わせ履歴は、受信日時、送信者、連絡先、対象商品、本文要約を一覧カードで確認できる。詳細画面では本文全体と技術情報を確認でき、不要な履歴は確認画面付きで1件ずつ完全に削除できる。
- 管理画面では画像アップロード時にオリジナルを保存し、GDで `large/thumb` 用画像をトリミングなしで自動生成。
- CMS内のファイルアップロード欄はクリック選択に加えてドラッグアンドドロップに対応。
- 商品画像はCMSで差し替え、削除、ドラッグアンドドロップ並び替え、メイン画像指定ができる。
- 商品削除は通常は論理削除、必要時は完全削除。完全削除ではCMSアップロード画像と旧サイト取り込みの商品画像ファイルも削除する。
- 販売代理店と車種別サイトマップをCMSで追加、編集、削除できる。車種別サイトマップはメーカーごとに公開し、商品ページへリンクする。
- 商品を保存すると、サイトマップ掲載を有効にした公開商品は車種別サイトマップへ自動登録・更新される。商品を非公開にすると関連項目も非公開になり、商品を完全削除すると関連項目も削除される。
- カテゴリはブランド管理を兼ね、ブランドロゴをアップロードできる。
- ブランド別価格表PDFをCMSで追加・入れ替えでき、AI補助でPDF内容からブランド、タイトル、公開日の候補を入力できる。公開側 `/price-lists` で「価格表リスト」として表示する。
- 営業日カレンダーは日曜日・日本の祝日を通常定休日とし、CMSで休日・午前休・午後休・営業日の例外を編集できる。
- 公開サイトはBootstrap 5を読み込み、既存サイト由来の黒基調・赤アクセント・シアンリンクを維持してレスポンシブ表示。
- 管理画面はBootstrap 5を読み込み、黒基調・赤アクセント・シアンリンクの既存サイトイメージに合わせて表示。
- 商品管理一覧はカテゴリタブ、検索、サムネイル、公開/下書きバッジで絞り込み編集できる。
- 管理認証は `password_hash` / `password_verify`、Secure/HttpOnly/SameSite Cookie、30分アイドルタイムアウト、HTTPS強制を実装。
- 公開ルート `httpdocs/public/` のCMS応答、DB、メール、Apache既定文字コードはUTF-8に統一。
- 旧 `garage-file/*.html` と主要カテゴリHTMLから新URLへリダイレクト。
- 旧画像はコピーせず、`public/media.php` が許可済み旧素材パスだけを安全に配信。
- 旧サイトを確認できるように、本番では静的構成要素だけを `public/old_pages/` に配置し、`/old_pages/` で閲覧できる。`app`、`config`、`database`、`storage`、`public`、`prototype`、`cgi-bin`、PHP/CGI/ログ/SQL等は公開対象外。

### 旧ページ公開用コピー

`/var/www/vhosts/aero-tech.co.jp/httpdocs/` に残る旧サイトを直接公開せず、必要な静的構成要素だけを
`/var/www/vhosts/aero-tech.co.jp/httpdocs/public/old_pages/` へコピーする。`/old_pages/` 配下は
旧HTMLの文字コードに合わせて Shift_JIS を既定にし、CGI/PHP実行とディレクトリ一覧を無効化する。

公開対象:

- ルート直下の `*.html`、`*.htm`、`*.css`、画像、PDF、SWF、JS、`favicon.ico`
- `aero-parts/`、`bbs/`、`dash-boad-table/`、`event/`、`g/`、`garage-file/`、`garage-img/`、`img/`、`news/`、`order/`、`parts/`、`side-table/`

除外対象:

- `app/`、`config/`、`database/`、`storage/`、`public/`、`prototype/`、`cgi-bin/`
- `*.php`、`*.cgi`、`*.pl`、`*.log`、`*.sql`、設定ファイル、バックアップディレクトリ

### Git履歴に基づく主な修正内容

出典: `git log --reverse --date=short --pretty=format:"%h %ad %s"`

| 日付 | Commit | 修正内容 |
| --- | --- | --- |
| 2026-06-03 | `953296c` | 初期リポジトリを作成。 |
| 2026-06-03 | `1a62f12` | 初期コミットを追加。 |
| 2026-06-03 | `19c318f` | ディレクトリ名を整理。 |
| 2026-06-03 | `7e7a08c` | READMEを追加し、試作版 `prototype` を作成。 |
| 2026-06-03 | `6812cd2` | 共通テンプレート化を行い、全商品データを Shift_JIS から UTF-8 へ移行。 |
| 2026-06-03 | `1d0c246` | 試作版で小さい写真が引き伸ばされる表示を修正。 |
| 2026-06-03 | `d3e77f3` | 試作版で画像の実寸を読んで縮小表示し、拡大表示を防止。 |
| 2026-07-07 | `204b234` | 軽量PHP CMSと基本管理機能を追加。 |
| 2026-07-08 | `0d97866` | 管理画面の商品一覧をカテゴリタブ化。 |
| 2026-07-08 | `576ef38` | 公開サイトをBootstrap準拠の構成へ分離。 |
| 2026-07-08 | `0df9890` | 管理画面のモバイルメニューをハンバーガー形式へ改善。 |
| 2026-07-08 | `be8db07` | 商品画像管理、価格表PDF管理、営業日カレンダー機能を追加。 |
| 2026-07-08 | `fd39623` | 商品の完全削除時に旧サイト由来の画像も削除する処理を追加。 |
| 2026-07-08 | `1644c69` | ドラッグアンドドロップアップロードと価格表AI入力補助を改善。 |
| 2026-07-08 | `477f936` | 旧サイト画像アーカイブをCMSからダウンロードできるリンクを追加。 |
| 2026-07-08 | `4b9fdba` | トップページに今月分の営業日カレンダーを表示。 |
| 2026-07-09 | `2fdbbd2` | 営業日カレンダーにイベント表示、URLリンク、月移動UIを追加。 |
| 2026-07-09 | `06650d4` | 営業日イベント名の英語入力にAI翻訳補助を追加。 |
| 2026-07-09 | `071dea6` | 営業日イベントの削除ボタンを追加。 |
| 2026-07-09 | `5e242ae` | 商品表示のSPEC折り返しを改善し、HTML/WYSIWYG編集補助を追加。 |
| 2026-07-09 | `692db32` | SPEC編集欄をWYSIWYG化。 |
| 2026-07-09 | `902dc90` | SPEC欄に英語AI入力補助を追加。 |
| 2026-07-09 | `5f74b6d` | 公開固定ページ導線を追加し、公開サイトのデザインと中央配置を調整。 |
| 2026-10-27 | `ea05b97` | 販売代理店と車種別サイトマップを追加。 |
| 2026-10-27 | `6774a16` | 販売代理店と車種別サイトマップの一覧に編集操作を追加。 |
| 2026-10-27 | `64edb61` | 商品保存時に車種別サイトマップを自動更新する連携を追加。 |
| 2026-10-27 | `e337d69` | 問い合わせ履歴の削除機能と、要約カード・詳細画面による閲覧レイアウトを追加。 |

### 本番初期化

```bash
mysql -u aerotech_user -p aerotech_cms < httpdocs/database/schema.sql
cd httpdocs
AEROTECH_ADMIN_EMAIL='admin@aero-tech.co.jp' AEROTECH_ADMIN_PASSWORD='任意の強いパスワード' php database/seed.php
```

既存DBへ画像派生、価格表、営業日カレンダー、販売代理店、車種別サイトマップの機能を追加する場合は、以下を適用する。

```bash
mysql -u aerotech_user -p aerotech_cms < httpdocs/database/migrations/20260708_assets_calendar.sql
mysql -u aerotech_user -p aerotech_cms < httpdocs/database/migrations/20260709_business_calendar_events.sql
mysql -u aerotech_user -p aerotech_cms < httpdocs/database/migrations/20261027_site_directories.sql
php httpdocs/database/seed_site_directories.php
```

`20261027_site_directories.sql` は販売代理店と車種別サイトマップの管理テーブルを追加する。
`seed_site_directories.php` は同梱の初期データを重複なく追加する。商品と連携する車種別サイトマップ項目は、CMSで商品を保存した際にも自動で作成・更新される。

Pleskのドキュメントルートは `/var/www/vhosts/aero-tech.co.jp/httpdocs/public` に設定する。

このドキュメントは、**(1) 現状のコードレビュー結果**、**(2) 今後の方針（レスポンシブ化・
商品情報の編集容易化）**、**(3) 方針を検証するための試作版（prototype）** をまとめたものです。

---

## 1. 現状の構成（コードレビュー結果）

### 概要

- **種別**: 2000年代中盤に制作された、**フレームセット型の静的 HTML サイト**。
- **文字コード**: ほぼ全ページ `Shift_JIS`（一部 `index.php` は `ISO-2022-JP`）。
- **レイアウト**: `<table>` による段組み＋固定幅（`width="900"/"690"/"450"`）。
  レスポンシブ要素は無く、スマートフォンでは横スクロールが発生する。
- **ナビゲーション**: 画像（GIF）＋ Dreamweaver の `MM_swapImage` による
  ロールオーバー JavaScript。
- **CSS**: `httpdocs/style.css` は実質 1 行（`H1` のみ）。デザインは画像とテーブルに依存。
- **規模（概算）**: HTML 約 2,300 / JPG 約 6,600 / PDF 約 470 / GIF 約 460。

### 画面構成（フレーム）

`httpdocs/index.html` が frameset で以下を読み込む。

| フレーム | ファイル | 役割 |
|----------|----------|------|
| top  | `f-top.html`  | ロゴ＋上部メニュー（EVENT / MAGAZINE / ORDER / SITE MAP / LINK / ABOUT） |
| left | `f-left.html` | 左サイドメニュー（AERO PARTS の各ブランド、DASH/SIDE TABLE 等） |
| main | `f-main.html` | トップ本文（ランダム画像・お知らせ iframe・新着商品） |

### 商品データの持ち方（編集の要点）

商品は **すべて手書きの HTML ファイル**として管理されている。

| 種類 | 場所 | 内容 |
|------|------|------|
| カテゴリ一覧 | `aero-parts/aero-parts-01〜08.html` | ブランド別（乱人 / 乱人 Black Edition / DIRect / AVANT / RANDO Style / RANDO SPORTS / 乱人流 SPORTS / Rando Ryu LUX）の車種リンク集 |
| 商品詳細 | `garage-file/*.html`（**約 128 ファイル**） | 写真リスト＋ SPEC 表を手書き |
| 拡大画像 | `garage-img/<商品名>/`（**約 153 フォルダ**） | 画像ごとに HTML ラッパーを生成 |
| ダッシュ／サイドテーブル | `dash-boad-table/`, `parts*.html` | 適合表 |
| お知らせ | `news-window.html` | main に iframe 表示 |

### 動的要素・その他

- `cgi-bin/fmail/` … Perl 製のメール送信フォーム（`fmail.cgi`）。
- `acme.log` … `acme.sh` による Let's Encrypt 証明書の自動更新ログ（Plesk 系の共有ホスト想定）。
- 外部アクセス解析タグ（research-artisan / jnetstation）。

### 主な課題

1. **モバイル非対応**: 固定幅テーブルのため、スマホで非常に見づらい。
2. **編集コストが高い**: 商品 1 件の追加に「詳細 HTML 手書き＋画像フォルダ作成＋
   カテゴリページへのリンク追記」が必要。
3. **文字化けリスク**: Shift_JIS のため、編集環境次第で容易に文字化けする。
4. **重複コード**: ヘッダ・メニュー・SPEC 表などが全ページにコピーされている。

---

## 2. 今後の方針（ゴール）

**デザインの雰囲気（黒背景・白文字・シアンのリンク）を維持しつつ**、以下を実現する。

- **レスポンシブ Web デザイン**: **Bootstrap 5** を採用（CDN 読み込み、ビルド不要）。
  frameset を廃止し、1 枚のレスポンシブ HTML に統合する。
- **商品情報の編集容易化**: **PHP** によるサーバーサイドのデータ駆動表示とし、
  **ページ単位（商品単位）で編集**できる管理フォームを用意する。
- **データストア**: **MariaDB**（`utf8mb4`）。まずは JSON ファイルでも動作し、
  設定 1 つで MariaDB に切り替え可能な構成とする。
- **文字コード**: **UTF-8 へ移行**（編集時の文字化けを根絶）。
- **運用前提**: 共有ホスト上で**ファイルを直接編集**する運用（Node 等のビルド工程は不要）。

---

## 3. 試作版（prototype）

方針を検証するため、**1 商品分**（`GUN125 HILUX GR SPORT`）の
レスポンシブ＋データ駆動ページを `httpdocs/prototype/` に用意した。
**既存サイトには一切手を加えていない**（独立して動作）。

### ディレクトリ

```
httpdocs/prototype/
├── config.php            設定（DB/JSON 切替・DB接続情報・編集パスワード）
├── index.php             トップ（カテゴリ別の商品一覧）
├── category.php          カテゴリ別一覧（?cat=DIRect など）
├── product.php           商品詳細（レスポンシブ・データ駆動）
├── schema.sql            MariaDB スキーマ
├── lib/
│   └── repository.php    商品データのリポジトリ（MariaDB/JSON を吸収）
├── templates/
│   └── layout.php        共通レイアウト＋カテゴリ用ヘルパー
├── admin/
│   └── edit.php          簡易編集フォーム（ページ単位の編集）
├── data/
│   ├── products.json     全商品データ（移行済み・UTF-8）
│   └── products.sql      全商品の INSERT 文（MariaDB 取り込み用・自動生成）
└── assets/
    └── site.css          配色などのデザイン調整

tools/
└── migrate.py            旧HTML→UTF-8データ 移行スクリプト（一回限りの開発用ツール）
```

### 全商品データの移行（Shift_JIS → UTF-8）

旧 `garage-file/*.html`（Shift_JIS）から **全 128 商品**を抽出し、UTF-8 の
`products.json` と `products.sql` を再生成する。

```
python tools/migrate.py
```

抽出内容: 商品名・適合年式・カテゴリ・画像（HTMLが参照する `garage-img` の画像を
文書順に取得）・拡大画像（`1xxx.jpg`→`2xxx.jpg` 命名規則。無ければ表示画像を流用）・
SPEC表（`label|value`）。カテゴリは `aero-parts/aero-parts-0N.html` からの逆引きで
付与（該当なしは「未分類」）。商品詳細では画像クリックでモーダル拡大表示する。

> 元HTMLの `<title>` が別商品からのコピペ誤りになっている商品が一部あるため、
> `migrate.py` の `NAME_OVERRIDES` で個別補正している。

> 旧HTMLは世代ごとに書式がバラバラなため、抽出は best-effort。取りこぼしや表記の
> ゆれは管理画面（`admin/edit.php`）で後から補正できる前提。MariaDB を使う場合は
> `schema.sql` でテーブルを作成後、`products.sql` を流し込む。

### 動かし方

PHP が動く環境（PHP 7.4 以上）で `httpdocs/` を配信し、ブラウザで開く。

```
# 手元で素早く確認する例（httpdocs/ をドキュメントルートにする）
php -S localhost:8000 -t httpdocs
```

- トップ（カテゴリ別一覧） : `http://localhost:8000/prototype/index.php`
- カテゴリ別一覧 : `http://localhost:8000/prototype/category.php?cat=DIRect`
- 商品詳細 : `http://localhost:8000/prototype/product.php?slug=GUN125_HILUX_GR_SPORT`
- 編集画面 : `http://localhost:8000/prototype/admin/edit.php?slug=GUN125_HILUX_GR_SPORT`
  （編集パスワードの初期値は `config.php` の `ADMIN_PASSWORD` = `aerotech-demo`）

> 注: 商品画像は既存の `httpdocs/garage-img/<商品>/` をそのまま参照する。

### データソースの切り替え

`httpdocs/prototype/config.php` の 1 行で切り替わる。

- `USE_DB = false` … `data/products.json` を読み書き（**DB 不要**ですぐ確認できる）。
- `USE_DB = true`  … MariaDB に接続。先に `schema.sql` を流し、`DB_*` を環境に合わせる。

```sql
mysql -u root -p < httpdocs/prototype/schema.sql
```

---

## 4. 本番への移行ロードマップ（案）

1. ~~**試作の確認**: 1 商品でレスポンシブ＋編集を検証。~~ ✅ 完了
2. ~~**共通テンプレート化**: `layout.php` にヘッダ／メニュー／フッタを集約。~~ ✅ 完了
   （`index.php` / `category.php` / `product.php` が共通レイアウトを共有。frameset 不使用）
3. ~~**データ移行**: `garage-file/*.html` の SPEC・画像情報をスクリプトで抽出し、
   UTF-8 で JSON / SQL を生成。~~ ✅ 完了（全 128 商品、`tools/migrate.py`）
4. ~~**全商品をデータ駆動化（CMS投入）**: 旧 `garage-file/*.html` 由来の商品128件を
   MariaDBの `products` / `product_images` / `product_specs` へ投入。~~ ✅ 完了
   残作業は抽出データの表記ゆれ補正、未分類39件の分類整理、ダッシュ／サイドテーブル系の
   非商品コンテンツ取り込み。
5. ~~**管理画面の拡充**: 認証強化（セッション＋ハッシュ化、HTTPS 必須）、
   画像アップロード、商品の追加・削除・並び替え。商品一覧のカテゴリ別タブ表示は実装済み。~~ ✅ 主要機能は実装済み
6. ~~**UTF-8 完全移行**: 公開されるCMS応答、DB、メール、Apache既定文字コードをUTF-8へ統一。~~ ✅ 完了
7. **本番切替・リダイレクト整備**: MariaDB へ `products.sql` を投入、旧 URL
   （`garage-file/xxx.html`）から新 URL への 301 リダイレクト。

---

## 5. 注意事項

- 旧HTML、旧CGI、旧画像HTMLラッパーは `httpdocs/` 配下に保管されているが、Pleskの公開ルートは
  `httpdocs/public/` とする。旧Shift_JIS資産はCMS移行元・画像参照元として扱い、直接公開しない。
- `cgi-bin/`・`acme.log`・各種解析タグは現行運用に関わるため、移行時に扱いを要確認。
- コミット時、`Thumbs.db` / `.DS_Store` / `_notes/`（Dreamweaver）等の不要ファイルは
  整理対象。
