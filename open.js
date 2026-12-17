(() => {
  const el = id => document.getElementById(id);
  const modal = el('bookshelf');
  if (!modal) return;
  const {catalog, loadAozoraBook, parseTextFile} = window.BunkoParser;
  const select = el('ao-book'), read = el('ao-read'), drop = el('ao-drop'), file = el('ao-file');
  const error = el('ao-error'), source = el('ao-source');
  for (const group of ['昔話','童話','文学作品']) {
    const section = document.createElement('optgroup');
    section.label = group;
    for (const book of catalog.filter(b => b.group === group)) {
      section.append(new Option(book.title + ' — ' + book.author, book.id));
    }
    select.append(section);
  }
  select.value = 'momotaro';
  select.onchange = () => {
    error.textContent = '';
    const book = catalog.find(b => b.id === select.value);
    source.hidden = !book;
    if (book) {
      source.href = book.cardUrl;
      source.textContent = '出典：青空文庫「' + book.title + '」';
    }
    el('ao-help').textContent = book ? '選んだ作品の全文を、ルビ付きで開きます。' : '文庫の標準作品を開きます。';
  };
  select.onchange();
  let pending;
  function busy(value) {
    for (const item of [select,read,file,drop]) item.disabled = value;
    read.textContent = value ? '読込中…' : '取り込む';
  }
  modal.addEventListener('close', () => {
    pending?.abort();
    pending = null;
    busy(false);
    error.textContent = '';
    drop.classList.remove('dragging');
  });
  async function openWork(getWork) {
    if (pending) return;
    const ctrl = pending = new AbortController();
    busy(true);
    error.textContent = '';
    try {
      const book = await getWork(ctrl.signal);
      if (ctrl.signal.aborted || !modal.open) return;
      if (!book.episodes.length) throw Error('本文がありません。');
      window.dispatchEvent(new CustomEvent('bunko-open', {detail:book}));
      modal.close();
      el('paper').focus({preventScroll:true});
    } catch (e) {
      if (!ctrl.signal.aborted) error.textContent = e.message || '作品を開けませんでした。';
    } finally {
      if (ctrl === pending) { pending = null; busy(false); }
    }
  }
  read.onclick = () => {
    if (select.value === 'standard') return location.assign(modal.dataset.standard);
    openWork(signal => loadAozoraBook(select.value, signal));
  };
  function openFile(f) {
    if (!f) return;
    openWork(async () => {
      if (!/\.(md|markdown|txt)$/i.test(f.name)) throw Error('.md、.markdown、.txt のファイルを選んでください。');
      const buffer = await f.arrayBuffer();
      if (!buffer.byteLength) throw Error('空のファイルです。');
      return parseTextFile(buffer, f.name);
    });
  }
  file.onchange = () => { openFile(file.files[0]); file.value = ''; };
  drop.onclick = () => file.click();
  drop.ondragover = e => { e.preventDefault(); drop.classList.add('dragging'); };
  drop.ondragleave = () => drop.classList.remove('dragging');
  drop.ondrop = e => {
    e.preventDefault();
    drop.classList.remove('dragging');
    openFile(e.dataTransfer.files[0]);
  };

  // Local text is never parsed as HTML, including headings and ruby readings.
  function make(tag, text, cls) {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text) node.textContent = text;
    return node;
  }
  const rules = JSON.parse(el('bunko-ruby-rules')?.textContent || '[]');
  const readings = new Map(rules.map(([,word,reading]) => [word,reading]));
  const dictionary = rules.length && new RegExp(
    String.raw`｜[^｜《》\n]+《[^《》\n]+》|(` + rules.map(([pattern]) => pattern).join('|') + ')', 'gi'
  );
  function typeset(parent, text, horizontal) {
    if (dictionary && parent.localName !== 'ruby') {
      text = text.replace(dictionary, (match, word) => {
        const reading = word && readings.get(word.toLowerCase());
        return reading ? '｜' + word + '《' + reading + '》' : match;
      });
    }
    let cursor = 0;
    for (const m of text.matchAll(/｜([^｜《》\n]+)《([^《》\n]+)》|[a-zA-Z]+|[0-9][.][0-9](?![0-9]|[.][0-9])|[0-9０-９]{1,3}(?:[,，][0-9０-９]{3})+(?![0-9０-９])|[0-9０-９]+/gu)) {
      parent.append(text.slice(cursor,m.index));
      const word = m[0];
      if (m[1]) {
        const ruby = make('ruby');
        typeset(ruby,m[1],horizontal);
        ruby.append(make('rt',m[2]));
        parent.append(ruby);
      } else if (horizontal) {
        parent.append(word);
      } else if (/^[0-9][.][0-9]$/.test(word)) {
        parent.append(make('span',word,'tcy'));
      } else if (/[,，]/u.test(word)) {
        parent.append(make('span',word.replace(/[,，]/gu,''),'grouped-number'));
      } else if (/^[0-9０-９]{4}$/u.test(word)) {
        const year = make('span','','year');
        year.append(make('span',word.slice(0,2),'tcy'),make('span',word.slice(2),'tcy'));
        parent.append(year);
      } else parent.append(make('span',word,/^[0-9０-９]{1,2}$/u.test(word)?'tcy':'latin'));
      cursor = m.index + word.length;
    }
    parent.append(text.slice(cursor));
  }
  const clean = text => text.replace(/｜([^《]+)《[^》]*》/gu,'$1');
  const label = episode => [episode.title,episode.subtitle].filter(Boolean).join('　');
  window.BunkoText = {
    temporary(book) {
      const paper = el('paper'), toc = el('ao-toc'), links = el('ao-chapters');
      document.body.classList.remove('library');
      document.body.classList.add('reading','temporary');
      paper.hidden = document.querySelector('footer.bar').hidden = false;
      const brand = document.querySelector('.brand');
      const exit = () => location.reload();
      brand.textContent = '← 一時表示を終了';
      brand.href = location.href;
      brand.onclick = e => { e.preventDefault(); exit(); };
      toc.querySelector('.ao-return').onclick = exit;
      document.querySelector('nav [data-open=toc],nav [data-open=ao-toc]').dataset.open = 'ao-toc';
      toc.querySelector('h2').textContent = clean(book.title);
      toc.querySelector('p').textContent = clean(book.author);
      links.replaceChildren();
      el('mode-row').hidden = false;
      const heading = document.querySelector('.heading') || make('span','','heading');
      brand.after(heading);
      return book.episodes.map((ep,i) => {
        const button = make('button', clean(label(ep)));
        links.append(button);
        return {key:'temp-'+i, name:button.textContent, button, ep,
          heading:clean(book.title)+'　'+(i+1)+' / '+book.episodes.length};
      });
    },
    render(ep,i,book,source) {
      const article = make('article'), title = make('h1'), by = make('small');
      article.lang = 'ja';
      article.dataset.source = source;
      const horizontal = ep.writing === 'horizontal';
      typeset(by,book ? book.author : ep.part,horizontal);
      title.append(by);
      typeset(title, book && i === 0 ? book.title : label(ep),horizontal);
      article.append(title);
      if (book && i === 0 && ep.title !== '本文') {
        const sub = make('h2');
        typeset(sub,label(ep),horizontal);
        article.append(sub);
      }
      for (const text of ep.paragraphs) {
        if (text.startsWith('\uE002')) {
          article.append(make('pre',text.slice(text.indexOf('\n')+1)));
          continue;
        }
        const p = make(text.startsWith('\uE000') ? 'blockquote' : 'p');
        typeset(p,text.replace(/^[\uE000\uE001]/,''),horizontal);
        article.append(p);
      }
      return article;
    }
  };
})();
