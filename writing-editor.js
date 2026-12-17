(() => {
  const { createElement: h } = wp.element;
  const { PluginDocumentSettingPanel } = wp.editor;
  function WritingPanel() {
    const mode = wp.data.useSelect(select =>
      select('core/editor').getEditedPostAttribute('meta')?._bunko_writing_mode || 'vertical', []);
    const { editPost } = wp.data.useDispatch('core/editor');
    return h(PluginDocumentSettingPanel, { name:'direction', title:'本文の書字方向', initialOpen:true },
      h(wp.components.RadioControl, {
        label:'読書画面の表示', selected:mode,
        options:[
          {label:'縦書き（右から左へ）', value:'vertical'},
          {label:'横書き（上から下へ）', value:'horizontal'}
        ],
        onChange: value => editPost({meta:{_bunko_writing_mode:value}})
      }));
  }
  wp.plugins.registerPlugin('bunko-writing', { render:WritingPanel });
})();
