/* login.js — log in or create a runner or organizer account. The session lives on the server. */
import { api, ApiError } from './api.js';

const $ = (s) => document.querySelector(s);
const form = $('#authForm'), errorBox = $('#authError'), submit = $('#authSubmit'), pass = $('#a-pass');
const role = $('#a-role');
let mode = 'login';

function syncRoleFields() {
  $('#clubField').hidden = mode !== 'register' || role.value !== 'organizer';
}

function setMode(m) {
  mode = m;
  $('#nameField').hidden = m !== 'register';
  $('#roleField').hidden = m !== 'register';
  $('.demo').hidden = m !== 'login';
  if (m === 'login') role.value = 'runner';
  syncRoleFields();
  $('#authTitle').textContent = m === 'login' ? 'Welcome back' : 'Join PaceMate';
  $('#authSub').textContent = m === 'login' ? 'Log in to find group runs that fit your pace.' : 'Create a runner or club organizer account.';
  submit.textContent = m === 'login' ? 'Log in' : 'Create account';
  pass.autocomplete = m === 'login' ? 'current-password' : 'new-password';
  document.querySelectorAll('[data-mode]').forEach((b) => { const on = b.dataset.mode === m; b.classList.toggle('is-on', on); b.setAttribute('aria-pressed', String(on)); });
  clearErrors();
}

function clearErrors() {
  errorBox.textContent = '';
  document.querySelectorAll('[data-error-for]').forEach((p) => { p.textContent = ''; });
  form.querySelectorAll('[aria-invalid]').forEach((i) => i.removeAttribute('aria-invalid'));
}

async function send(email, password) {
  clearErrors();
  submit.disabled = true;
  try {
    if (mode === 'login') await api.login(email, password);
    else await api.register($('#a-name').value, email, password, role.value, $('#a-club').value);
    const run = new URLSearchParams(location.search).get('run');   // came from a TrailSense link
    window.location.href = run && /^\d+$/.test(run) ? `index.php?run=${run}` : 'index.php';
  } catch (e) {
    if (!(e instanceof ApiError)) throw e;
    const fields = Object.entries(e.fields);
    fields.forEach(([name, msg]) => {
      const p = document.querySelector(`[data-error-for="${name}"]`);
      if (p) p.textContent = msg;
      form.querySelector(`[name="${name}"]`)?.setAttribute('aria-invalid', 'true');
    });
    errorBox.textContent = fields.length ? '' : e.message;
    form.querySelector('[aria-invalid]')?.focus();
    submit.disabled = false;
  }
}

form.addEventListener('submit', (e) => { e.preventDefault(); send($('#a-email').value, pass.value); });
document.querySelectorAll('[data-mode]').forEach((b) => b.addEventListener('click', () => setMode(b.dataset.mode)));
role.addEventListener('change', syncRoleFields);
$('#pwToggle').addEventListener('click', (e) => {
  const show = pass.type === 'password';
  pass.type = show ? 'text' : 'password';
  e.target.textContent = show ? 'Hide' : 'Show';
  e.target.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
});
// Demo accounts (they exist after running the seed): one tap and you are in.
document.querySelectorAll('[data-demo]').forEach((b) => b.addEventListener('click', () => {
  setMode('login');
  $('#a-email').value = b.dataset.demo;
  pass.value = 'pacemate123';
  send(b.dataset.demo, 'pacemate123');
}));
