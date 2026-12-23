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
