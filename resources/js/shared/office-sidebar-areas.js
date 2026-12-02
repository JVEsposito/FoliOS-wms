/**
 * Gajos desplegables del menú lateral de Oficina. Cada área es un botón que abre o pliega sus
 * oficinas ahí mismo, sin cambiar de pantalla: solo se navega al elegir una oficina. Funciona
 * como acordeón (un área abierta a la vez) para que una lista larga no haga perder el foco.
 * La lista plegada queda inerte: no recibe foco ni la anuncia el lector de pantalla.
 */

/** Abre `button` y pliega las demás; si ya estaba abierta, la pliega. Devuelve si quedó abierta. */
export function toggleOfficeArea(buttons, button, panelOf) {
    const open = button.getAttribute('aria-expanded') !== 'true';
    buttons.forEach((candidate) => {
        const expanded = candidate === button && open;
        candidate.setAttribute('aria-expanded', String(expanded));
        const panel = panelOf(candidate);
        if (panel) panel.inert = !expanded;
    });

    return open;
}

function reducedMotion() {
    return typeof window.matchMedia === 'function'
        && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
}

// Si el área abierta queda bajo el borde del menú, se desplaza lo justo para verla, sin
// esconder su gajo por arriba.
function revealOpenedArea(container, button, panel) {
    if (!container || !panel) return;
    const reveal = () => {
        const box = container.getBoundingClientRect();
        const overflow = panel.getBoundingClientRect().bottom - box.bottom;
        if (overflow <= 0) return;
        const room = button.getBoundingClientRect().top - box.top - 8;
        const top = Math.max(0, Math.min(overflow + 8, room));
        if (top > 0) container.scrollBy({ top, behavior: reducedMotion() ? 'auto' : 'smooth' });
    };
    if (reducedMotion()) {
        reveal();
        return;
    }
    let done = false;
    const finish = () => {
        if (done) return;
        done = true;
        reveal();
    };
    panel.addEventListener('transitionend', (event) => {
        if (event.target === panel && event.propertyName === 'grid-template-rows') finish();
    }, { once: true });
    window.setTimeout(finish, 450);
}

export function initializeOfficeSidebarAreas(root = document) {
    const areas = root.querySelector('[data-office-areas]');
    if (!areas || areas.dataset.officeAreasReady === 'true') return;
    areas.dataset.officeAreasReady = 'true';

    const buttons = () => [...areas.querySelectorAll('button[data-domain-key]')];
    const panelOf = (button) => root.getElementById?.(button.getAttribute('aria-controls'))
        || areas.querySelector(`#${CSS.escape(button.getAttribute('aria-controls') || '')}`);

    areas.addEventListener('click', (event) => {
        const button = event.target instanceof Element ? event.target.closest('button[data-domain-key]') : null;
        if (!button || !areas.contains(button)) return;
        event.preventDefault();
        const opened = toggleOfficeArea(buttons(), button, panelOf);
        if (opened) revealOpenedArea(areas.closest('.estiba-office-sidebar'), button, panelOf(button));
    });
}
