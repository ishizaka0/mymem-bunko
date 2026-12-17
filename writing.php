<?php
defined('ABSPATH') || exit;

const BUNKO_WRITING_TYPES = ['post', 'page', 'bunko_chapter'];

function bunko_writing_mode($id) {
    return get_post_meta($id, '_bunko_writing_mode', true) === 'horizontal' ? 'horizontal' : 'vertical';
}

add_action('init', function () {
    foreach (BUNKO_WRITING_TYPES as $type) {
        register_post_meta($type, '_bunko_writing_mode', [
            'type'=>'string', 'single'=>true, 'default'=>'vertical',
            'show_in_rest'=>['schema'=>['type'=>'string','enum'=>['vertical','horizontal']]],
            'revisions_enabled'=>post_type_supports($type,'revisions'),
            'auth_callback'=>function ($allowed, $key, $id) { return current_user_can('edit_post', $id); },
            'sanitize_callback'=>function ($value) { return $value === 'horizontal' ? 'horizontal' : 'vertical'; },
        ]);
    }
}, 20);

add_action('enqueue_block_editor_assets', function () {
    $screen = get_current_screen();
    if (!$screen || $screen->base !== 'post' || !in_array($screen->post_type, BUNKO_WRITING_TYPES, true)) return;
    wp_enqueue_script('bunko-writing-editor', get_theme_file_uri('writing-editor.js'),
        ['wp-plugins','wp-element','wp-data','wp-editor','wp-components'], '1.7.0', true);
});

add_action('add_meta_boxes', function ($type, $post) {
    if (!in_array($type, BUNKO_WRITING_TYPES, true) || get_current_screen()->is_block_editor()) return;
    add_meta_box('bunko-writing', '本文の書字方向', function ($post) {
        wp_nonce_field('bunko_writing_'.$post->ID, 'bunko_writing_nonce', false);
        foreach (['vertical'=>'縦書き（右から左へ）','horizontal'=>'横書き（上から下へ）'] as $value=>$label) {
            printf('<p><label><input type="radio" name="bunko_writing_mode" value="%s" %s> %s</label></p>',
                esc_attr($value), checked(bunko_writing_mode($post->ID), $value, false), esc_html($label));
        }
    }, $type, 'side', 'high');
}, 10, 2);

add_action('save_post', function ($id, $post) {
    if (!in_array($post->post_type, BUNKO_WRITING_TYPES, true) || wp_is_post_autosave($id) || wp_is_post_revision($id)
        || !isset($_POST['bunko_writing_nonce'], $_POST['bunko_writing_mode'])
        || !wp_verify_nonce($_POST['bunko_writing_nonce'], 'bunko_writing_'.$id)
        || !current_user_can('edit_post', $id)) return;
    $value = $_POST['bunko_writing_mode'];
    if (in_array($value, ['vertical','horizontal'], true)) update_post_meta($id, '_bunko_writing_mode', $value);
}, 10, 2);
