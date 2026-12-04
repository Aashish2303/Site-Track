(() => {
  'use strict';
  const fragment = new URLSearchParams(location.hash.slice(1));
  const token = fragment.get('token');
  const company = fragment.get('company_code');
  const companyInput = document.getElementById('reset_company_code');
  if (companyInput && company && /^[A-Z][A-Z0-9]{2,23}$/.test(company)) companyInput.value = company;
  const input = document.getElementById('reset_token');
  if (input && token && /^[a-f0-9]{64}$/.test(token)) input.value = token;
  if (location.hash) history.replaceState(null, '', location.pathname);
})();

// Privacy release: recoverable passwords and legacy public upload fixtures removed.
