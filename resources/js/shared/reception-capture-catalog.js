const root = '/api/recepciones-fruta-embalada/catalogo-pt';

/** Solo mantiene las opciones del cliente actual. Las respuestas de otra captura se descartan. */
export function createReceptionCaptureCatalog(request) {
    let generation = 0, clientId = '', origins = [];
    const articles = new Map(), pending = new Map();
    function reset() {
        generation++; clientId = ''; origins = []; articles.clear(); pending.clear();
    }
    async function loadClient(id) {
        reset(); clientId = id;
        if (!id) return false;
        const started = generation;
        const response = await request(`${root}?${new URLSearchParams({ formato: 'captura-v1', cliente_id: id })}`);
        if (started !== generation) return false;
        origins = response.origenes;
        return true;
    }
    async function loadOrigin(id) {
        if (!origins.some((origin) => origin.id === id)) return false;
        if (articles.has(id)) return true;
        if (pending.has(id)) return pending.get(id);
        const started = generation;
        const operation = (async () => {
            const response = await request(`${root}?${new URLSearchParams({ formato: 'captura-v1', cliente_id: clientId, origen_validacion_id: id })}`);
            if (started !== generation) return false;
            articles.set(id, response.articulos);
            return true;
        })();
        pending.set(id, operation);
        try { return await operation; }
        finally { if (started === generation) pending.delete(id); }
    }
    return { reset, loadClient, loadOrigin, client: () => clientId, origins: () => origins,
        articles: (id) => articles.get(id) ?? [], loaded: (id) => articles.has(id) };
}
