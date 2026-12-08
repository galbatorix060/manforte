
(function () {
  'use strict';

  // Chi ha chiesto al sistema di ridurre le animazioni non vede la neve
  if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

  function creaNeve() {
    if (!document.body || document.querySelector('.neve')) return;

    var mobile = window.matchMedia && window.matchMedia('(max-width: 767.98px)').matches;
    var quanti = mobile ? 14 : 24;

    var neve = document.createElement('div');
    neve.className = 'neve';
    neve.setAttribute('aria-hidden', 'true');

    var gruppo = document.createDocumentFragment();
    for (var i = 0; i < quanti; i++) {
      var fiocco = document.createElement('span');
      var stella = Math.random() < 0.3;
      var lato = stella ? 8 + Math.random() * 5 : 2 + Math.random() * 2.5;
      var durata = 7 + Math.random() * 6;

      fiocco.className = 'fiocco ' + (stella ? 'fiocco-stella' : 'fiocco-punto') +
        (Math.random() < 0.5 ? ' verso-sinistra' : '');
      fiocco.style.left = (Math.random() * 100).toFixed(2) + '%';
      fiocco.style.width = lato.toFixed(1) + 'px';
      fiocco.style.height = lato.toFixed(1) + 'px';
      fiocco.style.animationDuration = durata.toFixed(2) + 's';
      // Ritardo negativo: all'apertura la neve è già distribuita, non parte tutta insieme
      fiocco.style.animationDelay = (-Math.random() * durata).toFixed(2) + 's';

      gruppo.appendChild(fiocco);
    }

    neve.appendChild(gruppo);
    document.body.appendChild(neve);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', creaNeve);
  } else {
    creaNeve();
  }
})();
