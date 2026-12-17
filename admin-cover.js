(() => {
    const el = id => document.getElementById('bunko-' + id);
    const field = el('cover-id');
    if (!field) return;
    const dialog = el('crop');
    const viewport = el('viewport');
    const photo = el('photo');
    const zoom = el('zoom');
    const apply = el('apply');
    const width = Number(dialog.dataset.width);
    const height = Number(dialog.dataset.height);
    let source, scale, x, y, drag, saving = false;
    const clamp = (v, max) => Math.max(0, Math.min(v, max));

    function setCover(image) {
        field.value = image?.id || 0;
        el('preview').src = image?.sizes?.medium?.url || image?.url || dialog.dataset.default;
        el('reset').hidden = !image;
        el('status').textContent = image ? '選択済みです。本を保存すると本棚に反映されます。' : '';
    }
    function draw() {
        x = clamp(x, source.width - width / scale);
        y = clamp(y, source.height - height / scale);
        photo.style.width = (100 * source.width * scale / width) + '%';
        photo.style.height = (100 * source.height * scale / height) + '%';
        photo.style.left = (-100 * x * scale / width) + '%';
        photo.style.top = (-100 * y * scale / height) + '%';
        el('quality').textContent = scale > 1.00001 ? '元の画素数より拡大するため、画像が粗くなる場合があります。' : '';
        el('percent').textContent = zoom.value + '%';
    }
    function center() {
        zoom.value = 100;
        scale = Math.max(width / source.width, height / source.height);
        x = (source.width - width / scale) / 2;
        y = (source.height - height / scale) / 2;
        draw();
    }
    zoom.oninput = () => {
        const next = Math.max(width / source.width, height / source.height) * zoom.value / 100;
        x += width * (1 / scale - 1 / next) / 2;
        y += height * (1 / scale - 1 / next) / 2;
        scale = next;
        draw();
    };
    viewport.onpointerdown = e => {
        if (saving || !e.isPrimary || e.button !== 0) return;
        viewport.setPointerCapture(e.pointerId);
        drag = {id:e.pointerId, left:e.clientX, top:e.clientY, x, y};
    };
    viewport.onpointermove = e => {
        if (drag?.id !== e.pointerId || saving) return;
        const factor = width / viewport.clientWidth / scale;
        x = drag.x - (e.clientX - drag.left) * factor;
        y = drag.y - (e.clientY - drag.top) * factor;
        draw();
    };
    viewport.onlostpointercapture = () => { drag = null; };
    viewport.onkeydown = e => {
        if (saving || !['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(e.key)) return;
        e.preventDefault();
        const step = (e.shiftKey ? 30 : 5) / scale;
        x += (Number(e.key === 'ArrowLeft') - Number(e.key === 'ArrowRight')) * step;
        y += (Number(e.key === 'ArrowUp') - Number(e.key === 'ArrowDown')) * step;
        draw();
    };
    el('center').onclick = center;
    el('cancel').onclick = () => dialog.close();
    dialog.oncancel = e => { if (saving) e.preventDefault(); };
    dialog.onkeydown = e => {
        if (e.key === 'Enter' && e.target.tagName !== 'BUTTON') e.preventDefault();
    };
    function busy(value) {
        saving = value;
        dialog.querySelectorAll('button,input').forEach(node => node.disabled = value);
        apply.textContent = value ? '切り抜き中…' : '切り抜いて使用';
    }
    apply.onclick = async () => {
        if (saving) return;
        busy(true);
        el('error').textContent = '';
        const w = Math.max(1, Math.min(source.width, Math.round(width / scale)));
        const h = Math.max(1, Math.min(source.height, Math.round(height / scale)));
        try {
            const image = await wp.ajax.post('crop-image', {
                id:source.id, nonce:source.nonces.edit, context:'bunko-cover',
                cropDetails:{
                    x1:clamp(Math.round(x), source.width - w),
                    y1:clamp(Math.round(y), source.height - h),
                    width:w, height:h, dst_width:width, dst_height:height
                }
            });
            if (!image?.id || image.width !== width || image.height !== height) throw new Error();
            setCover(image);
            dialog.close();
        } catch (error) {
            el('error').textContent = error?.message || '切り抜きに失敗しました。画像形式と編集権限をご確認ください。';
        } finally {
            busy(false);
        }
    };
    function choose(image) {
        if (!image.width || !image.height) {
            el('status').textContent = 'サイズを取得できません。別の画像を選択してください。';
            return;
        }
        if (image.width === width && image.height === height) return setCover(image);
        if (!image.nonces?.edit) {
            el('status').textContent = 'この画像を編集できません。編集権限のある画像を選んでください。';
            return;
        }
        source = image;
        el('source-size').textContent = image.width + ' × ' + image.height + ' px';
        el('error').textContent = '';
        apply.disabled = true;
        photo.onload = () => { apply.disabled = false; };
        photo.onerror = () => { el('error').textContent = '画像を読み込めませんでした。'; };
        photo.src = image.url;
        center();
        dialog.showModal();
    }
    el('reset').onclick = () => setCover(null);
    el('pick').onclick = () => {
        const frame = wp.media({title:'本棚の表紙画像', library:{type:'image'}, button:{text:'この画像を使う'}, multiple:false});
        frame.on('select', () => choose(frame.state().get('selection').first().toJSON()));
        frame.open();
    };
    if (field.form.id === 'addtag') {
        jQuery(document).ajaxSuccess((event, xhr, opts) => {
            if (new URLSearchParams(opts.data).get('action') === 'add-tag' && xhr.responseXML?.querySelector('term,tag')) {
                setCover(null);
                el('author').value = '';
            }
        });
    }
})();
