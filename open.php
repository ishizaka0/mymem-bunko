<?php defined('ABSPATH') || exit; ?>
<dialog id="bookshelf" aria-labelledby="open-heading" data-standard="<?php echo esc_url(bunko_url($numbers[0] ?? 1)); ?>">
<form method="dialog"><strong id="open-heading">Markdown・青空文庫ファイルを開く</strong><button aria-label="閉じる">×</button></form>
<label for="ao-book">標準作品・青空文庫から選ぶ</label>
<div class="ao-line">
<select id="ao-book">
<optgroup label="標準の物語"><option value="standard"><?php echo esc_html($book['title'].' — '.$book['author']); ?></option></optgroup>
</select>
<button id="ao-read">取り込む</button>
</div>
<p id="ao-help">選んだ作品の全文を、ルビ付きで開きます。</p>
<a id="ao-source" target="_blank" rel="noopener noreferrer"></a>
<hr>
<label for="ao-file">手元のファイルを開く</label>
<input type="file" id="ao-file" hidden accept=".txt,.md,.markdown,text/plain,text/markdown">
<button id="ao-drop"><svg width="28" height="28" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.5" fill="none" aria-hidden="true"><path d="M12 16V3m-6 6 6-6 6 6M3 15v6h18v-6"/></svg>
クリックまたはドラッグ＆ドロップ<small>.md / .txt / .markdown</small></button>
<p>UTF-8・Shift_JIS に対応。ファイルは送信されません。取り込んだ作品としおりは、この画面を再読み込みすると消えます。</p>
<p role="alert" id="ao-error"></p>
<details><summary>Markdown の書き方</summary>
<pre># 作品名
著者: 著者名

## 第一話：旅立ち

｜少年《しょうねん》は空を見上げた。</pre>
空行で段落を区切ります。</details>
</dialog>
<dialog id="ao-toc">
<form method="dialog"><strong>目次</strong><button aria-label="閉じる">×</button></form>
<button class="ao-return">一時表示を終了して元の画面へ</button>
<h2></h2><p></p><div class="pin-list" id="ao-marks"></div><div id="ao-chapters"></div>
</dialog>
