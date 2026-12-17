# mymem 文庫の開発手順

このリポジトリの直下が WordPress テーマ `mymem-bunko` です。通常の Git コマンドで Git Flow を運用できます。

| ブランチ | 作成元 | 取り込み先 |
| --- | --- | --- |
| `main` | 初期登録済み | 安定版を保持 |
| `develop` | `main` | 日常の開発と変更の統合 |
| `feature/<作業名>` | `develop` | `develop` |
| `release/<版番号>` | `develop` | 必要な場合のみ作成し、調整を `develop` に戻す |
| `hotfix/<修正名>` | `main` | `main` と `develop` |

## 日常の作業

通常は `develop` で開発し、リリースするときだけ `develop` から `main` へプルリクエストを作ります。変更を分けてレビューしたい場合は次のように作業ブランチを切ります。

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

1. `develop` で `style.css` 冒頭の `Version` を公開済みの最新版より大きい `X.Y.Z` に更新します。例えば `1.7.0` の次の修正版は `1.7.1` です。変更した CSS・JS の読み込みバージョンも確認します。
2. 変更をコミットし、`git push origin develop` を実行します。開発中は同じ版番号で何度でも検証できます。
3. [develop から main へのプルリクエスト](https://github.com/ishizaka0/mymem-bunko/compare/main...develop?expand=1) を作成します。検証ジョブ `check` が成功したら「Create a merge commit」でマージします。
4. [GitHub Actions](https://github.com/ishizaka0/mymem-bunko/actions/workflows/theme.yml) の `release` がマージ先のコミットにタグを作り、[リリース一覧](https://github.com/ishizaka0/mymem-bunko/releases) に `mymem-bunko.zip` を添付します。手動でのタグ作成は不要です。
5. ローカルで `git fetch origin --tags`、`git switch develop`、`git pull --ff-only origin develop`、`git merge --ff-only origin/main`、`git push origin develop` の順に実行するとマージ履歴も揃います。開発が先に進んでいる場合は `main` から `develop` へのプルリクエストで取り込みます。

### 自動処理と再実行

- `develop` へのプッシュとプルリクエストでは PHP・JavaScript の構文、ZIP の構造、同梱作品の SHA-256 を検証します。`main` 宛てのプルリクエストでは版番号も確認します。
- `main` へのプッシュが公開の起点です。直接プッシュでも動くので、日常の変更は `develop` に送ってください。
- 既に公開された同じコミットの再実行では ZIP を上書きしません。別のコミットで同じ版番号を使った場合は停止します。新しい版番号で再度マージしてください。
- 通信障害などで公開に失敗した場合は、タグと下書きリリースを確認し、Actions の該当実行から失敗したジョブを再実行します。手動で実行する場合は「Run workflow」で `main` を指定します。
- 事前にローカルで ZIP を確認する場合は、リポジトリ直下で `python3 scripts/package-theme.py` を実行します。対象はコミット済みの HEAD です。出力先は `dist/mymem-bunko.zip` です。

## WordPress と同期する範囲

- 公開ディレクトリの外にクローンし、テーマのファイルだけを WordPress に反映します。`.git` やローカル設定は配信しません。
- WebDAV 上で直接編集した場合は、作業ブランチに変更ファイルをコピーして差分を確認します。GitHub と WordPress の間に自動同期はありません。
- WordPress の投稿や設定などのデータベース、アップロード画像は別途管理します。テーマ同梱の原稿は `story.php` にあります。
- 青空文庫の原本は文字コードと改行を保持します。各作品の出典とハッシュは [収録作品一覧](aozora/aozora-catalog.json) にあります。
