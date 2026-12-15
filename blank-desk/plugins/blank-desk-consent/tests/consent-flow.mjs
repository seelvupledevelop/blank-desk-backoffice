// Run the consent banner's inline script as a browser would, on a served page.
// Minimal DOM/cookie stub: document.cookie read/write, click dispatch.
// Usage: node /tmp/consent-flow.mjs <base> <pageUrl>
const base = process.argv[2];
const pageUrl = process.argv[3];

const html = await (await fetch(pageUrl)).text();
const scripts = [...html.matchAll(/<script(?:\s[^>]*)?>([\s\S]*?)<\/script>/g)]
  .map(m => m[1])
  .filter(s => s.includes('bd-consent-banner') && s.includes('document.cookie'));
if (scripts.length !== 1) {
  console.error('expected one banner script, found ' + scripts.length);
  process.exit(1);
}
const script = scripts[0];
const version = (html.match(/id="bd-consent-banner"[^>]*data-version="([^"]*)"/) || [])[1] || '1';

function makeDom() {
  const cookieJar = new Map();
  const fetchCalls = [];
  const bannerListeners = [];
  const mkCheckbox = cat => ({ checked: false, getAttribute: k => (k === 'data-cat' ? cat : null) });
  const checkboxes = ['statistics', 'ads', 'media'].map(mkCheckbox);
  const mkButton = act => ({ style: {}, getAttribute: k => (k === 'data-act' ? act : null) });
  const buttons = { all: mkButton('all'), none: mkButton('none'), custom: mkButton('custom'), save: mkButton('save') };
  let removed = false;
  const banner = {
    style: {},
    getAttribute: k => (k === 'data-version' ? version : null),
    addEventListener: (ev, fn) => { if (ev === 'click') bannerListeners.push(fn); },
    querySelector: sel => (sel === '[data-act=save]' || sel === '[data-act="save"]' ? buttons.save : null),
    remove: () => { removed = true; },
  };
  const custom = {
    style: { display: 'none' },
    querySelectorAll: sel => (sel.includes('checkbox') ? checkboxes : []),
  };
  const document = {
    getElementById: id => (id === 'bd-consent-banner' ? banner : id === 'bd-consent-custom' ? custom : null),
  };
  Object.defineProperty(document, 'cookie', {
    get: () => [...cookieJar.entries()].map(([k, v]) => k + '=' + v).join('; '),
    set: v => {
      const first = String(v).split(';')[0];
      const i = first.indexOf('=');
      if (i > 0) cookieJar.set(first.slice(0, i).trim(), first.slice(i + 1).trim());
    },
  });
  const fetchStub = (url, opts) => {
    const full = url.startsWith('/') ? base + url : url;
    fetchCalls.push({ url: full, body: opts && opts.body });
    return fetch(full, { method: (opts && opts.method) || 'GET', headers: (opts && opts.headers) || {}, body: opts && opts.body })
      .then(r => { fetchCalls[fetchCalls.length - 1].status = r.status; return r; });
  };
  return { document, fetchStub, bannerListeners, buttons, checkboxes, custom, banner, cookieJar, fetchCalls, isRemoved: () => removed };
}

async function runScenario(name, act) {
  const dom = makeDom();
  const fn = new Function('document', 'fetch', script);
  fn(dom.document, dom.fetchStub);
  if (!dom.bannerListeners.length) throw new Error('banner click listener not attached');
  const click = el => dom.bannerListeners.forEach(h => h({ target: el }));
  if (act === 'all' || act === 'none') {
    click(dom.buttons[act]);
  } else if (act === 'custom-ads-only') {
    click(dom.buttons.custom);
    for (const cb of dom.checkboxes) cb.checked = (cb.getAttribute('data-cat') === 'ads');
    click(dom.buttons.save);
  } else if (act === 'custom-statistics-only') {
    click(dom.buttons.custom);
    for (const cb of dom.checkboxes) cb.checked = (cb.getAttribute('data-cat') === 'statistics');
    click(dom.buttons.save);
  }
  await new Promise(r => setTimeout(r, 400));
  return {
    name,
    cookie: dom.document.cookie,
    cookieHeader: dom.document.cookie ? 'Cookie: ' + dom.document.cookie : '',
    removed: dom.isRemoved(),
    fetchCalls: dom.fetchCalls,
  };
}

const result = {
  base,
  pageUrl,
  cookieCountBeforeScript: (html.match(/name="bd_consent"/g) || []).length,
  scenarios: [],
};
for (const [name, act] of [['accept-all', 'all'], ['reject-all', 'none'], ['custom-ads-only', 'custom-ads-only'], ['custom-statistics-only', 'custom-statistics-only']]) {
  result.scenarios.push(await runScenario(name, act));
}
console.log(JSON.stringify(result, null, 2));
