/** Explicit same-origin POSTs for administrative mutations. */
window.corePost = async function (url, fields = {}) {
    const target = new URL(url, window.location.origin);
    if (target.origin !== window.location.origin) throw new Error('Destino inválido.');
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) throw new Error('Atualize a página antes de continuar.');
    const body = new URLSearchParams(fields);
    body.set('_csrf', token);
    const response = await fetch(target, {method: 'POST', credentials: 'same-origin', headers: {'X-CSRF-Token': token}, body});
    if (!response.ok || response.redirected && new URL(response.url).pathname.endsWith('/login.php')) {
        throw new Error('Não foi possível concluir a operação. Atualize a página e tente novamente.');
    }
    return response;
};
