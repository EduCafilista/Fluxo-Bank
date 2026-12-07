(()=>{'use strict';
const $=(s,scope=document)=>scope.querySelector(s);
const sidebar = $('#sidebar');
const overlay = $('[data-sidebar-overlay]');
const menu = $('[data-toggle-sidebar]');
function atualizarMenu(aberto) {
  sidebar?.classList.toggle('open', aberto);
  overlay?.classList.toggle('show', aberto);
  menu?.setAttribute('aria-expanded', String(aberto));
}
menu?.addEventListener('click', () => {
  const aberto = !sidebar?.classList.contains('open');
  atualizarMenu(aberto);
  if (aberto) $('.side-nav a', sidebar)?.focus();
});
overlay?.addEventListener('click', () => { atualizarMenu(false); menu?.focus(); });
document.addEventListener('keydown', (event) => {
  if (event.key === 'Escape' && sidebar?.classList.contains('open')) {
    atualizarMenu(false);
    menu?.focus();
  }
});
for(const btn of document.querySelectorAll('[data-toggle-password]')){btn.addEventListener('click',()=>{const input=document.getElementById(btn.dataset.togglePassword);if(input){input.type=input.type==='password'?'text':'password';btn.setAttribute('aria-label',input.type==='password'?'Mostrar senha':'Ocultar senha')}})}
for(const btn of document.querySelectorAll('[data-toggle-balance]')){btn.addEventListener('click',()=>{const element=$('[data-balance-amount]');if(!element)return;const hidden=element.dataset.hidden==='1';element.textContent=hidden?element.dataset.value:'R$ ••••••';element.dataset.hidden=hidden?'0':'1';btn.setAttribute('aria-label',hidden?'Ocultar saldo':'Mostrar saldo')})}
for(const btn of document.querySelectorAll('[data-copy]')){btn.addEventListener('click',async()=>{const value=btn.dataset.copy||document.getElementById(btn.dataset.copyTarget)?.textContent?.trim();if(!value)return;try{await navigator.clipboard.writeText(value);const old=btn.textContent;btn.textContent='Copiado!';setTimeout(()=>btn.textContent=old,1600)}catch(_){alert('Selecione o texto para copiar.')}})}
const dialogo = $('#action-confirm');
const confirmar = $('[data-accept-confirm]');
let formularioPendente = null;
for (const form of document.querySelectorAll('form[data-confirm]')) {
  form.addEventListener('submit', (event) => {
    if (form.dataset.confirmed === 'yes') {
      delete form.dataset.confirmed;
      return;
    }
    event.preventDefault();
    const mensagem = form.dataset.confirm || 'Confira os dados antes de continuar.';
    if (!dialogo?.showModal) {
      if (window.confirm(mensagem)) {
        form.dataset.confirmed = 'yes';
        form.requestSubmit(event.submitter);
      }
      return;
    }
    formularioPendente = { form, botao: event.submitter };
    $('#confirm-title').textContent = form.dataset.confirmTitle || 'Confirme esta operação';
    $('#confirm-message').textContent = mensagem;
    confirmar.textContent = form.dataset.confirmAction || 'Sim, confirmar';
    confirmar.classList.toggle('btn-danger', form.hasAttribute('data-confirm-danger'));
    confirmar.classList.toggle('btn-primary', !form.hasAttribute('data-confirm-danger'));
    dialogo.showModal();
  });
}
$('[data-cancel-confirm]')?.addEventListener('click', () => dialogo.close());
confirmar?.addEventListener('click', () => {
  if (!formularioPendente) return;
  const { form, botao } = formularioPendente;
  dialogo.close();
  form.dataset.confirmed = 'yes';
  form.requestSubmit(botao);
});
dialogo?.addEventListener('close', () => { formularioPendente = null; });

function abrirCartaoDoHistorico() {
  const cartao = document.getElementById(window.location.hash.slice(1));
  const historico = cartao?.closest('.card-history');
  if (!historico) return;
  historico.open = true;
  cartao.scrollIntoView({ block: 'nearest' });
}
abrirCartaoDoHistorico();
window.addEventListener('hashchange', abrirCartaoDoHistorico);
for (const form of document.querySelectorAll('[data-registration]')) {
  const perfil = $('[data-register-role]', form);
  const tipo = $('[data-register-type]', form);
  function mostrar(seletor, visivel) {
    const bloco = $(seletor, form);
    bloco.hidden = !visivel;
    for (const campo of bloco.querySelectorAll('input, select')) {
      campo.disabled = !visivel;
      if (campo.tagName === 'INPUT') campo.required = visivel;
    }
  }
  function atualizarCadastro() {
    const cliente = !perfil || perfil.value === 'CLIENTE';
    const pj = cliente && tipo.value === 'PJ';
    mostrar('[data-register-client]', cliente);
    mostrar('[data-register-name]', !pj);
    mostrar('[data-register-pf]', cliente && !pj);
    mostrar('[data-register-pj]', pj);
  }
  perfil?.addEventListener('change', atualizarCadastro);
  tipo.addEventListener('change', atualizarCadastro);
  atualizarCadastro();
}
for (const sel of document.querySelectorAll('[data-key-type]')) {
    const input = sel.form?.querySelector('[data-key-value]');
    if (!input) continue;
    const sincronizarChave = () => {
        input.disabled = sel.value === 'ALEATORIA';
        input.required = !input.disabled;
        input.type = { EMAIL: 'email', TELEFONE: 'tel' }[sel.value] || 'text';
        input.inputMode = { CPF: 'numeric', CNPJ: 'numeric', TELEFONE: 'tel', EMAIL: 'email' }[sel.value] || 'text';
        input.placeholder = {
            ALEATORIA: 'Gerada automaticamente',
            CPF: 'CPF do titular',
            CNPJ: 'CNPJ do titular',
            EMAIL: 'E-mail do cadastro',
            TELEFONE: '(34) 99999-1234'
        }[sel.value] || '';
        if (input.disabled) input.value = '';
    };
    sel.addEventListener('change', sincronizarChave);
    sincronizarChave();
}
})();
