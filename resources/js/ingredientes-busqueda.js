const ESPERA_BUSQUEDA_MS = 400;
const TIEMPO_LIMITE_MS = 15000;

export function inicializarBusquedaIngredientes() {
    const formulario = document.getElementById("filtros-ingredientes");
    const listado = document.getElementById("listado-ingredientes");

    if (!formulario || !listado) {
        return;
    }

    const entrada = formulario.elements.namedItem("buscar");
    const estado = document.getElementById("estado-busqueda-ingredientes");
    const limpiar = document.getElementById("limpiar-busqueda-ingredientes");
    const reintentar = document.getElementById("reintentar-busqueda-ingredientes");

    let temporizadorBusqueda;
    let controladorActivo;
    let consultaPendiente;

    function urlBusqueda() {
        const url = new URL(formulario.action);
        const termino = entrada.value.trim();
        limpiar.hidden = termino === "";

        if (termino !== "") {
            url.searchParams.set("buscar", termino);
        }

        return url;
    }

    function programarConsulta(url, historial, espera = 0) {
        clearTimeout(temporizadorBusqueda);
        controladorActivo?.abort();
        controladorActivo = null;
        consultaPendiente = { url, historial };
        listado.setAttribute("aria-busy", "false");
        estado.textContent = "";
        reintentar.hidden = true;

        if (espera > 0) {
            temporizadorBusqueda = setTimeout(() => consultar(url, historial), espera);
        } else {
            consultar(url, historial);
        }
    }

    async function consultar(url, historial) {
        const controlador = new AbortController();
        controladorActivo = controlador;
        let expirada = false;
        listado.setAttribute("aria-busy", "true");
        estado.textContent = "Buscando ingredientes…";

        const limite = setTimeout(() => {
            expirada = true;
            controlador.abort();
        }, TIEMPO_LIMITE_MS);

        try {
            const respuesta = await fetch(url, {
                headers: { Accept: "application/json", "X-Requested-With": "XMLHttpRequest" },
                signal: controlador.signal,
                cache: "no-store",
            });

            if (controladorActivo !== controlador) {
                return;
            }

            if (respuesta.redirected || respuesta.status === 401 || respuesta.status === 403) {
                window.location.assign(formulario.dataset.loginUrl);
                return;
            }

            if (!respuesta.ok || respuesta.headers.get("X-Listado-Ingredientes") !== "1") {
                throw new Error(`Respuesta inesperada: ${respuesta.status}`);
            }

            const html = await respuesta.text();
            controlador.signal.throwIfAborted();
            if (controladorActivo !== controlador) {
                return;
            }

            listado.innerHTML = html;
            if (historial === "push") {
                window.history.pushState(null, "", url);
            } else if (historial === "replace") {
                window.history.replaceState(null, "", url);
            }

            estado.textContent = "";
        } catch {
            if (controladorActivo === controlador) {
                estado.textContent = expirada
                    ? "La búsqueda tardó demasiado. Vuelve a intentarlo."
                    : "No se pudo actualizar el catálogo. Vuelve a intentarlo.";
                reintentar.hidden = false;
            }
        } finally {
            clearTimeout(limite);
            if (controladorActivo === controlador) {
                controladorActivo = null;
                listado.setAttribute("aria-busy", "false");
            }
        }
    }

    entrada.addEventListener("input", (evento) => {
        if (!evento.isComposing) {
            programarConsulta(urlBusqueda(), "replace", ESPERA_BUSQUEDA_MS);
        }
    });

    formulario.addEventListener("submit", (evento) => {
        evento.preventDefault();
        programarConsulta(urlBusqueda(), "replace");
    });

    limpiar.addEventListener("click", (evento) => {
        if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
            return;
        }

        evento.preventDefault();
        entrada.value = "";
        entrada.focus();
        programarConsulta(urlBusqueda(), "replace");
    });

    reintentar.addEventListener("click", () => {
        programarConsulta(consultaPendiente.url, consultaPendiente.historial);
    });

    listado.addEventListener("click", (evento) => {
        const enlace = evento.target.closest("[data-paginacion-ingredientes] a[href]");
        if (!enlace || evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) {
            return;
        }

        evento.preventDefault();
        const url = new URL(enlace.href);

        if ((url.searchParams.get("buscar") ?? "") !== entrada.value.trim()) {
            programarConsulta(urlBusqueda(), "replace");
            return;
        }

        programarConsulta(url, "push");
    });

    window.addEventListener("popstate", () => {
        const url = new URL(window.location.href);
        entrada.value = url.searchParams.get("buscar") ?? "";
        limpiar.hidden = entrada.value.trim() === "";
        programarConsulta(url, null);
    });
}
