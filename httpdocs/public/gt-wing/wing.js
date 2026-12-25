/* httpdocs/public/gt-wing/wing.js — 製品一覧と装着例を表示し、検索条件を適用します。 */
'use strict';

const data = window.GT_WING_DATA;

const $ = (id) => document.getElementById(id);

function el(tag, cls, text) {
  const n = document.createElement(tag);
  if (cls) n.className = cls;
  if (text != null) n.textContent = text;
  return n;
}
function official(url) {
  if (!url) return null;
  try {
    const u = new URL(url);
    return !u.port &&
      u.protocol === 'https:' &&
      /^(www\.)?aero-tech\.co\.jp$/i.test(u.hostname) &&
      !u.username &&
      !u.password
      ? u.href
      : null;
  } catch {
    return null;
  }
}
// 管理画面と同じ形式の画像パスだけを使用します。
function imageUrl(url) {
  return /^(?:images\/[\w-]+|\.\.\/uploads\/gt-wing\/\d{4}\/\d{2}\/[a-z0-9-]+)\.(jpg|jpeg|png|webp)$/i.test(
    url,
  )
    ? url
    : null;
}
function link(url, cls, label) {
  let n = el('a', cls, label),
    u = official(url);
  if (u) {
    n.href = u;
    n.target = '_blank';
    n.rel = 'noopener';
  }
  return n;
}
function img(item) {
  let i = el('img');
  const src = imageUrl(item.image);
  if (src) i.src = src;
  i.alt = item.alt || item.name || '';
  i.loading = 'lazy';
  return i;
}
// 車種と装着写真の公開設定は独立しているため、それぞれ表示対象を判定します。
function render() {
  const vehicles = data.vehicles.filter((v) => v.visible === true);
  const visibleGallery = data.gallery.filter((g) => g.visible === true);
  const names = new Map(visibleGallery.map((g) => [g.id, g.name]));
  let hero = $('heroImage');
  hero.src = imageUrl(data.hero.image) || '';
  hero.alt = data.hero.alt;
  $('heroCaption').textContent = data.hero.caption;

  for (const s of data.series) {
    const a = el('article'),
      d = el('div');
    a.append(img(s), d);
    d.append(el('h3', '', s.title), el('p', '', s.description), el('span', 'label', s.label));
    $('seriesCards').append(a);
  }
  let i = 0;
  for (const v of vehicles) {
    const tr = el('tr');
    tr.dataset.maker = v.maker;
    tr.dataset.series = v.series;
    tr.dataset.search = norm(
      [v.maker, v.name, v.model, v.spec, v.series, names.get('g' + v.id.slice(1)), v.keywords].join(' '),
    );
    const a = el('td', 'num', String(++i).padStart(2, '0')),
      b = el('td'),
      c = el('td'),
      d = el('td', '', v.spec),
      e = el('td');
    b.append(el('strong', '', v.name), el('small', '', v.model));
    c.append(el('span', 'badge', v.series));
    e.append(link(v.url, 'detail', '車種別製品ページ ↗'));
    if (v.extraUrl) e.append(link(v.extraUrl, 'sub', v.extraLabel || '別仕様 →'));
    tr.append(a, b, c, d, e);
    $('rows').append(tr);
  }
  for (const m of [...new Set(vehicles.map((v) => v.maker))].sort()) {
    let o = el('option', '', m);
    o.value = m;
    $('maker').append(o);
  }

  const clean = (text) => text.replace('（専用写真は後日差し替え）', '');
  for (const g of visibleGallery) {
    const a = link(g.url, 'gallerycard', ''),
      d = el('div');
    d.append(el('strong', '', g.name));

    a.title = clean(g.caption);

    a.append(img({ ...g, alt: clean(g.alt || g.name) }), d);
    $('galleryCards').append(a);
  }
  const pending = visibleGallery
    .filter((g) => g.pending ?? g.caption.includes('差し替え'))
    .map((g) => g.name);
  $('galleryNote').textContent =
    '※ 車種別写真 ' +
    visibleGallery.length +
    'カット。' +
    (pending.length ? pending.join('・') + 'は共通製品の参考写真です。' : '') +
    '詳細は車種別製品ページでご確認ください。';
}
// 全角・半角、英字の大小、型式のハイフンの違いを吸収します。
const norm = (v) =>
  String(v || '')
    .normalize('NFKC')
    .toLowerCase()
    .replace(/[\s・／/ー-]/g, '');

// キーワード、メーカー、シリーズの全条件を満たす行だけを表示します。
function draw() {
  const q = norm($('search').value.trim());
  let n = 0;
  for (const r of $('rows').querySelectorAll('tr')) {
    const yes =
      (!q || r.dataset.search.includes(q)) &&
      (!$('maker').value || r.dataset.maker === $('maker').value) &&
      (!$('seriesSelect').value || r.dataset.series.includes($('seriesSelect').value));
    r.hidden = !yes;
    if (yes) n++;
  }
  $('count').textContent = n + ' 車種区分' + (n ? '' : '（該当なし。条件を変更してください）');
}
render();
for (const k of ['search', 'maker', 'seriesSelect']) $(k).addEventListener('input', draw);
draw();

$('reset').onclick = () => {
  for (const key of ['search', 'maker', 'seriesSelect']) $(key).value = '';

  draw();

  $('search').focus();
};
