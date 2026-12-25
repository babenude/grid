<?php
// Password config.php mein hai, jo GitHub par upload nahi hota
if (is_file(__DIR__ . '/config.php')) require __DIR__ . '/config.php';
defined('ADMIN_USER') || define('ADMIN_USER', 'admin');
defined('ADMIN_PASSWORD') || define('ADMIN_PASSWORD', 'CHANGE_ME');
const DATA_FILE = __DIR__ . '/grid-data.json';

session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
$_SESSION['csrf'] ??= bin2hex(random_bytes(16));

function load() {
  $d = is_file(DATA_FILE) ? json_decode(file_get_contents(DATA_FILE), true) : null;
  $d = $d ?: ['size' => 100, 'items' => []];
  $d['site'] = ($d['site'] ?? []) + ['name' => 'Pixel Grid', 'footer' => 'Images are shown with the permission of their owners.', 'bg' => '#17224d', 'accent' => '#ffd23f'];
  return $d;
}
function out($x, $code = 200) {
  http_response_code($code);
  header('Content-Type: application/json');
  header('Cache-Control: no-store');
  exit(json_encode($x));
}
function webUrl($u) { return preg_match('~^https?://[^\s]+$~i', $u) === 1; }

function direct($u) {
  if (preg_match('~drive\.google\.com/(?:file/d/|open\?id=)([\w-]+)~', $u, $m)) return 'https://drive.google.com/thumbnail?sz=w1000&id=' . $m[1];
  if (str_contains($u, 'dropbox.com')) return preg_replace('~([?&])dl=0~', '$1raw=1', $u);
  return $u;
}
function txt($k, $n = 200) { return substr(trim($_POST[$k] ?? ''), 0, $n); }
function spot($d, $w) {
  for ($y = 0; $y + $w <= $d['size']; $y++)
    for ($x = 0; $x + $w <= $d['size']; $x++) {
      foreach ($d['items'] as $i)
        if ($x < $i['x'] + $i['w'] && $x + $w > $i['x'] && $y < $i['y'] + $i['w'] && $y + $w > $i['y']) { $x = $i['x'] + $i['w'] - 1; continue 2; }
      return [$x, $y];
    }
  return null;
}
if (isset($_GET['data'])) out(load());

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) out(['error' => 'Page reload karein'], 403);
  $a = $_POST['action'] ?? '';
  if ($a === 'login') {
    sleep(1);
    if (ADMIN_PASSWORD === 'CHANGE_ME' || strlen(ADMIN_PASSWORD) < 8) out(['error' => 'Pehle config.php mein password set karein'], 403);
    if (!hash_equals(ADMIN_USER, $_POST['username'] ?? '') || !hash_equals(ADMIN_PASSWORD, $_POST['password'] ?? '')) out(['error' => 'Galat username ya password'], 403);
    session_regenerate_id(true);
    $_SESSION['admin'] = true;
    out(['ok' => 1]);
  }
  if (empty($_SESSION['admin'])) out(['error' => 'Login karein'], 403);
  if ($a === 'logout') { $_SESSION = []; session_destroy(); out(['ok' => 1]); }

  $lock = fopen(DATA_FILE . '.lock', 'c');
  flock($lock, LOCK_EX);
  $d = load();
  if ($a === 'size') {
    $d['size'] = max(10, min(1000, (int)($_POST['size'] ?? 100)));
  } elseif ($a === 'add') {
    $urls = preg_split('~\R~', trim($_POST['url'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
    if (count($urls) > 500) out(['error' => 'Ek baar mein zyada se zyada 500 links'], 400);
    $link = txt('link', 2000);
    $w = max(1, min(100, (int)($_POST['w'] ?? 1)));
    $fixed = count($urls) === 1 && ($_POST['x'] ?? '') !== '' && ($_POST['y'] ?? '') !== '';
    if (!$urls || ($link !== '' && !webUrl($link))) out(['error' => 'Sahi link daalein'], 400);
    foreach ($urls as $n => $line) {
      [$url, $t, $c] = array_pad(array_map('trim', explode('|', $line, 3)), 3, '');
      if (!webUrl($url)) out(['error' => 'Line ' . ($n + 1) . ' ka link sahi nahi hai. Kuch bhi save nahi hua'], 400);
      if (in_array(direct($url), array_column($d['items'], 'url'), true)) continue;
      if ($fixed) {
        $x = (int)$_POST['x'] - 1; $y = (int)$_POST['y'] - 1;
        if ($x < 0 || $y < 0 || $x + $w > $d['size'] || $y + $w > $d['size']) out(['error' => 'Image grid ke bahar ja rahi hai'], 400);
        foreach ($d['items'] as $i)
          if ($x < $i['x'] + $i['w'] && $x + $w > $i['x'] && $y < $i['y'] + $i['w'] && $y + $w > $i['y']) out(['error' => 'Is jagah pehle se image hai'], 400);
      } else {
        $s = spot($d, $w);
        if (!$s) out(['error' => 'Grid mein jagah nahi, grid badhayein'], 400);
        [$x, $y] = $s;
      }
      $d['items'][] = ['id' => bin2hex(random_bytes(6)), 'x' => $x, 'y' => $y, 'w' => $w, 'url' => direct($url), 'link' => $link, 'title' => $t !== '' ? substr($t, 0, 200) : txt('title'), 'cats' => $c !== '' ? substr($c, 0, 200) : txt('cats'), 'added' => time()];
    }
  } elseif ($a === 'edit') {
    foreach ($d['items'] as &$i)
      if ($i['id'] === ($_POST['id'] ?? '')) { $i['title'] = txt('title'); $i['cats'] = txt('cats'); }
    unset($i);
  } elseif ($a === 'site') {
    foreach (['name', 'footer'] as $k) $d['site'][$k] = txt($k, 500);
    foreach (['bg', 'accent'] as $k)
      if (preg_match('~^#[0-9a-f]{6}$~i', $_POST[$k] ?? '')) $d['site'][$k] = $_POST[$k];
  } elseif ($a === 'delete') {
    $d['items'] = array_values(array_filter($d['items'], fn($i) => $i['id'] !== ($_POST['id'] ?? '')));
  }
  if (file_put_contents(DATA_FILE, json_encode($d), LOCK_EX) === false) out(['error' => 'Save nahi hua: folder ki write permission check karein'], 500);
  out($d);
}
$control = defined('CONTROL');
$admin = $control && !empty($_SESSION['admin']);
$showLogin = $control && !$admin;
?>
<!doctype html>
<html lang="hi-Latn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pixel Grid</title>
<style>
*{box-sizing:border-box}
html,body{height:100%;margin:0}
body{display:flex;flex-direction:column;font:15px system-ui,sans-serif;background:#17224d;color:#fff}
header,#panel{display:flex;flex-wrap:wrap;gap:8px;align-items:center;padding:10px}
h1{font-size:18px;margin:0 auto 0 0}
input,button{font:inherit;padding:7px 10px;border:0;border-radius:4px}
button{background:#ffd23f;color:#17224d;cursor:pointer}
input[type=number]{width:90px}
input[type=url]{flex:1;min-width:180px}
canvas{flex:1;min-height:0;width:100%;touch-action:none;cursor:grab}
#msg{padding:0 10px 6px;min-height:1.4em}
[hidden]{display:none!important}
#list{list-style:none;margin:0;padding:10px;overflow:auto}
#list li{display:flex;gap:10px;align-items:center;padding:6px 0;overflow-wrap:anywhere}
#list img{width:40px;height:40px;object-fit:cover}
header a{color:var(--a)}button{background:var(--a)}
textarea{font:inherit;flex:1;min-width:220px;border-radius:4px}
footer{padding:10px;text-align:center}
dialog{max-width:min(90vw,480px);border:0;border-radius:8px}dialog img{max-width:100%;max-height:60vh}
</style>
</head>
<body>
<header><h1 id="name">Pixel Grid</h1>
<?php if ($control): ?><a href="index.php" target="_blank">Pixel sheet dekhein</a>
<?php else: ?><input type="search" id="q" placeholder="Title ya category khojein" aria-label="Search"><button data-z="1.5" aria-label="Zoom in">+</button><button data-z="0.67" aria-label="Zoom out">−</button><button id="max">Max zoom</button><button id="fit">Poora grid</button><?php endif; ?>
</header>
<?php if ($admin): ?>
<div id="panel">
  <form id="sizeF"><input type="number" name="size" min="10" max="1000" required> <button>Grid size badlein</button></form>
  <button id="less">Grid ghatayein</button><button id="more">Grid badhayein</button>
</div>
<form id="addF"><div id="panel">
  <textarea name="url" rows="3" placeholder="Har line: link | title | category (title aur category optional)" required></textarea>
  <label>TXT/CSV file <input type="file" id="bulk" accept=".txt,.csv"></label><span id="count"></span>
  <input name="title" placeholder="Title"><input name="cats" placeholder="Categories (comma se alag)">
  <input type="url" name="link" placeholder="Click par khulne wala link (optional)">
  <input type="number" name="x" placeholder="Column (auto)" min="1">
  <input type="number" name="y" placeholder="Row (auto)" min="1">
  <input type="number" name="w" value="1" min="1" max="100" title="Kitne square chaudi">
  <button>Live karein</button><button type="button" id="logout">Logout</button>
</div></form>
<?php elseif ($showLogin): ?>
<form id="loginF"><div id="panel"><input name="username" placeholder="Username" autocomplete="username" required><input type="password" name="password" placeholder="Admin password" required><button>Login</button></div></form>
<?php endif; ?>
<?php if ($control): ?><div id="msg" role="status"></div><?php else: ?><div id="msg" role="status" hidden></div><?php endif; ?>
<?php if ($admin): ?><form id="siteF"><div id="panel"><input name="name" placeholder="Site name"><input name="footer" placeholder="Footer text"><label>Background <input type="color" name="bg"></label><label>Button <input type="color" name="accent"></label><button>Site save karein</button></div></form>
<div id="panel"><input type="search" id="flt" placeholder="Images mein khojein"><button type="button" id="csv">CSV download</button></div>
<ul id="list"></ul><?php endif; ?>
<canvas id="c"<?= $control ? ' hidden' : '' ?>></canvas>
<?php if (!$control): ?><footer><span id="foot"></span></footer>
<dialog id="pop"><img id="pImg" alt=""><h2 id="pT"></h2><p id="pC"></p><p><a id="pL" target="_blank" rel="noopener">Link kholein</a></p><form method="dialog"><button>Band karein</button></form></dialog><?php endif; ?>
<script>
const CSRF = <?= json_encode($_SESSION['csrf']) ?>, ADMIN = <?= $admin ? 'true' : 'false' ?>;
const $ = s => document.querySelector(s), c = $('#c'), g = c.getContext('2d');
let data = {size:100, items:[]}, s = 1, ox = 0, oy = 0, queued = false;
const imgs = new Map(), pts = new Map();
let moved = 0;

const match = (i, q) => !q || `${i.title||''} ${i.cats||''}`.toLowerCase().includes(q.toLowerCase());
function draw() {
  if (queued) return;
  queued = true;
  requestAnimationFrame(() => {
    queued = false;
    const r = devicePixelRatio || 1, W = c.clientWidth, H = c.clientHeight, n = data.size;
    c.width = W * r; c.height = H * r;
    g.setTransform(r,0,0,r,0,0);
    g.fillStyle = '#eef1f8'; g.fillRect(ox, oy, n*s, n*s);
    for (const i of data.items) {
      if (i.x + i.w > n || i.y + i.w > n) continue;
      const x = ox + i.x*s, y = oy + i.y*s, z = i.w*s;
      if (x > W || y > H || x+z < 0 || y+z < 0) continue;
      let m = imgs.get(i.url);
      if (!m) { m = new Image(); m.onload = draw; m.src = i.url; imgs.set(i.url, m); }
      g.globalAlpha = match(i, $('#q')?.value) ? 1 : .12;
      if (m.complete && m.naturalWidth) g.drawImage(m, x, y, z, z);
      else { g.fillStyle = '#ff6b6b'; g.fillRect(x, y, z, z); }
    }
    g.globalAlpha = 1;
    if (s >= 6) {
      g.strokeStyle = '#c3cadd'; g.beginPath();
      for (let k = Math.max(0, Math.floor(-ox/s)); k <= n && ox+k*s <= W; k++) { g.moveTo(ox+k*s, oy); g.lineTo(ox+k*s, oy+n*s); }
      for (let k = Math.max(0, Math.floor(-oy/s)); k <= n && oy+k*s <= H; k++) { g.moveTo(ox, oy+k*s); g.lineTo(ox+n*s, oy+k*s); }
      g.stroke();
    }
  });
}
function fit() {
  s = Math.min(c.clientWidth, c.clientHeight) / data.size * .96;
  ox = (c.clientWidth - data.size*s)/2; oy = (c.clientHeight - data.size*s)/2; draw();
}
function zoom(f, x = c.clientWidth/2, y = c.clientHeight/2) {
  const t = Math.max(.2, Math.min(4000, s*f));
  ox = x - (x-ox)*t/s; oy = y - (y-oy)*t/s; s = t; draw();
}
const pos = e => { const b = c.getBoundingClientRect(); return {x:e.clientX-b.left, y:e.clientY-b.top}; };
const hit = p => { const x = (p.x-ox)/s, y = (p.y-oy)/s;
  return {x:Math.floor(x), y:Math.floor(y), item:data.items.find(i => x>=i.x && x<i.x+i.w && y>=i.y && y<i.y+i.w)}; };

c.onwheel = e => { e.preventDefault(); const p = pos(e); zoom(e.deltaY < 0 ? 1.2 : 1/1.2, p.x, p.y); };
c.onpointerdown = e => { c.setPointerCapture(e.pointerId); if (!pts.size) moved = 0; else moved = 99; pts.set(e.pointerId, pos(e)); };
c.onpointermove = e => {
  const a = pts.get(e.pointerId); if (!a) return;
  const b = pos(e), o = [...pts].find(([id]) => id !== e.pointerId)?.[1];
  if (o) {
    zoom(Math.hypot(b.x-o.x, b.y-o.y) / (Math.hypot(a.x-o.x, a.y-o.y) || 1), o.x, o.y);
  } else { ox += b.x-a.x; oy += b.y-a.y; moved += Math.abs(b.x-a.x)+Math.abs(b.y-a.y); draw(); }
  pts.set(e.pointerId, b);
};
c.onpointercancel = e => pts.delete(e.pointerId);
c.onpointerup = e => {
  pts.delete(e.pointerId);
  if (moved > 6 || pts.size) return;
  const h = hit(pos(e));
  if (h.x < 0 || h.y < 0 || h.x >= data.size || h.y >= data.size) return;
  if (ADMIN) {
    if (h.item) { if (confirm('Yeh image hata dein?')) send({action:'delete', id:h.item.id}); }
    else { $('[name=x]').value = h.x+1; $('[name=y]').value = h.y+1; say('Jagah chuni gayi. Image ka link daalein.'); }
  } else if (h.item) {
    $('#pImg').src = h.item.url; $('#pT').textContent = h.item.title || ''; $('#pC').textContent = h.item.cats || '';
    $('#pL').hidden = !h.item.link; if (h.item.link) $('#pL').href = h.item.link; $('#pop').showModal();
  }
};

const say = t => $('#msg').textContent = t;
async function send(o) {
  try {
    const r = await fetch(location.pathname, {method:'POST', body:new URLSearchParams({...o, csrf:CSRF})});
    const j = await r.json();
    if (!r.ok) { say(j.error); return false; }
    if (j.items) { apply(j); say('Live ho gaya'); }
    return true;
  } catch { say('Server se jawab nahi aaya'); return false; }
}
function apply(d, first) {
  const resized = d.size !== data.size;
  data = d;
  const f = $('[name=size]');
  if (f && document.activeElement !== f) f.value = d.size;
  resized || first ? fit() : draw();
  const site = d.site;
  $('#name').textContent = site.name; document.title = site.name;
  if ($('#foot')) $('#foot').textContent = `${site.footer} © ${new Date().getFullYear()} ${site.name}`;
  document.body.style.background = site.bg; document.body.style.setProperty('--a', site.accent);
  const sf = $('#siteF');
  if (sf && !sf.contains(document.activeElement)) for (const k in site) sf.elements[k].value = site[k];
  list();
}
function list() {
  const ul = $('#list'); if (!ul) return;
  ul.replaceChildren(...data.items.filter(i => match(i, $('#flt').value)).map(i => {
    const li = document.createElement('li'), m = new Image(), t = document.createElement('span');
    const btn = (label, fn) => { const b = document.createElement('button'); b.textContent = label; b.onclick = fn; return b; };
    m.src = i.url; m.alt = ''; m.onerror = () => t.textContent += ' (image load nahi hui)';
    t.textContent = `${i.title || 'Bina title'} [${i.cats || ''}] Column ${i.x+1}, Row ${i.y+1}, size ${i.w}`;
    li.append(m, t, btn('Edit', () => {
      const title = prompt('Title', i.title || ''); if (title === null) return;
      const cats = prompt('Categories', i.cats || ''); if (cats === null) return;
      send({action:'edit', id:i.id, title, cats});
    }), btn('Hatayein', () => confirm('Yeh image hata dein?') && send({action:'delete', id:i.id})));
    return li;
  }));
}
async function refresh(first) {
  try { apply(await (await fetch('?data=1', {cache:'no-store'})).json(), first); } catch { say('Grid load nahi hua'); }
}

document.querySelectorAll('[data-z]').forEach(b => b.onclick = () => zoom(+b.dataset.z));
if ($('#fit')) $('#fit').onclick = fit;
if ($('#max')) $('#max').onclick = () => zoom(4000 / s);
if ($('#q')) $('#q').oninput = draw;
const count = () => $('#count').textContent = $('[name=url]').value.split('\n').filter(l => l.trim()).length + ' links';
if ($('#bulk')) {
  $('[name=url]').oninput = count;
  $('#bulk').onchange = async e => {
    const f = e.target.files[0]; if (!f) return;
    let lines = (await f.text()).replace(/^\uFEFF/, '').split(/\r?\n/).filter(l => l.trim());
    if (/\.csv$/i.test(f.name)) lines = lines.map(l => l.split(',').slice(0,3).map(v => v.trim().replace(/^"|"$/g, '')).join(' | '));
    $('[name=url]').value = lines.filter(l => /^https?:/i.test(l.trim())).join('\n');
    count();
  };
}
if ($('#flt')) $('#flt').oninput = list;
if ($('#csv')) $('#csv').onclick = () => {
  const cell = v => '"' + String(v ?? '').replace(/^[=+\-@]/, "'$&").replaceAll('"', '""') + '"';
  const keys = ['title','cats','url','link','x','y','w'];
  const a = document.createElement('a');
  a.href = URL.createObjectURL(new Blob([[keys, ...data.items.map(i => keys.map(k => i[k]))].map(r => r.map(cell).join(',')).join('\n')], {type:'text/csv'}));
  a.download = 'images.csv'; a.click();
};
const onSubmit = (id, fn) => $(id) && ($(id).onsubmit = e => { e.preventDefault(); fn(Object.fromEntries(new FormData(e.target)), e.target); });
onSubmit('#loginF', async o => { if (await send({action:'login', ...o})) location.reload(); });
onSubmit('#siteF', o => { document.activeElement.blur(); send({action:'site', ...o}); });
onSubmit('#sizeF', o => send({action:'size', ...o}));
onSubmit('#addF', async (o, f) => { if (await send({action:'add', ...o})) f.reset(); });
if (ADMIN) {
  $('#less').onclick = () => send({action:'size', size:data.size-10});
  $('#more').onclick = () => send({action:'size', size:data.size+10});
  $('#logout').onclick = async () => { await send({action:'logout'}); location.reload(); };
}
addEventListener('resize', fit);
refresh(true);
setInterval(refresh, 10000);
</script>
</body>
</html>
