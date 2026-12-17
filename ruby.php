<?php
defined('ABSPATH') || exit;

function bunko_ruby_rows() {
    return get_option('bunko_ruby_dictionary', [
        ['word'=>'mymem', 'reading'=>'マイメム', 'enabled'=>true],
    ]);
}

// Build the same literal alternatives for PHP and the browser, longest first.
function bunko_ruby_rules() {
    static $rules;
    if (isset($rules)) return $rules;
    $rows = array_filter(bunko_ruby_rows(), function ($row) { return $row['enabled']; });
    usort($rows, function ($a, $b) { return strlen($b['word']) <=> strlen($a['word']); });
    $rules = [];
    foreach ($rows as $row) {
        $word = $row['word'];
        $pattern = preg_quote($word, '~');
        if (preg_match('/^[a-zA-Z]/', $word)) $pattern = '(?<![a-zA-Z])'.$pattern;
        if (preg_match('/[a-zA-Z]$/', $word)) $pattern .= '(?![a-zA-Z])';
        $rules[] = [$pattern, strtolower($word), $row['reading']];
    }
    return $rules;
}

function bunko_auto_ruby($text) {
    static $pattern, $readings;
    if (!isset($pattern)) {
        $rules = bunko_ruby_rules();
        if (!$rules) return $text;
        $readings = array_column($rules, 2, 1);
        $pattern = '~｜[^｜《》\n]+《[^《》\n]+》|&(?:#x?[0-9a-fA-F]+|[a-zA-Z0-9]+);|('.implode('|', array_column($rules, 0)).')~iu';
    }
    return preg_replace_callback($pattern, function ($m) use ($readings) {
        if (!isset($m[1])) return $m[0];
        $reading = $readings[strtolower($m[1])] ?? null;
        return $reading === null ? $m[0] : '｜'.$m[1].'《'.esc_html($reading).'》';
    }, $text) ?? $text;
}

function bunko_ruby_url() {
    return admin_url('edit.php?post_type=bunko_chapter&page=bunko-ruby');
}
add_action('admin_menu', function () {
    add_submenu_page('edit.php?post_type=bunko_chapter', 'ルビ辞書', 'ルビ辞書',
        'manage_options', 'bunko-ruby', 'bunko_ruby_admin');
});
function bunko_ruby_nonce($rows) {
    return 'bunko_ruby_'.md5(serialize($rows));
}

add_action('admin_post_bunko_save_ruby', function () {
    if (!current_user_can('manage_options')) wp_die('ルビ辞書を変更する権限がありません。');
    $rows = bunko_ruby_rows();
    check_admin_referer(bunko_ruby_nonce($rows));
    $id = $_POST['row'] ?? '';
    $new = $id === 'new';
    if (!$new && (!is_string($id) || !ctype_digit($id) || !isset($rows[$id]))) {
        wp_die('一覧を再読み込みしてください。');
    }
    if (!$new && isset($_POST['remove'])) {
        unset($rows[$id]);
        $result = 'removed';
    } else {
        $word = trim(sanitize_text_field(wp_unslash($_POST['word'] ?? '')));
        $reading = trim(sanitize_text_field(wp_unslash($_POST['reading'] ?? '')));
        if ($word === '' || $reading === '' || preg_match('/[｜《》<>&"\x27]/u', $word.$reading)
            || !preg_match('/^.{1,64}$/u', $word) || !preg_match('/^.{1,128}$/u', $reading)) {
            wp_die('語句は64文字、読みは128文字までです。ルビ記号、引用符、山括弧、& は使えません。', '', ['back_link'=>true]);
        }
        foreach ($rows as $i=>$row) {
            if ((string)$i !== $id && strcasecmp($row['word'], $word) === 0) {
                wp_die('同じ語句が登録済みです。一覧から編集してください。', '', ['back_link'=>true]);
            }
        }
        $rows[$new ? count($rows) : $id] = [
            'word'=>$word, 'reading'=>$reading, 'enabled'=>isset($_POST['enabled']),
        ];
        $result = $new ? 'added' : 'saved';
    }
    $rows = array_values($rows);
    if (!update_option('bunko_ruby_dictionary', $rows, false) && bunko_ruby_rows() !== $rows) {
        wp_die('ルビ辞書を保存できませんでした。');
    }
    wp_safe_redirect(add_query_arg('result', $result, bunko_ruby_url()));
    exit;
});

function bunko_ruby_admin() {
    if (!current_user_can('manage_options')) return;
    $rows = bunko_ruby_rows();
    $id = isset($_GET['edit']) && is_string($_GET['edit']) && ctype_digit($_GET['edit']) && isset($rows[$_GET['edit']])
        ? $_GET['edit'] : 'new';
    $row = $rows[$id] ?? ['word'=>'','reading'=>'','enabled'=>true];
    $url = bunko_ruby_url();
    $messages = ['added'=>'語句を追加しました。','saved'=>'変更を保存しました。','removed'=>'語句を削除しました。'];
    $message = $messages[sanitize_key($_GET['result'] ?? '')] ?? '';
    ?>
    <div class="wrap" id="bunko-ruby">
    <h1>ルビ辞書</h1>
    <?php if ($message): ?><div class="notice notice-success is-dismissible"><p><?php echo esc_html($message); ?></p></div><?php endif; ?>
    <p>表紙と縦書き・横書きの本文に読みを自動で付けます。原稿の <code>｜語句《よみ》</code> を優先し、原稿自体は変更しません。</p>
    <style>
    #bunko-ruby{max-width:1040px}
    #bunko-ruby .layout{display:grid;grid-template-columns:minmax(260px,1fr) minmax(360px,2fr);gap:24px;align-items:start;margin-top:20px}
    #bunko-ruby .card{margin:0;padding:18px 22px}
    #bunko-ruby h2{margin:0 0 16px}
    #bunko-ruby input[type=text]{width:100%;margin-top:5px}
    #bunko-ruby .preview{background:#f7f3ea;color:#252c33;text-align:center;padding:14px;min-height:36px;font:22px/1.8 serif;overflow-wrap:anywhere}
    #bunko-ruby td{vertical-align:middle;overflow-wrap:anywhere}
    #bunko-ruby .tools{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;margin-bottom:12px}
    #bunko-ruby .tools h2{margin:0}
    #bunko-ruby tr[hidden]{display:none}
    @media(max-width:850px){#bunko-ruby .layout{grid-template-columns:1fr}}
    </style>
    <div class="layout">
    <form class="card" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
    <h2><?php echo $id === 'new' ? '語句を追加' : '語句を編集'; ?></h2>
    <?php wp_nonce_field(bunko_ruby_nonce($rows)); ?>
    <input type="hidden" name="action" value="bunko_save_ruby">
    <input type="hidden" name="row" value="<?php echo esc_attr($id); ?>">
    <p><label>語句<input name="word" type="text" required maxlength="64" value="<?php echo esc_attr($row['word']); ?>" placeholder="青空文庫"></label></p>
    <p><label>読み<input name="reading" type="text" required maxlength="128" value="<?php echo esc_attr($row['reading']); ?>" placeholder="あおぞらぶんこ"></label></p>
    <p class="preview"><ruby><span></span><rt></rt></ruby></p>
    <p><label><input type="checkbox" name="enabled" value="1" <?php checked($row['enabled']); ?>> 自動でルビを付ける</label></p>
    <div class="tools">
    <?php submit_button($id === 'new' ? '辞書に追加' : '変更を保存', 'primary', 'submit', false); ?>
    <?php if ($id !== 'new'): ?>
    <a href="<?php echo esc_url($url); ?>">キャンセル</a>
    <button type="submit" class="button-link button-link-delete" name="remove" value="1" formnovalidate>削除</button>
    <?php endif; ?>
    </div>
    </form>
    <div>
    <div class="tools"><h2>登録語句（<?php echo count($rows); ?>件）</h2>
    <input type="search" aria-label="語句・読みを検索" placeholder="語句・読みを検索"></div>
    <table class="widefat striped"><thead><tr><th>語句</th><th>読み</th><th>状態</th><th>操作</th></tr></thead><tbody>
    <?php foreach ($rows as $i=>$entry): ?>
    <tr><td><strong><?php echo esc_html($entry['word']); ?></strong></td><td><?php echo esc_html($entry['reading']); ?></td>
    <td><?php echo $entry['enabled'] ? '有効' : '無効'; ?></td>
    <td><a href="<?php echo esc_url(add_query_arg('edit', $i, $url)); ?>">編集</a></td></tr>
    <?php endforeach; ?>
    </tbody></table>
    <p class="empty">該当する語句はありません。</p>
    <p class="description">英字は大文字と小文字を区別しません。同じ位置で複数の語句が一致した場合は長い語句を優先します。登録した語句と読みは公開ページにも送信されます。</p>
    </div></div></div>
    <script>
    (() => {
        const box = document.getElementById('bunko-ruby');
        const form = box.querySelector('form');
        const preview = () => {
            box.querySelector('ruby span').textContent = form.elements.word.value || '語句';
            box.querySelector('rt').textContent = form.elements.reading.value || 'よみ';
        };
        form.addEventListener('input', preview);
        preview();
        form.addEventListener('submit', e => {
            if (e.submitter?.name === 'remove' && !confirm('この語句を辞書から削除しますか？')) e.preventDefault();
        });
        const search = box.querySelector('[type=search]');
        const filter = () => {
            const q = search.value.trim().toLowerCase();
            box.querySelectorAll('tbody tr').forEach(tr => {
                tr.hidden = ![tr.cells[0], tr.cells[1]].some(cell => cell.textContent.toLowerCase().includes(q));
            });
            box.querySelector('.empty').hidden = !!box.querySelector('tbody tr:not([hidden])');
        };
        search.addEventListener('input', filter);
        filter();
    })();
    </script>
    <?php
}
