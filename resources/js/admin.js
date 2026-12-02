import * as bootstrap from 'bootstrap';

window.bootstrap = bootstrap;
const { Toast } = bootstrap;

const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

/* ---------- Shell: mobile sidebar, theme switch, toasts ---------- */
$$('[data-sidebar-toggle]').forEach((b) => b.addEventListener('click', () => document.body.classList.toggle('sidebar-open')));
$$('[data-sidebar-close]').forEach((b) => b.addEventListener('click', () => document.body.classList.remove('sidebar-open')));

const themeLabels = { auto: 'Theme: automatic', light: 'Theme: light', dark: 'Theme: dark' };
const themeIcons = { auto: 'ti-sun-moon', light: 'ti-sun', dark: 'ti-moon' };
function paintThemeButtons() {
  if (!window.cpTheme) return;
  const pref = window.cpTheme.get();
  $$('[data-theme-toggle]').forEach((b) => {
    b.title = themeLabels[pref];
    b.setAttribute('aria-label', themeLabels[pref]);
    const i = b.querySelector('i');
    if (i) i.className = `ti ${themeIcons[pref]}`;
  });
}
$$('[data-theme-toggle]').forEach((b) => b.addEventListener('click', () => { window.cpTheme?.next(); paintThemeButtons(); }));
paintThemeButtons();

$$('.toast[data-autoshow]').forEach((el) => new Toast(el, { delay: 6000 }).show());

/* ---------- Confirm before destructive actions ---------- */
$$('form[data-confirm]').forEach((form) => {
  form.addEventListener('submit', (e) => {
    if (!window.confirm(form.dataset.confirm)) e.preventDefault();
  });
});

/* ---------- Copy to clipboard ---------- */
$$('[data-copy]').forEach((btn) => {
  btn.addEventListener('click', async () => {
    const original = btn.innerHTML;
    try {
      await navigator.clipboard.writeText(btn.dataset.copy);
      btn.innerHTML = `<i class="ti ti-check"></i> ${btn.dataset.copyLabel || 'Copied'}`;
    } catch {
      window.prompt('Copy this:', btn.dataset.copy);
    }
    setTimeout(() => { btn.innerHTML = original; }, 1800);
  });
});

/* ---------- Passwords: show/hide, generate, strength hint ---------- */
$$('[data-toggle-password]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const input = document.querySelector(btn.dataset.togglePassword);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    const i = btn.querySelector('i');
    if (i) i.className = `ti ${show ? 'ti-eye' : 'ti-eye-off'}`;
  });
});

/** 14 chars from an unambiguous alphabet, always with upper, lower and digits. */
export function generatePassword(length = 14) {
  const lower = 'abcdefghjkmnpqrstuvwxyz';
  const upper = 'ABCDEFGHJKMNPQRSTUVWXYZ';
  const digits = '23456789';
  const all = lower + upper + digits;
  const pick = (set) => set[crypto.getRandomValues(new Uint32Array(1))[0] % set.length];
  const chars = [pick(lower), pick(upper), pick(digits)];
  while (chars.length < length) chars.push(pick(all));
  for (let i = chars.length - 1; i > 0; i--) {
    const j = crypto.getRandomValues(new Uint32Array(1))[0] % (i + 1);
    [chars[i], chars[j]] = [chars[j], chars[i]];
  }
  return chars.join('');
}

function strengthText(pw) {
  if (!pw) return null;
  const okLen = pw.length >= 10;
  const letters = /[A-Za-z]/.test(pw);
  const numbers = /\d/.test(pw);
  if (!okLen || !letters || !numbers) return ['text-danger', 'Too weak: use at least 10 characters with letters and numbers.'];
  const score = [pw.length >= 14, /[a-z]/.test(pw) && /[A-Z]/.test(pw), /[^A-Za-z0-9]/.test(pw)].filter(Boolean).length;
  return score >= 2 ? ['text-success', 'Strong password.'] : ['text-warning', 'Good. Longer or mixed-case is even better.'];
}
$$('[data-strength]').forEach((input) => {
  const hint = document.querySelector(input.dataset.strength);
  const original = hint.textContent;
  const update = () => {
    const r = strengthText(input.value);
    hint.classList.remove('text-danger', 'text-warning', 'text-success');
    if (!r) { hint.textContent = original; return; }
    hint.classList.add(r[0]);
    hint.textContent = r[1];
  };
  input.addEventListener('input', update);
});

$$('[data-generate-password]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const pw = generatePassword();
    const input = document.querySelector(btn.dataset.generatePassword);
    const confirm = btn.dataset.confirmTarget ? document.querySelector(btn.dataset.confirmTarget) : null;
    input.value = pw;
    input.type = 'text';
    if (confirm) { confirm.value = pw; }
    input.dispatchEvent(new Event('input', { bubbles: true }));
    const toggle = document.querySelector(`[data-toggle-password="${btn.dataset.generatePassword}"] i`);
    if (toggle) toggle.className = 'ti ti-eye';
    input.focus();
    input.select();
  });
});

/* ---------- Login page: local demo accounts ---------- */
$$('[data-fill-login]').forEach((btn) => {
  btn.addEventListener('click', () => {
    document.getElementById('email').value = btn.dataset.email;
    document.getElementById('password').value = btn.dataset.password;
    document.querySelector('form button[type=submit]').focus();
  });
});

/* ---------- Branding: colour pickers + live preview ---------- */
const preview = document.getElementById('brand-preview');
function paintPreview() {
  if (!preview) return;
  const v = (k) => document.getElementById(k)?.value;
  preview.querySelectorAll('.pv-gold').forEach((el) => { el.style.color = v('light_gold'); });
  preview.querySelectorAll('.pv-gold-dark').forEach((el) => { el.style.color = v('dark_gold'); });
  preview.querySelectorAll('.pv-main-bg').forEach((el) => { el.style.background = v('light_teal'); });
  preview.querySelectorAll('.pv-main-dark-bg').forEach((el) => { el.style.background = v('dark_teal'); });
  preview.querySelectorAll('.pv-main-btn').forEach((el) => { el.style.background = v('light_teal'); });
}
$$('input[type=color][data-sync]').forEach((picker) => {
  const text = document.querySelector(picker.dataset.sync);
  picker.addEventListener('input', () => { text.value = picker.value.toUpperCase(); paintPreview(); });
  text.addEventListener('input', () => { if (/^#[0-9A-Fa-f]{6}$/.test(text.value)) { picker.value = text.value; paintPreview(); } });
});
$$('[data-preview-text]').forEach((input) => {
  input.addEventListener('input', () => $$(input.dataset.previewText).forEach((el) => { el.textContent = input.value; }));
});
$$('[data-branding-defaults]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const d = JSON.parse(btn.dataset.brandingDefaults);
    ['light_teal', 'light_gold', 'dark_teal', 'dark_gold'].forEach((k) => {
      const input = document.getElementById(k);
      input.value = d[k];
      input.dispatchEvent(new Event('input'));
    });
  });
});
paintPreview();

/* ---------- Calculator editor ---------- */
$$('[data-restore]').forEach((btn) => {
  btn.addEventListener('click', () => {
    const field = document.querySelector(btn.dataset.restore);
    field.value = btn.dataset.value;
    field.dispatchEvent(new Event('input', { bubbles: true }));
  });
});

// Search + group chips for the long texts list.
$$('[data-filter]').forEach((input) => {
  const list = document.querySelector(input.dataset.filter);
  const chips = document.querySelector(`[data-group-chips="${input.dataset.filter}"]`);
  let group = '';
  const apply = () => {
    const q = input.value.trim().toLowerCase();
    list.querySelectorAll('.text-row').forEach((row) => {
      const field = row.querySelector('input, textarea');
      const hay = row.dataset.search + ' ' + (field ? field.value.toLowerCase() : '');
      const show = (q === '' || hay.includes(q)) && (group === '' || row.dataset.group === group);
      row.hidden = !show;
      const wrap = row.closest('.text-row-wrap');
      if (wrap) wrap.hidden = !show;
    });
  };
  input.addEventListener('input', apply);
  chips?.querySelectorAll('[data-group]').forEach((chip) => {
    chip.addEventListener('click', (e) => {
      e.preventDefault();
      group = chip.dataset.group;
      chips.querySelectorAll('a').forEach((a) => a.classList.toggle('active', a === chip));
      apply();
    });
  });
});

// Unsaved-changes badge + leave-page warning.
$$('form[data-dirty-watch]').forEach((form) => {
  let dirty = false;
  const mark = () => { dirty = true; form.classList.add('is-dirty'); };
  form.addEventListener('input', mark);
  form.addEventListener('change', mark);
  form.addEventListener('submit', (e) => {
    // Preview opens in a new tab and keeps the edits, so stay dirty for it.
    if (e.submitter && e.submitter.hasAttribute('data-preview')) return;
    dirty = false;
  });
  form.querySelector('[data-discard]')?.addEventListener('click', (e) => {
    if (dirty && !window.confirm('Discard all unsaved changes?')) e.preventDefault();
    else dirty = false;
  });
  window.addEventListener('beforeunload', (e) => {
    if (dirty) { e.preventDefault(); e.returnValue = ''; }
  });
});

// Repeater tables (designations, tiers, retention).
let rowCounter = 1000;
$$('table[data-repeater]').forEach((table) => {
  const rep = table.dataset.repeater;
  const body = table.querySelector('tbody');
  const min = Number(table.dataset.min || 0);
  const max = Number(table.dataset.max || 100);
  const tpl = document.getElementById(`tpl-${rep}`);
  const addBtn = document.querySelector(`[data-add-row="${rep}"]`);
  const changed = () => table.closest('form')?.dispatchEvent(new Event('change'));

  const refresh = () => {
    const rows = body.querySelectorAll('tr[data-row]');
    rows.forEach((row, i) => {
      row.querySelector('[data-move="up"]').disabled = i === 0;
      row.querySelector('[data-move="down"]').disabled = i === rows.length - 1;
      row.querySelector('[data-remove-row]').disabled = rows.length <= min;
    });
    if (addBtn) addBtn.disabled = rows.length >= max;
  };

  body.addEventListener('click', (e) => {
    const btn = e.target.closest('button');
    if (!btn) return;
    const row = btn.closest('tr[data-row]');
    if (btn.dataset.move === 'up' && row.previousElementSibling) body.insertBefore(row, row.previousElementSibling);
    if (btn.dataset.move === 'down' && row.nextElementSibling) body.insertBefore(row.nextElementSibling, row);
    if (btn.hasAttribute('data-remove-row')) row.remove();
    refresh();
    changed();
  });

  if (addBtn) {
    addBtn.addEventListener('click', () => {
      rowCounter += 1;
      body.insertAdjacentHTML('beforeend', tpl.innerHTML.replaceAll('__INDEX__', String(rowCounter)));
      refresh();
      changed();
      body.lastElementChild.querySelector('input:not([type=hidden])')?.focus();
    });
  }
  refresh();
});

// Highlight the editor section in view.
const navLinks = $$('.editor-nav a[href^="#"]');
if (navLinks.length && 'IntersectionObserver' in window) {
  const byId = new Map(navLinks.map((a) => [a.getAttribute('href').slice(1), a]));
  const io = new IntersectionObserver((entries) => {
    entries.forEach((en) => {
      if (en.isIntersecting) {
        navLinks.forEach((a) => a.classList.remove('active'));
        byId.get(en.target.id)?.classList.add('active');
      }
    });
  }, { rootMargin: '-40% 0px -55% 0px' });
  byId.forEach((_, id) => { const el = document.getElementById(id); if (el) io.observe(el); });
}
