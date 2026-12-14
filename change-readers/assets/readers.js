/* Save one story for later without a page reload. */
(function () {
  'use strict';

  var conf = window.changeReaders;

  if (!conf) {
    return;
  }

  document.querySelectorAll('.acct-save[data-post]').forEach(function (box) {
    var button = box.querySelector('[data-save-button]');
    var hint = box.querySelector('[data-save-hint]');

    if (!button) {
      return;
    }

    button.setAttribute('aria-pressed', box.getAttribute('data-saved') === '1' ? 'true' : 'false');

    button.addEventListener('click', function (event) {
      event.preventDefault();

      if (button.disabled) {
        return;
      }

      var body = new FormData();
      body.append('action', 'change_readers_save');
      body.append('_ajax_nonce', conf.nonce);
      body.append('post_id', box.getAttribute('data-post'));

      button.disabled = true;

      fetch(conf.ajax, { method: 'POST', credentials: 'same-origin', body: body })
        .then(function (answer) { return answer.json(); })
        .then(function (data) {
          if (!data || !data.ok) {
            if (hint) {
              hint.textContent = (data && data.message) || conf.error;
            }
            button.disabled = false;
            return;
          }

          var saved = !!data.saved;
          button.textContent = data.label || (saved ? conf.saved : conf.save);
          button.setAttribute('aria-pressed', saved ? 'true' : 'false');
          box.setAttribute('data-saved', saved ? '1' : '0');

          if (hint) {
            hint.textContent = data.message || '';
          }

          button.disabled = false;
        })
        .catch(function () {
          if (hint) {
            hint.textContent = conf.error;
          }
          button.disabled = false;
        });
    });
  });
})();
