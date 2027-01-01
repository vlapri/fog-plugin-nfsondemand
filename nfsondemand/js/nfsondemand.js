/*
 * NFS On Demand: makes the plugin's forms post.
 *
 * FOG 1.8's fog.common.js (disableFormDefaults) cancels the native submit of
 * every form on a page, because FOG's own pages post through JavaScript. The
 * plugin's pages use plain forms, so this file posts them past that block the
 * way FOG's own fog.network.netdns.js does: HTMLFormElement.submit() fires no
 * submit event.
 *
 * Only forms marked data-nfsod are handled. A form with data-nfsod-confirm
 * asks that question first, and Cancel posts nothing.
 */
(function () {
  'use strict';
  if (window.nfsodFormsBound) {
    return;
  }
  window.nfsodFormsBound = true;

  document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || !form.hasAttribute || !form.hasAttribute('data-nfsod')) {
      return;
    }
    e.preventDefault();
    if (form.getAttribute('data-nfsod-busy') === '1') {
      return;
    }
    var question = form.getAttribute('data-nfsod-confirm');
    if (question && !window.confirm(question)) {
      return;
    }
    // form.submit() does not send the clicked button, so carry its value.
    var button = e.submitter;
    if (button && button.name) {
      var field = document.createElement('input');
      field.type = 'hidden';
      field.name = button.name;
      field.value = button.value;
      form.appendChild(field);
    }
    form.setAttribute('data-nfsod-busy', '1');
    HTMLFormElement.prototype.submit.call(form);
  }, false);

  // Back/forward cache: a form that posted once must post again.
  window.addEventListener('pageshow', function () {
    var busy = document.querySelectorAll('form[data-nfsod-busy]');
    for (var i = 0; i < busy.length; i++) {
      busy[i].removeAttribute('data-nfsod-busy');
    }
  });
}());
