/**
 * assets/js/api.js
 * Funções utilitárias para comunicação com o backend PHP.
 */

// ============================================================
// 1. FETCH WRAPPER
// ============================================================
async function apiFetch(url, options = {}) {
  const defaults = {
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
  };
  const config = { ...defaults, ...options };
  if (config.body && typeof config.body !== 'string') {
    config.body = JSON.stringify(config.body);
  }
  try {
    const resp = await fetch(url, config);
    const json = await resp.json();
    // NF 01.3 / F1: sessão expirada ou usuário inativado -> volta para o login
    if (resp.status === 401 && window.USUARIO_LOGADO && !url.includes('auth.php')) {
      window.USUARIO_LOGADO = null;
      document.body.classList.remove('logado', 'logado-gestor');
      const login = document.getElementById('login');
      if (login) login.style.display = 'flex';
      toast(json.msg || 'Sua sessão expirou. Entre novamente.', 'aviso', 6000);
    }
    return json;
  } catch (err) {
    console.error('Erro de rede:', err);
    return { ok: false, error: 'Erro de rede', msg: 'Não foi possível conectar ao servidor.' };
  }
}

// ============================================================
// 2. TOAST
// ============================================================
function toast(msg, tipo = 'info', duracao = 3500) {
  let el = document.getElementById('toast-global');
  if (!el) {
    el = document.createElement('div');
    el.id = 'toast-global';
    el.style.cssText = `
      position: fixed; top: 78px; right: 24px; z-index: 100001;
      padding: 14px 20px; border-radius: 6px; font-weight: 600;
      font-size: 14px; box-shadow: 0 4px 15px rgba(0,0,0,0.2);
      color: #fff; max-width: 400px; transition: opacity 0.3s;
      font-family: 'Segoe UI', sans-serif;
    `;
    document.body.appendChild(el);
  }
  const cores = { info: '#3C91E6', sucesso: '#2ECC71', erro: '#E74C3C', aviso: '#fa953d' };
  el.style.background = cores[tipo] || cores.info;
  el.textContent = msg;
  el.style.opacity = '1';
  el.style.display = 'block';
  clearTimeout(el._timeout);
  el._timeout = setTimeout(() => {
    el.style.opacity = '0';
    setTimeout(() => { el.style.display = 'none'; }, 300);
  }, duracao);
}

// ============================================================
// 3. HELPERS DE FORMULÁRIO
// ============================================================
function getVal(id) {
  const el = document.getElementById(id);
  return el ? el.value.trim() : '';
}

function setVal(id, valor) {
  const el = document.getElementById(id);
  if (el) el.value = valor ?? '';
}

function getMultiSelect(id) {
  const el = document.getElementById(id);
  if (!el) return [];
  return Array.from(el.selectedOptions).map(o => o.value);
}

function limparForm(prefixo) {
  document.querySelectorAll(`[id^="${prefixo}"]`).forEach(el => {
    if (el.tagName === 'INPUT' || el.tagName === 'TEXTAREA') el.value = '';
    if (el.tagName === 'SELECT') el.selectedIndex = el.multiple ? -1 : 0; // lista múltipla: nada marcado
  });
}

// ============================================================
// 4. PREENCHER SELECT
// ============================================================
function popularSelect(selectId, itens, valorKey, rotuloKey, placeholder = 'Selecione...') {
  const sel = document.getElementById(selectId);
  if (!sel) return;
  sel.innerHTML = `<option value="">${placeholder}</option>`;
  itens.forEach(item => {
    const opt = document.createElement('option');
    opt.value = item[valorKey];
    opt.textContent = item[rotuloKey];
    sel.appendChild(opt);
  });
}

// ============================================================
// 5. CONFIRMAR
// ============================================================
function confirmar(msg) {
  return window.confirm(msg);
}