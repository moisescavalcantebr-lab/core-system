'use strict';
const tokenField = document.querySelector('[data-relationship-token]');
if (tokenField && /^[a-f0-9]{64}$/.test(location.hash.slice(1))) {
  tokenField.value = location.hash.slice(1);
  document.querySelector('[data-relationship-submit]').disabled = false;
  document.querySelector('[data-relationship-missing]').hidden = true;
  history.replaceState(null, '', location.pathname);
}
