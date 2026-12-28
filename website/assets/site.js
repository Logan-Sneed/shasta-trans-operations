const menu = document.querySelector('.menu');
const toggle = document.querySelector('.login');
function closeMenus() {
  for (const b of document.querySelectorAll('button[aria-expanded]')) b.setAttribute('aria-expanded', 'false');
}
document.querySelectorAll('.menu,.sub,.login').forEach(button => {
  button.addEventListener('click', () => {
    const open = button.getAttribute('aria-expanded') !== 'true';
    if (button === menu || innerWidth > 980) closeMenus();
    else for (const child of document.querySelectorAll('nav [aria-expanded]')) child.setAttribute('aria-expanded','false');
    button.setAttribute('aria-expanded', String(open));
  });
});
document.addEventListener('click', e => { if (!e.target.closest('header') || e.target.closest('a')) closeMenus(); });
document.addEventListener('focusin', e => { if (!e.target.closest('header')) closeMenus(); });
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') {
    const opener = menu.getAttribute('aria-expanded') === 'true' ? menu : toggle;
    closeMenus();
    opener.focus();
  }
});

const send = document.getElementById('send');
if (send) {
  const form = document.getElementById('quote');
  const result = document.getElementById('result');
  form.addEventListener('input', () => { result.textContent = ''; });
  send.addEventListener('click', () => {
    if (!form.reportValidity()) return;
    const fields = form.querySelectorAll('input');
    result.textContent = 'Shipment ready for review · ' + fields[0].value + ' → ' + fields[1].value +
      ' · ' + fields[6].value + ' pallets · ' + fields[7].value + ' ' +
      form.querySelector('input[type="number"]').closest('fieldset').querySelector('select').value.toLowerCase() +
      '. Visible on this page only.';
    result.scrollIntoView({ block: 'nearest' });
  });
}

const auth = document.querySelector('#login');
if (auth) {
  const error = document.querySelector('#error');
  const submit = auth.querySelector('button');
  const portal = document.querySelector('[data-portal]').dataset.portal;
  if (location.protocol === 'file:') {
    for (const input of auth.elements) input.disabled = true;
    error.textContent = 'Start python run.py in the extracted folder and open the address printed in the terminal.';
  }
  auth.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    error.textContent = '';
    try {
      const response = await fetch('/api/login', {
        method: 'POST', headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({portal, username:auth.elements.username.value, password:auth.elements.password.value})
      });
      if (response.ok) {
        auth.reset();
        location.replace(portal === 'employee' ? '/operations' : '/customer');
        return;
      }
      error.textContent = (await response.json()).error;
      auth.elements.password.value = '';
    } catch {
      error.textContent = 'Local application unavailable. Check the server and try again.';
    }
    submit.disabled = false;
  });
}
