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
  if (e.key === 'Escape' && menu) {
    const opener = menu.getAttribute('aria-expanded') === 'true' ? menu : toggle;
    closeMenus();
    opener.focus();
  }
});

const send = document.getElementById('send');
if (send) {
  const form = document.getElementById('quote');
  const result = document.getElementById('result');
  form.addEventListener('submit', event => event.preventDefault());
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
