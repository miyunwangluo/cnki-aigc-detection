import { exampleFor, renderReport } from './results.js';

const byId = id => document.getElementById(id);
const service = document.body.dataset.service;
const form = byId('service-form');
const editor = byId('editor');
const text = byId('paper-text');
const file = byId('paper-file');
const submit = byId('submit');
const submitLabel = submit.textContent;
const result = byId('result');
const example = byId('example');
const login = byId('login');
const tokenKey = 'cnki_aigc_member_token';
const token = () => localStorage.getItem(tokenKey);
let upload = false;
let retryId = null;

document.querySelector('[data-tool="' + service + '"]').setAttribute('aria-current', 'page');

function closeExample() {
  example.hidden = true;
  result.hidden = !result.hasChildNodes();
  if (location.hash === '#example') history.replaceState(null, '', location.pathname + location.search);
  byId('preview').focus();
}

function showExample() {
  result.hidden = true;
  renderReport(example, service, exampleFor(service, byId('platform').value), closeExample);
  example.focus({preventScroll: true});
  example.scrollIntoView({block: 'nearest'});
}

byId('preview').addEventListener('click', event => {
  if (location.hash === '#example') {
    event.preventDefault();
    showExample();
  }
});
window.addEventListener('hashchange', () => location.hash === '#example' ? showExample() : closeExample());
if (location.hash === '#example') showExample();

function message(value) {
  byId('message').hidden = !value;
  byId('message').textContent = value;
}

function updateLogin() {
  const loggedIn = Boolean(token());
  login.hidden = loggedIn;
  submit.hidden = !loggedIn;
  byId('login-hint').hidden = loggedIn;
  // Keep a draft (including the selected File) in this tab only, never in web storage.
  const draft = Boolean(text.value || file.files.length || byId('paper-title').value || form.dataset.edited);
  login.href = draft ? '/portal' : '/portal?return=' + encodeURIComponent(location.pathname.replace(/\/$/, ''));
  login.target = draft ? '_blank' : '_self';
  login.rel = 'noopener';
  byId('portal').target = login.target;
  byId('portal').rel = 'noopener';
  byId('login-hint').textContent = draft
    ? '在新标签页登录后，请回到本页提交。'
    : '查看示例无需登录，不会扣费。';
}

function effectiveLength() {
  // Count Unicode code points rather than UTF-16 units. Match the PHP gateway's whitespace rule.
  return Array.from(text.value.replace(/\p{White_Space}/gu, '')).length;
}

function updateForm() {
  const length = effectiveLength();
  byId('count').textContent = length.toLocaleString('zh-CN') + ' / 100,000 字';
  byId('count').classList.toggle('over', length > 100000);
  byId('units').textContent = upload ? '解析后计算' : length ? String(Math.ceil(length / 1000)) : '—';
  updateLogin();
}

function edited() {
  retryId = null;
  form.dataset.edited = '1';
  message('');
  updateForm();
}

function chooseInput(useFile) {
  if (upload === useFile) return;
  upload = useFile;
  byId('text-input').hidden = upload;
  byId('file-input').hidden = !upload;
  byId('paste').setAttribute('aria-pressed', String(!upload));
  byId('upload').setAttribute('aria-pressed', String(upload));
  edited();
}

function validate() {
  if (upload) {
    const doc = file.files[0];
    if (!doc || !doc.size) return '请选择一份非空文档。';
    if (doc.size > 20 * 1024 * 1024) return '单份文档不能超过 20 MiB。';
    if (!/\.(docx?|txt|pdf|md)$/i.test(doc.name)) return '请选择 DOC、DOCX、PDF、TXT 或 MD 文档。';
  } else {
    const length = effectiveLength();
    if (length < Number(form.dataset.min)) return '请至少输入 ' + form.dataset.min + ' 个有效字符。';
    if (length > 100000) return '单次最多支持 100,000 个有效字符。';
  }
  return '';
}

function buildRequest(auth, requestId) {
  const fields = {platform_code: byId('platform').value, title: byId('paper-title').value.trim()};
  if (service !== 'aigc_check') fields.strength = byId('strength').value;
  const headers = {Accept: 'application/json', Authorization: 'Bearer ' + auth, 'X-Request-Id': requestId};
  if (upload) {
    const body = new FormData();
    for (const [name, value] of Object.entries(fields)) body.set(name, value);
    body.set('file', file.files[0]);
    return {method: 'POST', headers, body};
  }
  headers['Content-Type'] = 'application/json';
  return {method: 'POST', headers, body: JSON.stringify({...fields, text: text.value})};
}

async function send(event) {
  event.preventDefault();
  if (editor.disabled) return;
  const auth = token();
  if (!auth) return updateLogin();
  const issue = validate();
  message(issue);
  if (issue) return;
  if (!example.hidden) closeExample();
  editor.disabled = true;
  submit.textContent = '处理中…';
  try {
    // If a reply is lost, retry the same submission with its original request ID.
    retryId ??= Array.from(crypto.getRandomValues(new Uint8Array(16)), b => b.toString(16).padStart(2, '0')).join('');
    const response = await fetch(form.action + (upload ? '/upload' : ''), buildRequest(auth, retryId));
    if (response.status === 401) {
      if (token() === auth) localStorage.removeItem(tokenKey);
      updateLogin();
      message('登录已过期，请重新登录后提交。');
      return;
    }
    const body = await response.json();
    if (!response.ok || body.code >= 400) {
      if ((response.status !== 409 && body.code !== 409) || body.message?.includes('已失败')) retryId = null;
      message(body.message || '任务未完成，请检查输入后重试。');
      return;
    }
    if (!body.data) throw new Error('Missing result');
    if (!example.hidden) closeExample();
    renderReport(result, service, body.data);
    retryId = null;
    result.focus({preventScroll: true});
    result.scrollIntoView({block: 'start'});
  } catch {
    message('未能确认任务结果，请先查看工作台账单。保持输入不变重试会沿用原请求号。');
  } finally {
    editor.disabled = false;
    submit.textContent = submitLabel;
  }
}

byId('paste').addEventListener('click', () => chooseInput(false));
byId('upload').addEventListener('click', () => chooseInput(true));
form.addEventListener('input', edited);
form.addEventListener('submit', send);
window.addEventListener('storage', event => {
  if (event.key === tokenKey || event.key === null) {
    message('');
    updateLogin();
  }
});
window.addEventListener('pageshow', updateForm);
updateForm();
editor.disabled = false;
