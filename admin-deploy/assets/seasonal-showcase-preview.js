(() => {
    'use strict';

    const root = document.querySelector('[data-seasonal-preview]');
    const placeholder = document.querySelector('[data-seasonal-preview-placeholder]');
    if (!root || window.parent === window) return;
    const origin = window.location.origin;
    const abort = new AbortController();
    let instance;
    let measureFrame;
    let disposed = false;
    let previousHeight = 0;
    const send = payload => window.parent.postMessage(payload, origin);
    const measure = () => {
        if (disposed) return;
        window.cancelAnimationFrame(measureFrame);
        measureFrame = window.requestAnimationFrame(() => {
            // body has its content height, independently of the iframe viewport's previous height.
            const height = Math.max(1, Math.ceil(document.body.getBoundingClientRect().height));
            if (height === previousHeight) return;
            previousHeight = height;
            send({ type: 'seasonal-preview:height', height });
        });
    };
    window.addEventListener('message', event => {
        if (event.source !== window.parent || event.origin !== origin || disposed) return;
        const data = event.data;
        if (!data || data.type !== 'seasonal-preview:update' || !data.config
            || typeof data.config !== 'object' || Array.isArray(data.config)
            || !Array.isArray(data.config.cards) || !window.N1SeasonalShowcase?.mount) return;
        try {
            instance = window.N1SeasonalShowcase.mount(root, data.config, {
                preview: true,
                assetBaseUrl: document.body.dataset.seasonalAssetBase,
                focusCardId: typeof data.focusCardId === 'string' ? data.focusCardId : undefined
            });
            if (placeholder) {
                placeholder.hidden = !root.hidden;
                placeholder.textContent = 'Добавьте и включите карточку с названием, изображением и страницей услуги — она появится здесь.';
            }
            measure();
        } catch (error) {
            if (placeholder && root.hidden) {
                placeholder.hidden = false;
                placeholder.textContent = 'Не удалось построить предпросмотр. Проверьте настройки карточек.';
            }
            measure();
        }
    }, { signal: abort.signal });
    const observer = 'ResizeObserver' in window ? new ResizeObserver(measure) : null;
    observer?.observe(document.body);
    window.addEventListener('resize', measure, { signal: abort.signal });
    window.addEventListener('load', measure, { signal: abort.signal });
    root.addEventListener('load', measure, { capture: true, signal: abort.signal });
    window.addEventListener('pageshow', measure, { signal: abort.signal });
    window.addEventListener('pagehide', event => {
        if (event.persisted) return;
        disposed = true;
        instance?.destroy();
        observer?.disconnect();
        abort.abort();
        window.cancelAnimationFrame(measureFrame);
    }, { signal: abort.signal });
    if (document.fonts?.ready) document.fonts.ready.then(measure);
    if (window.N1SeasonalShowcase?.mount) {
        send({ type: 'seasonal-preview:ready' });
    } else if (placeholder) {
        placeholder.textContent = 'Не удалось загрузить компонент предпросмотра. Обновите редактор.';
    }
    measure();
})();
