// Optional integration point. Configure Google Tag Manager on the host site
// before using this event as a Google Ads conversion.
document.querySelectorAll('[data-buy]').forEach(function (link) {
  link.addEventListener('click', function () {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
      event: 'eja_checkout_click',
      offer: 'nexus_eja_ensino_medio',
      placement: link.dataset.buy
    });
  });
});

// Explicações em linguagem simples, com leitura opcional pelo navegador.
let activeExplanation = null;
function stopExplanation() {
  if ('speechSynthesis' in window) window.speechSynthesis.cancel();
  if (activeExplanation) activeExplanation.textContent = '';
  activeExplanation = null;
}
document.querySelectorAll('.explain').forEach(function (panel) {
  const status = panel.querySelector('.audio-status');
  panel.querySelector('.listen').addEventListener('click', function () {
    stopExplanation();
    if (!('speechSynthesis' in window) || !('SpeechSynthesisUtterance' in window)) {
      status.textContent = 'Áudio indisponível neste navegador. A explicação está acima.';
      return;
    }
    const speech = new SpeechSynthesisUtterance(panel.querySelector('.explain-text').textContent);
    speech.lang = 'pt-BR';
    speech.rate = 0.9;
    activeExplanation = status;
    status.textContent = 'Reproduzindo explicação.';
    speech.onend = function () { if (activeExplanation === status) { status.textContent = ''; activeExplanation = null; } };
    speech.onerror = function () { if (activeExplanation === status) { status.textContent = 'Não foi possível reproduzir o áudio.'; activeExplanation = null; } };
    window.speechSynthesis.speak(speech);
  });
  panel.querySelector('.stop-audio').addEventListener('click', stopExplanation);
  panel.addEventListener('toggle', function () { if (!panel.open && activeExplanation === status) stopExplanation(); });
});
window.addEventListener('pagehide', stopExplanation);
