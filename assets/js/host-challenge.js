// assets/js/host-challenge.js — InfinityFree protege el sitio con una cookie que caduca a las ~6 h. Sin ella responde a
// CUALQUIER petición con una página que la vuelve a crear en el navegador, así que lo enviado no llega a PHP (la app
// mostraba «respuesta inválida»). Aquí se detecta, se pasa la comprobación en un iframe oculto y se repite la petición.
// Repetirla es seguro: la primera nunca llegó a la aplicación. Cargar antes que cualquier otro código que use fetch.
(() => {
    const send = window.fetch.bind(window);

    async function intercepted(res) {
        if (!(res.headers.get('content-type') || '').includes('text/html')) return false;
        return /slowAES|\/aes\.js/.test(await res.clone().text());
    }

    let passing = null;   // varias peticiones a la vez comparten la misma comprobación
    function passChallenge() {
        passing ??= new Promise(resolve => {
            const frame = document.createElement('iframe');
            const done  = () => { clearTimeout(limit); frame.remove(); passing = null; resolve(); };
            const limit = setTimeout(done, 10000);
            frame.hidden = true;
            // deploy-check responde JSON: cuando el iframe lo muestra, la cookie ya está puesta
            frame.addEventListener('load', () => {
                if (frame.contentDocument?.body?.textContent.trim().startsWith('{')) done();
            });
            frame.src = '/deploy-check';
            document.body.appendChild(frame);
        });
        return passing;
    }

    window.fetch = async (input, init) => {
        const res = await send(input, init);
        if (!await intercepted(res)) return res;
        await passChallenge();
        return send(input, init);
    };
})();
