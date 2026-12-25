/* httpdocs/public/gt-wing/admin.js — 下書き、画像、掲載順と公開操作を管理します。 */
(() => {
  'use strict';
  const $ = (id) => document.getElementById(id);
  const { token, root } = $('wingAdmin').dataset;
  const state = JSON.parse($('wingData').textContent);
  const data = state.draft;
  const groups = {
    vehicles: '車種別ラインナップ',
    gallery: '装着写真',
    hero: 'メイン写真',
    series: '製品紹介',
  };
  const labels = {
    maker: 'メーカー',
    name: '車種名',
    model: '型式・補足',
    series: 'シリーズ',
    spec: '掲載仕様例',
    keywords: '検索キーワード',
    url: '製品ページURL',
    extraLabel: '別仕様のリンク名',
    extraUrl: '別仕様のURL',
    caption: '写真説明',
    alt: '代替テキスト',
    title: 'タイトル',
    description: '説明文',
    label: 'サイズ・仕様',
  };
  let group = 'vehicles',
    dirty = false;
  function el(tag, text, cls) {
    const n = document.createElement(tag);
    if (text) n.textContent = text;
    if (cls) n.className = cls;
    return n;
  }
  function button(text, fn, disabled = false) {
    const b = el('button', text);
    b.onclick = fn;
    b.disabled = disabled;
    return b;
  }
  function status(text, error = false) {
    $('wingStatus').textContent = text;
    $('wingStatus').classList.toggle('error', error);
  }
  function change() {
    dirty = true;
    status('未保存の変更があります');
  }
  window.addEventListener('beforeunload', (e) => {
    if (dirty) {
      e.preventDefault();
      e.returnValue = '';
    }
  });
  // 送信中は編集を止め、保存時に受け取った世代番号を次回の更新に使います。
  async function submit(action, image) {
    const body = new FormData();
    body.set('_csrf', token);
    body.set('action', action);
    if (image) body.set('image', image);
    else {
      body.set('data', JSON.stringify(data));
      body.set('revision', state.revision);
    }
    $('wingAdmin').inert = true;
    status('処理中…');
    try {
      const r = await fetch(location.pathname, { method: 'POST', body });
      if (r.redirected) throw Error('ログインし直してください。');
      if (r.status === 419) throw Error('セッションが切れました。画面を再読み込みしてください。');
      const result = await r.json();
      if (!r.ok || result.error) throw Error(result.error || '保存できませんでした。');
      return result;
    } finally {
      $('wingAdmin').inert = false;
    }
  }
  async function save(preview, publish) {
    if (publish && !confirm('現在の編集内容を公開しますか？')) return;
    try {
      const result = await submit(publish ? 'publish' : 'draft');
      state.revision = result.revision;
      dirty = false;
      status(publish ? '公開版に反映しました' : '下書きを保存しました');
      if (preview) {
        $('wingDialog').querySelector('iframe').src = location.pathname.replace(/\/$/, '') + '/preview';
        $('wingDialog').showModal();
      }
    } catch (e) {
      status(e.message, true);
    }
  }
  $('saveWing').onclick = () => save(false, false);
  $('previewWing').onclick = () => save(true, false);
  $('publishWing').onclick = () => save(false, true);
  $('closeWing').onclick = () => $('wingDialog').close();
  // 選択したタブに合わせて編集欄を組み立て、移動後の項目を開き直します。
  function draw(open) {
    const tabs = $('wingTabs'),
      list = $('wingList');
    tabs.replaceChildren();
    list.replaceChildren();
    for (const [k, title] of Object.entries(groups)) {
      const tab = button(title + (data[k].length ? ' (' + data[k].length + ')' : ''), () => {
        group = k;
        draw();
      });
      if (k === group) tab.className = 'active';
      tabs.append(tab);
    }
    const items = group === 'hero' ? [data.hero] : data[group];
    const car = group === 'vehicles';
    if (car || group === 'gallery')
      tabs.append(
        button(car ? '＋ 車種を追加' : '＋ 写真を追加', () => {
          const item = {
            id: (car ? 'v' : 'g') + Date.now(),
            visible: true,
            maker: '',
            name: '',
            url: '',
          };
          Object.assign(
            item,
            car
              ? { model: '', series: '3D', spec: '', keywords: '', extraLabel: '', extraUrl: '' }
              : { image: '', alt: '', caption: '', pending: false },
          );
          items.push(item);
          change();
          draw(item);
        }),
      );
    items.forEach((item, i) => {
      const row = el('details'),
        head = el('summary'),
        name = el('span'),
        fields = el('div', '', 'fields');
      const refresh = () =>
        (name.textContent =
          i +
          1 +
          '　' +
          (item.visible === false ? '【非表示】' : '') +
          [item.maker, item.name || item.title || item.alt || '新規登録', item.series]
            .filter(Boolean)
            .join('　'));
      refresh();
      row.append(head, fields);
      list.append(row);
      if ('image' in item) {
        const photo = el('img');
        const update = () => {
          photo.hidden = !item.image;
          if (item.image) photo.src = root + item.image;
        };
        update();
        head.append(photo);
        const field = el('label', '画像を選択（JPEG・PNG・WebP）', 'wide'),
          file = el('input');
        file.type = 'file';
        file.accept = 'image/jpeg,image/png,image/webp';
        file.onchange = async () => {
          if (!file.files.length) return;
          try {
            item.image = (await submit('image', file.files[0])).image;
            update();
            change();
          } catch (e) {
            file.value = '';
            status(e.message, true);
          }
        };
        field.append(file);
        fields.append(field);
      }
      head.append(name);
      for (const [key, text] of Object.entries(labels)) {
        if (!(key in item)) continue;
        const field = el(
          'label',
          text,
          ['url', 'extraUrl', 'caption', 'description', 'keywords'].includes(key) ? 'wide' : '',
        );
        const input = el(key === 'series' ? 'select' : 'input');
        if (key === 'series')
          for (const v of ['3D', 'Edition-S', '3D / Edition-S']) input.add(new Option(v, v));
        input.value = item[key];
        input.maxLength = 2000;
        input.oninput = () => {
          item[key] = input.value;
          refresh();
          change();
        };
        field.append(input);
        fields.append(field);
      }
      if ('visible' in item) {
        const actions = el('div', '', 'actions');
        function check(key, text) {
          const box = el('input'),
            label = el('label', text);
          box.type = 'checkbox';
          box.checked = item[key];
          box.onchange = () => {
            item[key] = box.checked;
            refresh();
            change();
          };
          label.prepend(box);
          actions.append(label);
        }
        check('visible', '表示する');
        if (!car) {
          item.pending ??= item.caption.includes('差し替え');
          check('pending', '写真差替予定');
        }
        function move(step) {
          items.splice(i, 1);
          items.splice(i + step, 0, item);
          change();
          draw(item);
        }
        actions.append(
          button('↑ 上へ', () => move(-1), !i),
          button('↓ 下へ', () => move(1), i === items.length - 1),
          button('削除', () => {
            if (confirm('「' + item.name + '」を一覧から削除しますか？')) {
              items.splice(i, 1);
              change();
              draw();
            }
          }),
        );
        fields.append(actions);
      }
      if (open === item) {
        row.open = true;
        requestAnimationFrame(() => row.scrollIntoView({ block: 'center' }));
      }
    });
  }
  draw();
})();
