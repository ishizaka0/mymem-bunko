(() => {
  const el = id => document.getElementById(id);
  const paper = el('paper');
  if (!paper) return;
  function load(key) {
    try { return JSON.parse(localStorage.getItem('bunko.'+key)); } catch { return null; }
  }
  function save(key,value) {
    try { localStorage.setItem('bunko.'+key, JSON.stringify(value)); } catch {}
  }
  function local(url) {
    try { return new URL(url).origin === location.origin; } catch { return false; }
  }
  const last = load('last');
  if (el('resume') && local(last)) {
    el('resume').href = last;
    el('resume').hidden = false;
  }
  const prefs = load('prefs') || {};
  const fields = ['mode','size','spacing','font','tone'];
  const initial = paper.querySelector('article');
  const originalKey = paper.dataset.key;
  const source = initial.dataset.source;
  const story = el('bunko-text') ? JSON.parse(el('bunko-text').textContent) : null;
  const tocEntries = Array.from(document.querySelectorAll('#toc [data-chapter]'), button => ({
    key:button.dataset.chapter, name:button.textContent, url:button.href, button
  }));
  // Only this book's paragraphs are loaded. Other books use their chapter URLs.
  const library = tocEntries.filter(entry=>entry.button.closest('[data-active-book]'));
  library.forEach((entry,i)=>entry.ep=story?.[i]);
  const original = location.href.split('#')[0];
  const standalone = !story && !paper.hidden;
  let entries = standalone ? [{key:originalKey,name:initial.querySelector('h1').textContent,url:original,writing:paper.dataset.writing}] : library;
  let marks = load('marks') || {}, temporary = null;
  let current = entries.findIndex(x=>x.key===originalKey), first, end, active, remembered;
  const clamp = n => Math.max(0,Math.min(1,n || 0));
  const flow = () => el('mode').value === 'flow' && !!(story || temporary);
  let horizontal = false;
  const isHorizontal = i => (entries[i]?.ep?.writing || entries[i]?.writing) === 'horizontal';
  const sameAxis = i => !!entries[i] && isHorizontal(i) === horizontal;
  const extent = node => horizontal ? node.offsetHeight : node.offsetWidth;
  const viewport = () => horizontal ? paper.clientHeight : paper.clientWidth;
  const distance = () => horizontal ? paper.scrollTop : -paper.scrollLeft;
  const limit = () => Math.max(0,(horizontal ? paper.scrollHeight : paper.scrollWidth)-viewport());
  // Coordinates increase in reading order, from the top or from the right.
  const start = rect => horizontal ? rect.top : -rect.right;
  const length = rect => horizontal ? rect.height : rect.width;
  const offset = node => start(paper.getBoundingClientRect()) - start(node.getBoundingClientRect());
  const chapter = () => entries[current];
  const range = () => !flow() ? limit() : Math.max(0,extent(active)-(sameAxis(current+1) ? 0 : viewport()));
  const fraction = () => clamp(offset(active)/(range() || 1));
  function scrollBy(pixels) {
    if (horizontal) paper.scrollTop += pixels;
    else paper.scrollLeft -= pixels;
  }
  const move = pos => scrollBy(clamp(pos)*range()-offset(active));

  function icon(filled=true) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg','svg');
    svg.setAttribute('viewBox','0 0 16 20');
    svg.setAttribute('aria-hidden','true');
    svg.innerHTML = '<path d="M2 2h12v16l-6-4-6 4Z" stroke="currentColor" stroke-linejoin="round" stroke-width="1.6" fill="'+(filled?'currentColor':'none')+'"/>';
    return svg;
  }
  function showMark() {
    if (!active) return;
    const mark = marks[chapter().key];
    const here = mark && Math.abs(targetOffset(mark)-offset(active)) < 3;
    const label = here ? 'しおりを外す' : mark ? 'この位置にしおりを移す' : 'この位置にしおりを挟む';
    const btn = el('mark');
    if (btn.getAttribute('aria-label') === label) return;
    btn.setAttribute('aria-label', label);
    btn.setAttribute('aria-pressed', !!here);
    const text = document.createElement('span');
    text.textContent = here ? '栞あり' : mark ? '栞を移す' : 'しおり';
    btn.replaceChildren(icon(!!here),text);
  }
  // Keep an anchor in the visible paragraph as well as a fallback percentage.
  function position() {
    const children = Array.from(active.children);
    const edge = start(paper.getBoundingClientRect());
    const i = children.findIndex(c => {
      const rect = c.getBoundingClientRect();
      return start(rect)+length(rect) > edge;
    });
    const rect = children[i]?.getBoundingClientRect();
    return {pos:fraction(),i,dx:rect ? (edge-start(rect))/(length(rect) || 1) : 0,
      horizontal, width:extent(active), viewport:viewport(), flow:flow(), px:offset(active)};
  }
  function targetOffset(at) {
    if (!at || typeof at==='number') return clamp(at)*range();
    if (!!at.horizontal===horizontal && at.width===extent(active) && at.viewport===viewport()) {
      return Math.min(at.px, range());
    }
    const anchor = active.children[at.i];
    if (anchor) {
      const rect = anchor.getBoundingClientRect();
      return Math.max(0,Math.min(range(),at.dx*length(rect)+start(rect)-start(active.getBoundingClientRect())));
    }
    return clamp(at.pos)*range();
  }
  function place(at) {
    scrollBy(targetOffset(at)-offset(active));
  }
  el('mark').onclick = () => {
    const entry = chapter();
    if (el('mark').getAttribute('aria-pressed')==='true') delete marks[entry.key];
    else marks[entry.key] = {...position(),url:entry.url,name:entry.name};
    if (!temporary) save('marks',marks);
    showMark();
  };
  function pinLink(key,mark,short) {
    const link = document.createElement(temporary ? 'button':'a');
    link.className = 'pin-link';
    const percent = Math.round(mark.pos*100)+'%';
    link.title = mark.name+'　'+percent+' のしおりへ移動';
    link.setAttribute('aria-label',link.title);
    link.append(icon(), (short ? '' : mark.name+'　')+percent);
    if (!temporary) link.href = mark.url+'#bookmark';
    link.onclick = e => {
      const i = entries.findIndex(item=>item.key===key);
      if (i<0 || paper.hidden) return;
      e.preventDefault();
      link.closest('dialog').close();
      show(i,mark);
    };
    return link;
  }
  function listMarks() {
    const box = temporary ? el('ao-marks') : el('marks');
    box.replaceChildren();
    if (!temporary) marks = load('marks') || marks;
    for (const [key,mark] of Object.entries(marks)) {
      if (!temporary && !local(mark.url)) continue;
      if (!box.childElementCount) {
        const title = document.createElement('strong');
        title.textContent = 'しおり';
        box.append(title);
      }
      box.append(pinLink(key,mark,false));
    }
    for (const entry of temporary ? entries : tocEntries) {
      const btn = entry.button;
      if (btn.parentElement.classList.contains('pin-row')) btn.parentElement.replaceWith(btn);
      const mark = marks[entry.key];
      if (!mark || (!temporary && !local(mark.url))) continue;
      const row = document.createElement('div');
      row.className = 'pin-row';
      btn.replaceWith(row);
      row.append(btn,pinLink(entry.key,mark,true));
    }
  }
  function dialogOpen(id) {
    const dialog = el(id);
    const isToc = id==='toc' || id==='ao-toc';
    if (isToc) listMarks();
    const item = isToc && dialog.querySelector('[aria-current="page"]');
    const group = item && item.closest('details');
    if (group) group.open = true;
    dialog.showModal();
    if (!item) {
      dialog.scrollTop = 0;
      return;
    }
    // Center the chapter in the space below the sticky title, without moving the book.
    const headerHeight = dialog.querySelector('form').offsetHeight +
      (group ? group.querySelector('summary').offsetHeight : 0);
    const center = dialog.getBoundingClientRect().top + dialog.clientTop +
      (dialog.clientHeight + headerHeight) / 2;
    const rect = item.getBoundingClientRect();
    dialog.scrollTop += rect.top + rect.height / 2 - center;
  }
  document.querySelectorAll('[data-open]').forEach(btn=>btn.onclick=()=>dialogOpen(btn.dataset.open));
  document.querySelectorAll('dialog').forEach(d=>d.onclick=e=>{
    if (e.target===d && !d.matches(':hover')) d.close();
  });

  function render(i) {
    const entry = entries[i];
    const node = !temporary && entry.key===originalKey ? initial :
      window.BunkoText.render(entry.ep,i,temporary,temporary?'temporary':source);
    node.dataset.index=i;
    return node;
  }
  // In vertical-rl prepending moves existing columns to the left. Compensate
  // with their actual displacement, including any browser scroll anchoring.
  function extend() {
    if (!flow()) return;
    const margin = viewport()*1.5;
    while (sameAxis(first-1) && distance()<margin) {
      const before=offset(active);
      paper.prepend(render(--first));
      scrollBy(before-offset(active));
    }
    while (sameAxis(end+1) && limit()-distance()<margin) {
      paper.append(render(++end));
    }
  }
  function select(node) {
    active = node;
    current = Number(node.dataset.index);
    const entry=chapter();
    paper.dataset.key = entry.key;
    const heading = document.querySelector('header .heading');
    if (heading) heading.textContent=entry.heading || entry.name;
    if (entry.button) {
      const dialog = entry.button.closest('dialog');
      dialog.querySelectorAll('[aria-current=page]').forEach(a=>a.removeAttribute('aria-current'));
      entry.button.setAttribute('aria-current','page');
    }
    if (flow() && end===current && sameAxis(end+1)) paper.append(render(++end));
    if (!temporary && story) {
      if (location.href!==entry.url) history.replaceState(null,'',entry.url);
      document.title=entry.name+' ｜ '+entry.button.closest('details').querySelector('summary').textContent;
    }
    if (story || temporary) {
      for (const id of ['prev','next']) {
        const next=entries[current+(id==='next'?1:-1)];
        el(id).href=next?.url || (temporary ? '#paper' : document.querySelector('.brand').href);
      }
    }
  }
  function update() {
    if (!active || paper.hidden) return;
    if (flow()) {
      extend();
      let node=active;
      while (node.nextElementSibling && offset(node.nextElementSibling)>=-0.5) node=node.nextElementSibling;
      while (node.previousElementSibling && offset(node)<-0.5) node=node.previousElementSibling;
      if (node!==active) select(node);
    }
    const pos=fraction();
    remembered=pos;
    el('percent').value=Math.round(pos*100)+'%';
    el('progress').value=pos*1000;
    el('progress').disabled=!range();
    if (!temporary) {
      save(chapter().key,pos);
      save('last',chapter().url);
    }
    paper.classList.toggle('more',limit()-distance()>2);
    paper.classList.toggle('back',distance() > 2);
    showMark();
  }
  function show(i,at=0) {
    if (!entries[i]) return;
    first=end=i;
    horizontal=isHorizontal(i);
    paper.dataset.writing=horizontal ? 'horizontal' : 'vertical';
    paper.setAttribute('aria-label',horizontal ? '横書き本文' : '縦書き本文');
    el('progress').dir=horizontal ? 'ltr' : 'rtl';
    const footer=el('progress').parentElement;
    const left=horizontal ? el('prev') : el('next');
    const right=horizontal ? el('next') : el('prev');
    footer.prepend(left);
    footer.append(right);
    left.textContent=horizontal ? '← 戻る' : '← 次へ';
    right.textContent=horizontal ? '次へ →' : '戻る →';
    settings();
    paper.classList.toggle('flow',flow());
    const node=render(i);
    paper.replaceChildren(node);
    paper.scrollLeft=paper.scrollTop=0;
    select(node);
    extend();
    place(at);
    update();
  }
  function settings() {
    const style=document.body.style;
    style.setProperty('--size', el('size').value+'px');
    style.setProperty('--spacing',el('spacing').value);
    style.setProperty('--face',el('font').value==='serif'?'"Yu Mincho","Hiragino Mincho ProN",serif':'sans-serif');
    document.body.dataset.tone=el('tone').value;
    el('reading-help').textContent=horizontal
      ? '上下にスクロールして読めます。右矢印で先へ、左矢印で前へ移動します。'
      : '左矢印で先へ、右矢印で前へ。指で左右にスクロールできます。';
    el('mode-note').textContent=el('mode-row').hidden ? '' : flow()
      ? (horizontal ? '上下' : '左右')+'にスクロールして続けて読めます。書字方向が変わる章へは「次へ」「戻る」で移動します。'
      : '章の端で「次へ」「戻る」を押すと、前後の章に移ります。';
  }
  for (const id of fields) {
    if (prefs[id]) el(id).value=prefs[id];
    el(id).oninput=()=>{
      const at=position();
      prefs[id]=el(id).value;
      save('prefs',prefs);
      settings();
      if (id==='mode') show(current,at);
      else {place(at); update();}
    };
  }
  if (!paper.hidden) {
    const match=location.hash.match(/^#pos=([0-9.]+)$/);
    const at=location.hash==='#bookmark' ? marks[originalKey] : match ? Number(match[1]) : load(originalKey);
    if (match || location.hash==='#bookmark') history.replaceState(null,'',original);
    show(current,at);
  }
  for (const [i,entry] of library.entries()) {
    entry.button.onclick=e=>{
      if (!story || temporary || e.ctrlKey || e.metaKey || e.shiftKey) return;
      e.preventDefault();
      el('toc').close();
      show(i);
    };
  }
  window.addEventListener('bunko-open',e=>{
    temporary=e.detail;
    marks={};
    entries=window.BunkoText.temporary(temporary);
    entries.forEach((entry,i)=>entry.button.onclick=()=>{el('ao-toc').close();show(i);});
    show(0);
  });
  paper.addEventListener('scroll',update,{passive:true});
  window.addEventListener('resize',()=>{if (active) {move(remembered);update();}});
  el('progress').oninput=e=>{move(e.target.value/1000);update();};
  el('full').hidden=!document.fullscreenEnabled;
  el('full').onclick=()=>document.fullscreenElement ? document.exitFullscreen() : document.documentElement.requestFullscreen();
  function turn(forward) {
    const remaining=forward ? limit()-distance() : distance();
    if (remaining<2) {
      const i=current+(forward?1:-1);
      if (entries[i]) show(i,forward?0:1);
      else if (temporary) dialogOpen('ao-toc');
      else location.assign(el(forward?'next':'prev').href);
    } else {
      const line=parseFloat(getComputedStyle(active).lineHeight);
      scrollBy((forward?1:-1)*Math.max(line,viewport()-line*1.6));
    }
  }
  for (const id of ['next','prev']) el(id).onclick=e=>{e.preventDefault();turn(id==='next');};
  document.addEventListener('keydown',e=>{
    if (paper.hidden || document.querySelector('dialog[open]') || e.target.matches('input,textarea,select') || e.metaKey || e.altKey || e.ctrlKey) return;
    if (['ArrowLeft','ArrowRight','PageDown','PageUp'].includes(e.key)) {
      e.preventDefault();
      turn(e.key==='PageDown' || e.key===(horizontal ? 'ArrowRight' : 'ArrowLeft'));
    }
  });
  paper.addEventListener('wheel',e=>{
    if (!horizontal && !e.ctrlKey && Math.abs(e.deltaY)>Math.abs(e.deltaX)) {
      e.preventDefault();
      paper.scrollLeft-=e.deltaY*(e.deltaMode===1?30:1);
    }
  },{passive:false});
})();
