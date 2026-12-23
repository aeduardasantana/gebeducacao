const explanations = {
  inicio: 'Esta é a bolsa para retomar o Ensino Médio. Primeiro você paga cento e cinquenta reais pela ativação. Depois paga onze parcelas de setenta e quatro reais pelo curso.',
  jornada: 'Se você interrompeu o Ensino Fundamental ou o Ensino Médio, pode retomar seus estudos pela EJA. O GEB acompanha você durante a jornada.',
  estudo: 'Você tem acesso a todo o conteúdo do primeiro, segundo e terceiro ano pelo celular ou computador. O prazo informado vai de seis a doze meses, conforme seu ritmo de estudo.',
  beneficios: 'Concluir o Ensino Médio pode ajudar você a atender requisitos de trabalho, concursos e graduação. Cada oportunidade tem seus próprios requisitos.',
  passos: 'Abra o formulário da bolsa, preencha seus dados e pague a adesão. Você receberá por e-mail o documento que comprova a adesão. A equipe enviará os dados de acesso ao conteúdo para o mesmo e-mail em até sete dias úteis.',
  valores: 'A ativação custa cento e cinquenta reais. Você pode pagar por Pix, boleto ou cartão. No cartão, pode parcelar em até doze vezes de quinze reais e quarenta e nove centavos. Depois são onze parcelas de setenta e quatro reais do curso.',
  geb: 'O GEB acompanha você durante a jornada e ajuda com orientações. A Nexus é responsável pela plataforma, pelo suporte acadêmico e pela certificação.',
  duvidas: 'Abra uma pergunta para ver a resposta. Você pode saber mais sobre documentos, prazo, matrícula e carteirinha de estudante.',
  futuro: 'Para contratar, toque em garantir minha bolsa. Você será direcionado ao formulário do programa Bolsa Mais Brasil.'
};
let currentButton = null;
let currentPanel = null;
function closeExplanation() {
  if ('speechSynthesis' in window) window.speechSynthesis.cancel();
  if (currentPanel) currentPanel.remove();
  if (currentButton) currentButton.setAttribute('aria-expanded','false');
  currentButton = null;
  currentPanel = null;
}
document.querySelectorAll('.audio-trigger').forEach(function (button) {
  const heading = button.parentElement.querySelector('h1,h2');
  button.setAttribute('aria-label','Ouvir explicação: ' + heading.textContent);
  button.addEventListener('click', function () {
    const wasOpen = currentButton === button;
    closeExplanation();
    if (wasOpen) return;
    const panel = document.createElement('div');
    panel.className = 'audio-panel';
    const text = document.createElement('p');
    text.textContent = explanations[button.dataset.topic] || '';
    const stop = document.createElement('button');
    stop.type = 'button';
    stop.textContent = 'Fechar explicação e áudio';
    stop.addEventListener('click', function () { closeExplanation(); button.focus(); });
    panel.append(text, stop);
    button.parentElement.after(panel);
    currentButton = button;
    currentPanel = panel;
    button.setAttribute('aria-expanded','true');
    if ('speechSynthesis' in window && 'SpeechSynthesisUtterance' in window) {
      const spokenText = text.textContent
        .replace(/\bEJA\b/gi, 'Eja, Educação de Jovens e Adultos')
        .replace(/\bGEB\b/gi, 'Geb');
      const speech = new SpeechSynthesisUtterance(spokenText);
      speech.lang = 'pt-BR';
      speech.rate = 0.9;
      window.speechSynthesis.speak(speech);
    }
  });
});
window.addEventListener('pagehide', closeExplanation);

(function () {
  const endpoint = 'https://script.google.com/macros/s/AKfycbznm7CIktnJevloFZiKvJAicrDjuqiA0VTqzGWRFUswqXRh2EQE9UfvlgBpLdsM10g/exec';
  const checkout = 'https://www.embaixadoresdosaber.com.br/oferta/MTgxNTI3MDc=/MjYwMg==#buyBTN';
  const dialog = document.getElementById('lead-dialog');
  const form = document.getElementById('lead-form');
  const status = form.querySelector('.lead-status');
  const submit = form.querySelector('button[type="submit"]');
  const close = dialog.querySelector('.lead-close');
  let placement = '';
  let busy = false;
  let opener = null;
  function track(event) {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({event:event, offer:'nexus_eja_ensino_medio', placement:placement});
    if (typeof window.gtag === 'function' && ['eja_contato_registrado','eja_checkout_click'].includes(event)) {
      window.gtag('event', event, {send_to:'G-8XHMJDE2M3', offer:'nexus_eja_ensino_medio', placement:placement, transport_type:'beacon'});
    }
  }
  function setBusy(value) {
    busy = value;
    submit.disabled = value;
    close.disabled = value;
  }
  document.querySelectorAll('[data-buy]').forEach(function (link) {
    link.addEventListener('click', function (event) {
      event.preventDefault();
      placement = link.dataset.buy;
      opener = link;
      status.textContent = '';
      dialog.showModal();
      form.elements.nome.focus();
    });
  });
  close.addEventListener('click', function () { if (!busy) dialog.close(); });
  dialog.addEventListener('cancel', function (event) { if (busy) event.preventDefault(); });
  dialog.addEventListener('close', function () { if (opener) opener.focus(); });
  form.addEventListener('submit', async function (event) {
    event.preventDefault();
    if (busy || !form.reportValidity()) return;
    const data = new FormData(form);
    const name = String(data.get('nome') || '').trim();
    const phone = String(data.get('whatsapp') || '').replace(/\D/g, '');
    if (name.length < 2) {
      status.textContent = 'Informe seu nome.';
      form.elements.nome.focus();
      return;
    }
    if (!/^(55)?[1-9]\d[2-9]\d{7,8}$/.test(phone)) {
      status.textContent = 'Confira o WhatsApp com DDD.';
      form.elements.whatsapp.focus();
      return;
    }
    const body = new URLSearchParams({
      nome:name, whatsapp:phone, consentimento:'sim',
      campanha:(new URLSearchParams(window.location.search).get('utm_campaign') || '').slice(0,100)
    });
    setBusy(true);
    status.textContent = 'Registrando…';
    const controller = new AbortController();
    const timeout = window.setTimeout(function () { controller.abort(); }, 15000);
    try {
      const response = await fetch(endpoint, {method:'POST', body:body, signal:controller.signal});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error('Registro indisponível');
      track('eja_contato_registrado');
      track('eja_checkout_click');
      try {
        sessionStorage.setItem('eja_payment_handoff', String(Date.now()));
        window.location.assign('./confirmacao/');
      } catch (error) {
        window.location.assign(checkout);
      }
    } catch (error) {
      status.textContent = 'Não foi possível registrar. Tente novamente.';
    } finally {
      window.clearTimeout(timeout);
      setBusy(false);
    }
  });
})();
