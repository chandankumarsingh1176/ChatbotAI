/**
 * Embeddable chat widget (no dependencies).
 *   <script src="https://YOUR-HOST/assets/js/chatbot.js" data-bot-key="YOUR_EMBED_KEY" defer></script>
 * data-bot-key is optional on the host that runs the platform's default business.
 * Public API: window.BotAI.open() / window.BotAI.close()
 */
(function () {
  'use strict';

  var script = document.currentScript;
  if (!script) return;
  var BOT_KEY = script.getAttribute('data-bot-key') || '';
  var BASE = script.src.replace(/assets\/js\/[^/]*$/, '');
  var API = BASE + 'API/chat.php' + (BOT_KEY ? '?key=' + encodeURIComponent(BOT_KEY) : '');
  var STORE = 'bai:' + (BOT_KEY || 'default') + ':';
  var HISTORY_LIMIT = 50;

  // ---------- helpers ----------
  function load(name, fallback) {
    try { var v = localStorage.getItem(STORE + name); return v === null ? fallback : JSON.parse(v); } catch (e) { return fallback; }
  }
  function save(name, value) {
    try { localStorage.setItem(STORE + name, JSON.stringify(value)); } catch (e) { /* storage unavailable */ }
  }
  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function markdown(text) {
    var t = esc(text);
    t = t.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
    t = t.replace(/(^|[^*])\*([^*\n]+)\*/g, '$1<em>$2</em>');
    // Only http(s), mailto and tel links: stops javascript: URLs in answers written by editors.
    t = t.replace(/\[([^\]]+)\]\(((?:https?:\/\/|mailto:|tel:)[^)\s]+)\)/g, '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>');
    return t.replace(/\n/g, '<br>');
  }
  function el(tag, cls, text) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (text != null) n.textContent = text;
    return n;
  }
  function api(method, body) {
    var ctl = new AbortController();
    var timer = setTimeout(function () { ctl.abort(); }, 25000);
    var opts = { method: method, signal: ctl.signal };
    var url = API;
    if (method === 'POST') {
      opts.headers = { 'Content-Type': 'application/json' };
      opts.body = JSON.stringify(body);
    } else if (body && body.session) {
      url += (url.indexOf('?') > -1 ? '&' : '?') + 'session=' + encodeURIComponent(body.session);
    }
    return fetch(url, opts).then(function (r) {
      clearTimeout(timer);
      return r.json();
    }).catch(function (e) { clearTimeout(timer); throw e; });
  }

  // ---------- state ----------
  var state = { session: load('session', null), config: null, leadRequired: false, started: false, busy: false };

  // ---------- stylesheet ----------
  var css = document.createElement('link');
  css.rel = 'stylesheet';
  css.href = BASE + 'assets/css/widget.css';
  document.head.appendChild(css);

  // ---------- DOM ----------
  var root = el('div', 'bai-root');
  var toggle = el('button', 'bai-toggle');
  toggle.type = 'button';
  toggle.setAttribute('aria-label', 'Open chat');
  toggle.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 3h16a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/></svg>';

  var win = el('section', 'bai-window');
  win.setAttribute('role', 'dialog');
  win.setAttribute('aria-label', 'Chat');
  var header = el('div', 'bai-header');
  var title = el('h2', 'bai-title', 'Chat');
  var tools = el('div');
  var themeBtn = el('button', 'bai-icon-btn', '\u263E');
  themeBtn.type = 'button';
  themeBtn.setAttribute('aria-label', 'Toggle dark theme');
  var closeBtn = el('button', 'bai-icon-btn', '\u2715');
  closeBtn.type = 'button';
  closeBtn.setAttribute('aria-label', 'Close chat');
  tools.appendChild(themeBtn);
  tools.appendChild(closeBtn);
  header.appendChild(title);
  header.appendChild(tools);

  var messages = el('div', 'bai-messages');
  messages.setAttribute('aria-live', 'polite');
  var chips = el('div', 'bai-suggestions');
  var form = el('form', 'bai-form');
  var input = el('input');
  input.type = 'text';
  input.placeholder = 'Type your message...';
  input.setAttribute('aria-label', 'Type a message');
  input.maxLength = 500;
  input.autocomplete = 'off';
  var send = el('button', 'bai-send', 'Send');
  send.type = 'submit';
  form.appendChild(input);
  form.appendChild(send);

  win.appendChild(header);
  win.appendChild(messages);
  win.appendChild(chips);
  win.appendChild(form);
  root.appendChild(toggle);
  root.appendChild(win);

  function mount() {
    document.body.appendChild(root);
    if (load('theme', 'light') === 'dark') { root.classList.add('bai-dark'); }
  }
  if (document.body) { mount(); } else { document.addEventListener('DOMContentLoaded', mount); }

  // ---------- rendering ----------
  function scroll() { messages.scrollTop = messages.scrollHeight; }

  function addMessage(text, isUser, persist) {
    var row = el('div', 'bai-row ' + (isUser ? 'bai-user' : 'bai-bot'));
    var bubble = el('div', 'bai-bubble');
    if (isUser) { bubble.textContent = text; } else { bubble.innerHTML = markdown(text); }
    var time = el('div', 'bai-time', new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
    bubble.appendChild(time);
    row.appendChild(bubble);
    messages.appendChild(row);
    scroll();
    if (persist !== false) {
      var h = load('history', []);
      h.push({ t: text, u: isUser ? 1 : 0 });
      save('history', h.slice(-HISTORY_LIMIT));
    }
  }

  function showTyping() {
    hideTyping();
    var row = el('div', 'bai-row bai-bot bai-typing');
    row.id = 'bai-typing-' + STORE;
    row.appendChild(el('div', 'bai-bubble', 'Typing...'));
    messages.appendChild(row);
    scroll();
  }
  function hideTyping() {
    var n = messages.querySelector('.bai-typing');
    if (n) n.remove();
  }

  function setBusy(b) {
    state.busy = b;
    input.disabled = b || state.leadRequired;
    send.disabled = b || state.leadRequired;
  }

 function renderChips(list) {
  chips.innerHTML = '';
  save('chips', list || []);
  (list || []).forEach(function (s) {
    var b = el('button', 'bai-chip', s.text);
    b.type = 'button';
    b.addEventListener('click', function () {
      if (s.id && s.id > 0) {
        sendTurn({ suggestion_id: s.id, message: s.text }, s.text);
      } else {
        sendTurn({ message: s.text }, s.text);
      }
    });
    chips.appendChild(b);
  });
  scroll();
}


  // ---------- lead form (fields come from the server) ----------
  function showLeadForm() {
    var cfg = state.config && state.config.lead_form;
    if (!cfg || messages.querySelector('.bai-lead')) return;
    state.leadRequired = true;
    setBusy(false);
    renderChips([]);

    var card = el('div', 'bai-lead');
    if (cfg.title) card.appendChild(el('div', 'bai-lead-title', cfg.title));
    var f = el('form');
    f.noValidate = true;
    var controls = {};

    cfg.fields.forEach(function (field) {
      var wrap = el('div', 'bai-field');
      var id = 'bai-f-' + field.key;
      var label = el('label', null, field.label + (field.required ? ' *' : ''));
      label.setAttribute('for', id);
      var ctl;
      if (field.type === 'select') {
        ctl = el('select');
        var first = el('option', null, 'Select...');
        first.value = '';
        ctl.appendChild(first);
        field.options.forEach(function (o) { var op = el('option', null, o); op.value = o; ctl.appendChild(op); });
      } else {
        ctl = el('input');
        ctl.type = field.type === 'email' ? 'email' : (field.type === 'tel' ? 'tel' : 'text');
        if (field.placeholder) ctl.placeholder = field.placeholder;
      }
      ctl.id = id;
      ctl.name = field.key;
      var err = el('div', 'bai-error');
      controls[field.key] = { ctl: ctl, err: err, field: field };
      wrap.appendChild(label);
      wrap.appendChild(ctl);
      wrap.appendChild(err);
      f.appendChild(wrap);
    });

    var submit = el('button', 'bai-lead-submit', cfg.submit_label || 'Start Chat');
    submit.type = 'submit';
    f.appendChild(submit);

    function check(field, value) {
      value = value.trim();
      if (!value) return field.required ? (field.error || 'This field is required.') : '';
      if (field.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(value)) return field.error || 'Enter a valid email address.';
      if (field.pattern) {
        try { if (!new RegExp(field.pattern, 'u').test(value)) return field.error || 'Please check this field.'; } catch (e) { /* bad pattern: server decides */ }
      }
      return '';
    }

    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var data = {};
      var bad = false;
      Object.keys(controls).forEach(function (k) {
        var c = controls[k];
        var msg = check(c.field, c.ctl.value);
        c.err.textContent = msg;
        if (msg) bad = true;
        data[k] = c.ctl.value.trim();
      });
      if (bad) return;
      submit.disabled = true;
      submitLead(data, card, controls, submit);
    });

    card.appendChild(f);
    var row = el('div', 'bai-row bai-bot');
    row.appendChild(card);
    row.style.display = 'block';
    messages.appendChild(row);
    scroll();
  }

  function submitLead(data, card, controls, submit) {
    showTyping();
    api('POST', { session: state.session, lead: data }).then(function (res) {
      hideTyping();
      if (res.session) { state.session = res.session; save('session', res.session); }
      if (res.error === 'lead_invalid' && res.errors) {
        Object.keys(res.errors).forEach(function (k) { if (controls[k]) controls[k].err.textContent = res.errors[k]; });
        submit.disabled = false;
        return;
      }
      card.parentNode.remove();
      state.leadRequired = false;
      setBusy(false);
      addMessage(res.reply || 'Thanks!', false);
      renderChips(res.suggestions);
      input.focus();
    }).catch(function () {
      hideTyping();
      submit.disabled = false;
      addMessage('Something went wrong. Please try again.', false, false);
    });
  }

  // ---------- conversation ----------
  function sendTurn(payload, shownText) {
    if (state.busy || state.leadRequired) return;
    addMessage(shownText, true);
    renderChips([]);
    setBusy(true);
    showTyping();
    payload.session = state.session;
    api('POST', payload).then(function (res) {
      hideTyping();
      if (res.session) { state.session = res.session; save('session', res.session); }
      addMessage(res.reply || 'Sorry, I could not process that.', false);
       renderMedia(res.media);
      renderChips(res.suggestions);
    }).catch(function () {
      hideTyping();
      addMessage('Something went wrong. Please check your connection and try again.', false, false);
    }).then(function () { setBusy(false); input.focus(); });
  }

  function renderMedia(mediaList) {
    if (!Array.isArray(mediaList) || mediaList.length === 0) return;
    var container = root.querySelector('.bai-messages') || root.querySelector('[class*="message"]')?.parentNode;
    if (!container) return;

    mediaList.forEach(function (m) {
      var wrap = document.createElement('div');
      wrap.style.cssText = 'margin: 6px 0 10px 0; max-width: 85%; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.06);';

      if (m.type === 'image' && m.url) {
        wrap.innerHTML = '<img src="' + m.url + '" alt="' + (m.title || '') + '" style="max-width:100%;border-radius:8px;display:block;">' +
          (m.title ? '<div style="font-size:12px;margin-top:6px;font-weight:600;color:#1e293b;">' + m.title + '</div>' : '');
      } else if (m.type === 'video' && m.url) {
        wrap.innerHTML = '<video src="' + m.url + '" controls playsinline style="max-width:100%;border-radius:8px;display:block;"></video>' +
          (m.title ? '<div style="font-size:12px;margin-top:6px;font-weight:600;color:#1e293b;">' + m.title + '</div>' : '');
      } else if (m.type === 'pdf' && m.url) {
        wrap.innerHTML = '<a href="' + m.url + '" target="_blank" rel="noopener" style="display:flex;align-items:center;gap:8px;padding:6px 8px;background:#f8fafc;border-radius:8px;text-decoration:none;color:#0f172a;font-size:13px;font-weight:600;">' +
          '<span style="font-size:18px;">📄</span><span style="flex:1;">' + (m.title || 'Download PDF') + '</span><span style="color:#2563eb;font-size:12px;">Open &nearr;</span></a>';
      } else if (m.type === 'text' && m.description) {
        wrap.innerHTML = '<div style="font-size:13px;color:#334155;line-height:1.4;">' + m.description + '</div>';
      } else {
        return;
      }

      container.appendChild(wrap);
      container.scrollTop = container.scrollHeight;
    });
  }


  form.addEventListener('submit', function (e) {
    e.preventDefault();
    var text = input.value.trim();
    if (!text) return;
    input.value = '';
    sendTurn({ message: text }, text);
  });

  // ---------- open / close / start ----------
  function start() {
    if (state.started) return;
    state.started = true;
    var history = load('history', []);
    api('GET', { session: state.session }).then(function (res) {
      if (!res || res.success === false) { addMessage((res && res.reply) || 'The chat is unavailable right now.', false, false); return; }
      state.config = res.config || {};
      if (state.config.brand_color && /^#[0-9a-fA-F]{3,8}$/.test(state.config.brand_color)) {
        root.style.setProperty('--bai-accent', state.config.brand_color);
      }
      title.textContent = state.config.title || 'Chat';
      if (!res.session && state.session) { state.session = null; save('session', null); history = []; save('history', []); }

      history.forEach(function (m) { addMessage(m.t, !!m.u, false); });
      if (res.lead_required) {
        showLeadForm();
      } else if (history.length === 0) {
        addMessage(res.reply, false);
        renderChips(res.suggestions);
      } else {
        renderChips(load('chips', res.suggestions));
      }
    }).catch(function () {
      addMessage('The chat is unavailable right now. Please try again later.', false, false);
    });
  }

  function open() {
    win.classList.add('bai-open');
    toggle.classList.add('bai-hidden');
    start();
    if (!state.leadRequired) input.focus();
  }
  function close() {
    win.classList.remove('bai-open');
    toggle.classList.remove('bai-hidden');
  }
  toggle.addEventListener('click', open);
  closeBtn.addEventListener('click', close);
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && win.classList.contains('bai-open')) close(); });
  themeBtn.addEventListener('click', function () {
    var dark = root.classList.toggle('bai-dark');
    save('theme', dark ? 'dark' : 'light');
  });

  window.BotAI = { open: open, close: close };
})();
