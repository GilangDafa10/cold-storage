// Presentation only: credential validation and submission stay on the server.
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-login-reveal]');
    if (!button) return;

    const input = document.getElementById(button.getAttribute('aria-controls'));
    if (!input) return;

    const reveal = input.type === 'password';
    input.type = reveal ? 'text' : 'password';
    button.setAttribute('aria-pressed', String(reveal));
    button.setAttribute('aria-label', `${reveal ? 'Sembunyikan' : 'Tampilkan'} ${input.name === 'pin' ? 'PIN' : 'password'}`);
});
