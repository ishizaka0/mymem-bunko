# mymem 文庫の開発手順

このリポジトリの直下が WordPress テーマ `mymem-bunko` です。通常の Git コマンドで Git Flow を運用できます。

| ブランチ | 作成元 | 取り込み先 |
| --- | --- | --- |
| `main` | 初期登録済み | 安定版を保持 |
| `develop` | `main` | 開発中の変更を統合 |
| `feature/<作業名>` | `develop` | `develop` |
| `release/<版番号>` | `develop` | `main` と `develop` |
| `hotfix/<修正名>` | `main` | `main` と `develop` |

## 日常の作業

```sh
git switch develop
git pull --ff-only origin develop
git switch -c feature/reader-layout
```

変更後に PHP と JavaScript の構文、対象画面の PC・スマートフォン表示を確認します。

```sh
for file in *.php; do php -l "$file" || break; done
for file in *.js; do node --check "$file" || break; done
git status --short
git diff --check
```

対象ファイルを選んでコミットし、作業ブランチを送信します。以下は読書画面の変更例です。

```sh
git add -- reader.js style.css
git diff --cached
git commit -m "読書画面のレイアウトを調整"
git push -u origin HEAD
```

GitHub で `develop` 宛てのプルリクエストを作成します。統合後は作業ブランチを削除できます。

## 安定版の更新

1. 通常リリースは最新の `develop` から、緊急修正は最新の `main` から、上表のブランチを作成します。
2. `style.css` の Version と変更した CSS・JS の読み込みバージョンを確認し、必要に応じて README を更新します。
3. 確認後に `main` へマージし、そのコミットに `vX.Y.Z` 形式のタグを付けて送信します。
4. 同じ修正を `develop` にもマージしてから作業ブランチを削除します。

## WordPress と同期する範囲

- 公開ディレクトリの外にクローンし、テーマのファイルだけを WordPress に反映します。`.git` やローカル設定は配信しません。
- WebDAV 上で直接編集した場合は、作業ブランチに変更ファイルをコピーして差分を確認します。GitHub と WordPress の間に自動同期はありません。
- WordPress の投稿や設定などのデータベース、アップロード画像は別途管理します。テーマ同梱の原稿は `story.php` にあります。
- 青空文庫の原本は文字コードと改行を保持します。各作品の出典とハッシュは [収録作品一覧](aozora/aozora-catalog.json) にあります。
