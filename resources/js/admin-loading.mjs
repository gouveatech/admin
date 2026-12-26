document.addEventListener('submit', (event) => {
  const form = event.target;
  if (!(form instanceof HTMLFormElement) || form.method.toLowerCase() === 'get' || form.dataset.gtAdminPending === '1') {
    return;
  }

  form.dataset.gtAdminPending = '1';
  form.setAttribute('aria-busy', 'true');
  const status = document.createElement('p');
  status.className = 'gt-admin-progress';
  status.setAttribute('role', 'status');
  status.textContent = 'Processando…';
  form.append(status);
}, { capture: true });
