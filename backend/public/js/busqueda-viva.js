/*
 * Búsqueda en vivo para las listas del panel.
 *
 * Un formulario con data-busqueda-viva="id-del-destino" se envía solo mientras
 * se escribe, y el servidor devuelve únicamente la tabla (cabecera X-Parcial),
 * que reemplaza al contenido del destino. La paginación del destino también se
 * carga así. La dirección del navegador se actualiza, de modo que recargar o
 * compartir el enlace muestra lo mismo. Sin JavaScript, el formulario funciona
 * como uno normal.
 */
(() => {
    const formulario = document.querySelector('[data-busqueda-viva]');
    if (!formulario) return;

    const destino = document.getElementById(formulario.dataset.busquedaViva);
    let espera = null;
    let peticion = null;

    const direccion = () => {
        const parametros = new URLSearchParams(new FormData(formulario));
        for (const [clave, valor] of [...parametros]) {
            if (valor === '') parametros.delete(clave);
        }
        const base = formulario.action.split('?')[0];
        return parametros.toString() ? `${base}?${parametros}` : base;
    };

    // Los enlaces marcados (por ejemplo, "Descargar lista en Excel") siguen a los filtros.
    const actualizarEnlaces = (url) => {
        const filtros = new URL(url, location.href).searchParams;
        filtros.delete('page');
        document.querySelectorAll('[data-con-filtros]').forEach((enlace) => {
            const destinoEnlace = new URL(enlace.href);
            destinoEnlace.search = filtros.toString();
            enlace.href = destinoEnlace.toString();
        });
    };

    const cargar = (url) => {
        peticion?.abort();
        peticion = new AbortController();
        destino.classList.add('cargando');
        destino.setAttribute('aria-busy', 'true');

        fetch(url, { headers: { 'X-Parcial': '1', Accept: 'text/html' }, signal: peticion.signal, credentials: 'same-origin' })
            // Solo se acepta la tabla que el servidor marca como parcial. Cualquier
            // otra respuesta (un error, o el inicio de sesión si la sesión venció)
            // se abre como página completa.
            .then((respuesta) => (respuesta.ok && respuesta.headers.get('X-Parcial') === '1' ? respuesta.text() : Promise.reject(respuesta)))
            .then((html) => {
                destino.innerHTML = html;
                history.replaceState(null, '', url);
                actualizarEnlaces(url);
            })
            .catch((error) => {
                if (error.name !== 'AbortError') location.href = url;
            })
            .finally(() => {
                destino.classList.remove('cargando');
                destino.removeAttribute('aria-busy');
            });
    };

    formulario.addEventListener('input', (evento) => {
        clearTimeout(espera);
        // Al escribir se espera una pausa breve; un cambio de lista o casilla va al instante.
        espera = setTimeout(() => cargar(direccion()), evento.target.type === 'search' ? 220 : 0);
    });

    formulario.addEventListener('submit', (evento) => {
        evento.preventDefault();
        clearTimeout(espera);
        cargar(direccion());
    });

    destino.addEventListener('click', (evento) => {
        const enlace = evento.target.closest('.pagination a');
        if (!enlace) return;
        evento.preventDefault();
        cargar(enlace.href);
        destino.scrollIntoView({ block: 'start', behavior: 'smooth' });
    });
})();
