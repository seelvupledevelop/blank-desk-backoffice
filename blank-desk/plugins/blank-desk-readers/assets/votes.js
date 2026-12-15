(function () {
  var cfg = window.bdVotesConfig || {};
  var base = cfg.rest || '';
  var nonce = cfg.nonce || '';
  var loggedIn = cfg.loggedIn === true || cfg.loggedIn === '1' || cfg.loggedIn === 1;

  function headers(extra) {
    var h = extra || {};
    if (nonce) h['X-WP-Nonce'] = nonce;
    return h;
  }

  function summaryText(data) {
    if (!loggedIn) {
      return 'Up ' + data.up + ' \u00b7 Down ' + data.down;
    }
    if (data.my_vote === 1) return 'You voted up.';
    if (data.my_vote === -1) return 'You voted down.';
    return '';
  }

  function setState(root, data) {
    var up = root.querySelector('[data-bd-vote-count="up"]');
    var down = root.querySelector('[data-bd-vote-count="down"]');
    var summary = root.querySelector('[data-bd-vote-summary]');
    var withdraw = root.querySelector('.bd-vote-withdraw');
    if (up) up.textContent = String(data.up);
    if (down) down.textContent = String(data.down);
    root.querySelectorAll('[data-bd-vote-value]').forEach(function (btn) {
      var v = parseInt(btn.getAttribute('data-bd-vote-value'), 10);
      if (v === 0) {
        if (withdraw) withdraw.hidden = !(loggedIn && data.my_vote !== 0);
        return;
      }
      btn.setAttribute('aria-pressed', data.my_vote === v ? 'true' : 'false');
    });
    if (summary) summary.textContent = summaryText(data);
  }

  function setBusy(root, busy) {
    root.querySelectorAll('button').forEach(function (btn) { btn.disabled = busy; });
  }

  function errorText(status) {
    if (status === 401 || status === 403) return 'Log in to vote.';
    if (status === 404) return 'Voting is not open for this item.';
    if (status === 429) return 'Too many votes. Wait a minute and try again.';
    return 'Vote failed. Try again.';
  }

  function load(root) {
    var id = root.getAttribute('data-bd-vote');
    if (!id || !base) return;
    fetch(base + encodeURIComponent(id), {
      credentials: 'same-origin',
      headers: headers()
    }).then(function (r) {
      return r.json().then(function (d) {
        if (!r.ok) { var e = new Error('bad'); e.status = r.status; throw e; }
        return d;
      });
    }).then(function (data) {
      setState(root, data);
    }).catch(function () {
      var summary = root.querySelector('[data-bd-vote-summary]');
      if (summary) summary.textContent = 'Votes are not available now.';
    });
  }

  function vote(root, value) {
    var id = root.getAttribute('data-bd-vote');
    if (!id || !base) return;
    if (root.getAttribute('data-busy') === '1') return;
    root.setAttribute('data-busy', '1');
    setBusy(root, true);
    fetch(base + encodeURIComponent(id), {
      method: 'POST',
      credentials: 'same-origin',
      headers: headers({ 'Content-Type': 'application/json' }),
      body: JSON.stringify({ value: value })
    }).then(function (r) {
      return r.json().then(function (d) {
        if (!r.ok) { var e = new Error('bad'); e.status = r.status; throw e; }
        return d;
      });
    }).then(function (data) {
      setState(root, data);
    }).catch(function (e) {
      var summary = root.querySelector('[data-bd-vote-summary]');
      if (summary) summary.textContent = errorText(e && e.status ? e.status : 0);
    }).then(function () {
      root.removeAttribute('data-busy');
      setBusy(root, false);
    });
  }

  document.querySelectorAll('[data-bd-vote]').forEach(function (root) {
    root.addEventListener('click', function (e) {
      var btn = e.target.closest('[data-bd-vote-value]');
      if (!btn) return;
      if (!loggedIn) {
        if (cfg.loginUrl) window.location.href = cfg.loginUrl;
        return;
      }
      var v = parseInt(btn.getAttribute('data-bd-vote-value'), 10);
      if (v === 1 || v === -1 || v === 0) vote(root, v);
    });
    load(root);
  });
})();
