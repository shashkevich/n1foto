(() => {
    'use strict';

    const instances = new WeakMap();
    const themeKeys = ['primary', 'surface', 'text', 'accent', 'title', 'eyebrow', 'subtitle', 'marketing',
        'timerLabels', 'timerHeading', 'timerBackground', 'timerDigits', 'activeBorder', 'activeGlow',
        'buttonBackground', 'buttonText', 'controls'];
    const typographyLimits = {
        title: [18, 96], eyebrow: [8, 32], subtitle: [10, 40], marketing: [10, 40],
        timerHeading: [8, 32], timerLabels: [8, 24]
    };
    const mobileTypeScale = { eyebrow: .8, subtitle: 11 / 14, marketing: 11 / 12, timerHeading: 10 / 11, timerLabels: 10 / 11 };

    function mount(root, config, settings = {}) {
        if (!(root instanceof Element) || !config || typeof config !== 'object' || Array.isArray(config)
            || !Array.isArray(config.cards)) throw new TypeError('Передайте элемент и настройки сезонной витрины.');
        if (!settings || typeof settings !== 'object') settings = {};
        const previous = instances.get(root);
        const previousCardId = previous?.getActiveCardId();
        previous?.destroy();
        const preview = settings.preview === true;
        let activeCardId = settings.focusCardId || previousCardId || null;
        let destroyed = false;
        let releaseDrag = () => {};
        const abort = new AbortController();
        const timers = new Set();
        const frames = new Set();
        const observers = new Set();
        const on = (target, type, listener, options = {}) => {
            if (!target) return;
            target.addEventListener(type, listener, {
                ...(typeof options === 'boolean' ? { capture: options } : options), signal: abort.signal
            });
        };
        const later = (callback, delay) => {
            if (destroyed) return undefined;
            const timer = window.setTimeout(() => {
                timers.delete(timer);
                if (!destroyed) callback();
            }, delay);
            timers.add(timer);
            return timer;
        };
        const cancel = timer => { window.clearTimeout(timer); timers.delete(timer); };
        const queueFrame = callback => {
            if (destroyed) return undefined;
            const frame = window.requestAnimationFrame(() => {
                frames.delete(frame);
                if (!destroyed) callback();
            });
            frames.add(frame);
            return frame;
        };
        const cancelFrame = frame => { window.cancelAnimationFrame(frame); frames.delete(frame); };
        const instance = {
            getActiveCardId: () => activeCardId,
            destroy() {
                if (destroyed) return;
                destroyed = true;
                abort.abort();
                releaseDrag();
                timers.forEach(timer => window.clearTimeout(timer));
                frames.forEach(frame => window.cancelAnimationFrame(frame));
                observers.forEach(observer => observer.disconnect());
                timers.clear();
                frames.clear();
                observers.clear();
                if (instances.get(root) === instance) instances.delete(root);
            }
        };
        instances.set(root, instance);
        // A live edit may remove a color or change the artwork; do not retain the old instance's styles.
        [...themeKeys, 'background', 'transition'].forEach(name => {
            const property = name.replace(/[A-Z]/g, letter => `-${letter.toLowerCase()}`);
            root.style.removeProperty(`--seasonal-${property}`);
        });
        Object.keys(typographyLimits).forEach(name => {
            const property = name.replace(/[A-Z]/g, letter => `-${letter.toLowerCase()}`);
            root.style.removeProperty(`--seasonal-font-${property}`);
            root.style.removeProperty(`--seasonal-font-${property}-mobile`);
        });
        delete root.dataset.artwork;
        root.hidden = true;
        let assetBaseUrl = document.baseURI;
        if (typeof settings.assetBaseUrl === 'string') {
            try {
                const url = new URL(settings.assetBaseUrl, document.baseURI);
                if (['http:', 'https:'].includes(url.protocol)) assetBaseUrl = url.href;
            } catch (_) { /* Invalid preview bases fall back to the current document. */ }
        }
        const assetUrl = value => settings.assetBaseUrl ? new URL(value, assetBaseUrl).href : value;
        const now = Date.now();
        const startsAt = config.display?.startsAt ? Date.parse(config.display.startsAt) : -Infinity;
        const endsAt = config.display?.endsAt ? Date.parse(config.display.endsAt) : Infinity;
        const localPath = value => typeof value === 'string' && /^(?!\/)(?!.*(?:^|\/)\.\.(?:\/|$))[a-zA-Z0-9_./-]+$/.test(value);
        const cards = config.cards.slice(0, 100).filter(card => card && typeof card === 'object'
            && card.active && typeof card.title === 'string' && card.title.trim() && localPath(card.href) && localPath(card.image))
            .sort((a, b) => (Number(a.order) || 0) - (Number(b.order) || 0));
        if ((!preview && (!config.enabled || !(now >= startsAt && now < endsAt))) || !cards.length) {
            root.replaceChildren();
            if (!preview) { root.remove(); instance.destroy(); }
            return instance;
        }
        const escape = value => String(value ?? '').replace(/[&<>"']/g, character =>
            ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[character]);
        const arrow = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 12h15m-6-6 6 6-6 6" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>';
        const chevron = direction => `<svg width="20" height="20" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="${direction === 'prev' ? 'm14 6-6 6 6 6' : 'm10 6 6 6-6 6'}" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
        const colorValue = (value, fallback) => typeof value === 'string' && /^#[a-fA-F0-9]{6}$/.test(value) ? value : fallback;
        Object.entries(config.theme || {}).forEach(([name, value]) => {
            if (themeKeys.includes(name) && colorValue(value)) {
                const property = name.replace(/[A-Z]/g, letter => `-${letter.toLowerCase()}`);
                root.style.setProperty(`--seasonal-${property}`, value);
            }
        });
        Object.entries(typographyLimits).forEach(([name, [minimum, maximum]]) => {
            const size = config.typography?.[name];
            if (!Number.isInteger(size) || size < minimum || size > maximum) return;
            const property = name.replace(/[A-Z]/g, letter => `-${letter.toLowerCase()}`);
            root.style.setProperty(`--seasonal-font-${property}`, `${size}px`);
            let mobileSize;
            if (name === 'title') {
                const lower = Math.min(size, Math.max(minimum, size * 27 / 43));
                const upper = Math.min(size, Math.max(lower, size * 35 / 43));
                mobileSize = `clamp(${lower.toFixed(4)}px, ${(size * 6.7 / 43).toFixed(6)}vw, ${upper.toFixed(4)}px)`;
            } else {
                mobileSize = `${Math.max(minimum, size * mobileTypeScale[name]).toFixed(4)}px`;
            }
            root.style.setProperty(`--seasonal-font-${property}-mobile`, mobileSize);
        });
        const marketingText = (typeof config.marketingText === 'string'
            ? config.marketingText : 'Особенные подарки для близких и вашей команды').trim();
        const buttonText = (typeof config.buttonText === 'string' ? config.buttonText.trim() : '') || 'Смотреть варианты';
        const priceLabel = value => {
            const price = String(value ?? '').trim().replace(/^от(?=\s|\d)\s*/iu, '').trim();
            if (!price) return '';
            // Existing prices with a currency stay intact; a bare amount is displayed in rubles.
            return `от ${price}${/^[\d\s\u00a0\u202f.,]+$/u.test(price) ? ' ₽' : ''}`;
        };
        const badgeMarkup = card => {
            const text = typeof card.badge === 'string' ? card.badge.trim() : '';
            if (!text || card.badgeEnabled === false) return '';
            const colors = `--seasonal-badge-background:${colorValue(card.badgeBackgroundColor, '#ffffff')};--seasonal-badge-text:${colorValue(card.badgeTextColor, '#735485')}`;
            return `<span class="seasonal-product__badge" style="${colors}">${escape(text)}</span>`;
        };
        if (localPath(config.backgroundImage)) {
            // Resolve here: URLs inside a custom property otherwise resolve against the CSS file.
            root.style.setProperty('--seasonal-background', `url("${new URL(config.backgroundImage, assetBaseUrl).href}")`);
        }
        if (config.backgroundImage === 'img/seasonal/winter-background.svg') root.dataset.artwork = 'winter';
        const target = Date.parse(config.countdown?.target || '');
        const initialRemaining = Number.isFinite(target) ? Math.max(0, Math.ceil((target - now) / 1000)) : 0;
        const units = [
            ['days', Math.floor(initialRemaining / 86400), 'Дней'],
            ['hours', Math.floor(initialRemaining / 3600) % 24, 'Часов'],
            ['minutes', Math.floor(initialRemaining / 60) % 60, 'Минут'],
            ['seconds', initialRemaining % 60, 'Секунд']
        ];
        const digitMarkup = number => `<span class="seasonal-digit" data-value="${number}"><span class="seasonal-digit__top"><span>${number}</span></span><span class="seasonal-digit__bottom"><span>${number}</span></span></span>`;
        // Keep the wrap outside the viewport even when an editor leaves only two or three gifts.
        // Copies share the same URLs and only the nearest copy of each gift is keyboard-accessible.
        const displayCards = cards.length > 1 && cards.length < 9
            ? Array.from({ length: cards.length * Math.ceil(9 / cards.length) }, (_, index) => cards[index % cards.length])
            : cards;
        root.innerHTML = `
            <div class="seasonal-showcase__intro">
                ${config.eyebrow ? `<p class="seasonal-showcase__eyebrow">${escape(config.eyebrow)}</p>` : ''}
                <h1 id="seasonal-showcase-title">${escape(config.title)}</h1>
                <p class="seasonal-showcase__subtitle">${escape(config.subtitle)}</p>
            </div>
            ${config.countdown?.enabled && Number.isFinite(target) ? `
            <div class="seasonal-showcase__countdown">
                <p class="seasonal-showcase__countdown-label">${escape(initialRemaining ? config.countdown.label : config.countdown.completedLabel)}</p>
                <div class="seasonal-countdown" role="timer" aria-live="off">
                    ${units.map(([unit, value, label]) => `<div class="seasonal-countdown__unit"><div class="seasonal-countdown__digits" data-unit="${unit}" aria-hidden="true">${String(value).padStart(2, '0').split('').map(digitMarkup).join('')}</div><span class="seasonal-countdown__label">${label}</span></div>`).join('')}
                </div>
            </div>` : ''}
            ${marketingText ? `<p class="seasonal-showcase__marketing">${escape(marketingText)}</p>` : ''}
            <div class="seasonal-showcase__carousel" role="region" aria-roledescription="карусель" aria-label="Идеи подарков">
                <div class="seasonal-showcase__viewport" tabindex="0" aria-label="Подарки. Для прокрутки используйте стрелки влево и вправо">
                    <ul class="seasonal-showcase__track" role="presentation">
                        ${displayCards.map((card, index) => `<li class="seasonal-showcase__slide${index === 0 ? ' is-active' : ''}" data-index="${index % cards.length}" role="group" aria-roledescription="слайд" aria-label="${index % cards.length + 1} из ${cards.length}">
                            <a class="seasonal-product" href="${escape(assetUrl(card.href))}">
                                <div class="seasonal-product__image">
                                    <img src="${escape(assetUrl(card.image))}" alt="${escape(card.title)} — пример новогоднего оформления" width="480" height="360" loading="${index <= 2 || index >= displayCards.length - 2 ? 'eager' : 'lazy'}" decoding="async" draggable="false">
                                    ${badgeMarkup(card)}
                                </div>
                                <div class="seasonal-product__body">
                                    <h2 class="seasonal-product__title">${escape(card.title)}</h2>
                                    ${card.description ? `<p class="seasonal-product__description">${escape(card.description)}</p>` : ''}
                                    ${priceLabel(card.priceFrom) ? `<span class="seasonal-product__price">${escape(priceLabel(card.priceFrom))}</span>` : ''}
                                    <span class="seasonal-product__cta" aria-hidden="${index !== 0}"><span class="seasonal-product__cta-label">${escape(buttonText)}</span>${arrow}</span>
                                </div>
                            </a>
                        </li>`).join('')}
                    </ul>
                </div>
                <div class="seasonal-showcase__controls">
                    <button type="button" class="seasonal-showcase__arrow" data-showcase-prev aria-label="Предыдущий подарок">${chevron('prev')}</button>
                    <div class="seasonal-showcase__pagination" role="group" aria-label="Выбрать подарок">
                        ${cards.map((card, index) => `<button type="button" class="seasonal-showcase__dot" data-showcase-go="${index}" aria-label="${escape(`${index + 1}. ${card.title}`)}"${index === 0 ? ' aria-current="true"' : ''}></button>`).join('')}
                    </div>
                    <p class="seasonal-showcase__position"><span data-showcase-position>01</span> / ${String(cards.length).padStart(2, '0')}</p>
                    <button type="button" class="seasonal-showcase__arrow" data-showcase-next aria-label="Следующий подарок">${chevron('next')}</button>
                    <button type="button" class="seasonal-showcase__autoplay" data-showcase-autoplay aria-pressed="false" aria-label="Остановить автопрокрутку"><span data-showcase-play-icon aria-hidden="true">Ⅱ</span><span data-showcase-play-label>Пауза</span></button>
                </div>
                <p class="seasonal-showcase__status" role="status" aria-live="polite" aria-atomic="true"></p>
            </div>`;
        root.hidden = false;
        if (preview) on(root, 'click', event => {
            if (event.target.closest('a.seasonal-product')) event.preventDefault();
        });

        const motion = window.matchMedia('(prefers-reduced-motion: reduce)');

        // The offset is part of the ISO date, so every visitor counts towards the same instant.
        const countdown = root.querySelector('.seasonal-countdown');
        const deadline = Date.parse(config.countdown?.target || '');
        let clockTimer;
        if (countdown && Number.isFinite(deadline)) {
            const groups = ['days', 'hours', 'minutes', 'seconds'].map(unit =>
                Array.from(countdown.querySelectorAll(`[data-unit="${unit}"] .seasonal-digit`)));
            const changeDigit = (digit, next, animate) => {
                const previous = digit.dataset.value;
                if (previous === next) return;
                digit.querySelectorAll('.seasonal-digit__flip-top, .seasonal-digit__flip-bottom').forEach(el => el.remove());
                digit.classList.remove('is-flipping');
                digit.dataset.value = next;
                const top = digit.querySelector('.seasonal-digit__top span');
                const bottom = digit.querySelector('.seasonal-digit__bottom span');
                top.textContent = next;
                bottom.textContent = next;
                if (!animate || motion.matches || previous === undefined) return;
                bottom.textContent = previous;
                const halves = ['top', 'bottom'].map((half, index) => {
                    const flap = document.createElement('span');
                    flap.className = `seasonal-digit__flip-${half}`;
                    flap.setAttribute('aria-hidden', 'true');
                    const number = document.createElement('span');
                    number.textContent = index === 0 ? previous : next;
                    flap.append(number);
                    digit.append(flap);
                    return flap;
                });
                // Restart the animation even when the previous tick was interrupted by a hidden tab.
                void digit.offsetWidth;
                digit.classList.add('is-flipping');
                later(() => {
                    if (digit.dataset.value !== next) return;
                    bottom.textContent = next;
                    halves.forEach(el => el.remove());
                    digit.classList.remove('is-flipping');
                }, 620);
            };
            const tick = (animate = true) => {
                if (destroyed) return;
                cancel(clockTimer);
                const remaining = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
                const values = [Math.floor(remaining / 86400), Math.floor(remaining / 3600) % 24,
                    Math.floor(remaining / 60) % 60, remaining % 60];
                groups.forEach((digits, index) => {
                    const text = String(values[index]).padStart(digits.length, '0');
                    digits.forEach((digit, position) => changeDigit(digit, text[position], animate));
                });
                countdown.setAttribute('aria-label', `${values[0]} дн., ${values[1]} ч., ${values[2]} мин., ${values[3]} сек.`);
                if (!remaining) {
                    const label = root.querySelector('.seasonal-showcase__countdown-label');
                    if (label) label.textContent = config.countdown.completedLabel || 'Событие наступило!';
                } else if (!document.hidden) {
                    clockTimer = later(() => tick(), 1005 - Date.now() % 1000);
                }
            };
            tick(false);
            on(document, 'visibilitychange', () => document.hidden ? cancel(clockTimer) : tick(false));
        }

        const carousel = root.querySelector('.seasonal-showcase__carousel');
        const viewport = root.querySelector('.seasonal-showcase__viewport');
        const slides = Array.from(root.querySelectorAll('.seasonal-showcase__slide'));
        if (!carousel || !viewport || !slides.length) return instance;
        const count = slides.length;
        const cardCount = cards.length;
        const dots = Array.from(root.querySelectorAll('[data-showcase-go]'));
        const toggle = root.querySelector('[data-showcase-autoplay]');
        const status = root.querySelector('.seasonal-showcase__status');
        const options = config.carousel || {};
        const interval = Math.max(5000, Number(options.intervalMs) || 5000);
        const resumeDelay = Math.max(10000, Number(options.resumeDelayMs) || 10000);
        const duration = Math.min(600, Math.max(500, Number(options.transitionMs) || 550));
        root.style.setProperty('--seasonal-transition', `${duration}ms`);
        let current = Math.max(0, cards.findIndex(card => card.id === activeCardId));
        activeCardId = cards[current]?.id || null;
        let stride = 0;
        let autoplayTimer;
        let lastInteraction = -Infinity;
        let userPaused = options.autoplay === false || motion.matches;
        let hovered = false;
        let inView = false;
        let drag = null;
        let suppressClickUntil = 0;
        const wrap = value => (value % count + count) % count;
        const offsetFor = index => wrap(index - current + Math.floor(count / 2)) - Math.floor(count / 2);

        const updateToggle = () => {
            if (!toggle) return;
            toggle.setAttribute('aria-pressed', String(userPaused));
            toggle.setAttribute('aria-label', userPaused ? 'Возобновить автопрокрутку' : 'Остановить автопрокрутку');
            const label = toggle.querySelector('[data-showcase-play-label]');
            const icon = toggle.querySelector('[data-showcase-play-icon]');
            if (label) label.textContent = userPaused ? 'Продолжить' : 'Пауза';
            if (icon) icon.textContent = userPaused ? '▶' : 'Ⅱ';
        };
        const canPlay = () => !destroyed && count > 1 && !userPaused && !hovered && !document.hidden && inView &&
            !carousel.contains(document.activeElement) && !drag;
        const schedule = () => {
            cancel(autoplayTimer);
            if (!canPlay()) return;
            const wait = Math.max(interval, lastInteraction + resumeDelay - Date.now());
            autoplayTimer = later(() => {
                if (!canPlay()) return;
                goTo(current + 1, false);
            }, wait);
        };

        const render = (immediate = false, dragOffset = 0) => {
            if (destroyed) return;
            const width = slides[0].offsetWidth;
            // Keep the visible gap 20% smaller while allowing the center card to grow to 105%.
            const oldGap = window.matchMedia('(max-width: 575.98px)').matches ? 12 : width * .08 + 16;
            stride = width * (1.05 + .84) / 2 + oldGap * .8;
            const nearestCopies = new Map();
            slides.forEach((slide, index) => {
                const key = index % cardCount;
                const previous = nearestCopies.get(key);
                if (previous === undefined || Math.abs(offsetFor(index)) < Math.abs(offsetFor(previous))) nearestCopies.set(key, index);
            });
            slides.forEach((slide, index) => {
                const offset = offsetFor(index);
                const previous = Number(slide.dataset.offset);
                // A wrapped card crosses only the invisible area; visible cards always animate normally.
                const reset = immediate || (Number.isFinite(previous) && Math.abs(offset - previous) > count / 2);
                slide.classList.toggle('is-resetting', reset);
                slide.dataset.offset = String(offset);
                slide.dataset.distance = String(Math.abs(offset));
                slide.style.transform = `translate3d(calc(-50% + ${offset * stride + dragOffset}px), 0, 0)`;
                slide.classList.toggle('is-active', index === current);
                slide.querySelector('.seasonal-product__cta')?.setAttribute('aria-hidden', String(index !== current));
                const visible = Math.abs(offset * stride + dragOffset) - width / 2 < viewport.clientWidth / 2;
                // Never remove a focused link from the accessibility tree during a transition.
                const nearestCopy = nearestCopies.get(index % cardCount) === index;
                const available = (visible && nearestCopy) || slide.contains(document.activeElement);
                slide.setAttribute('aria-hidden', String(!available));
                const link = slide.querySelector('a');
                if (link) link.tabIndex = available ? 0 : -1;
                if (visible) {
                    const image = slide.querySelector('img');
                    if (image) image.loading = 'eager';
                }
            });
            dots.forEach((dot, index) => {
                if (index === current % cardCount) dot.setAttribute('aria-current', 'true');
                else dot.removeAttribute('aria-current');
            });
            const position = root.querySelector('[data-showcase-position]');
            if (position) position.textContent = String(current % cardCount + 1).padStart(2, '0');
            // Flush the invisible wrap before enabling the next transition.
            if (slides.some(slide => slide.classList.contains('is-resetting'))) {
                void viewport.offsetWidth;
                slides.forEach(slide => slide.classList.remove('is-resetting'));
            }
        };
        const goTo = (index, manual = true) => {
            if (destroyed) return;
            current = wrap(index);
            activeCardId = cards[current % cardCount]?.id || null;
            if (manual) lastInteraction = Date.now();
            render();
            if (manual && status) {
                const title = slides[current].querySelector('.seasonal-product__title')?.textContent || '';
                status.textContent = `${current % cardCount + 1} из ${cardCount}. ${title}`;
            }
            schedule();
        };

        on(root.querySelector('[data-showcase-prev]'), 'click', () => goTo(current - 1));
        on(root.querySelector('[data-showcase-next]'), 'click', () => goTo(current + 1));
        dots.forEach(dot => on(dot, 'click', () => {
            let delta = Number(dot.dataset.showcaseGo) - current % cardCount;
            if (delta > cardCount / 2) delta -= cardCount;
            if (delta < -cardCount / 2) delta += cardCount;
            goTo(current + delta);
        }));
        on(toggle, 'click', () => {
            userPaused = !userPaused;
            lastInteraction = Date.now();
            updateToggle();
            schedule();
        });
        on(viewport, 'keydown', event => {
            if (event.altKey || event.ctrlKey || event.metaKey) return;
            const destinations = { ArrowLeft: current - 1, ArrowRight: current + 1,
                Home: current - current % cardCount, End: current - current % cardCount + cardCount - 1 };
            if (!(event.key in destinations)) return;
            event.preventDefault();
            const focusedLink = event.target.closest('a.seasonal-product');
            goTo(destinations[event.key]);
            if (focusedLink) {
                slides[current].querySelector('a')?.focus({ preventScroll: true });
                render();
            }
        });
        on(carousel, 'pointerenter', event => {
            if (event.pointerType !== 'mouse') return;
            hovered = true;
            schedule();
        });
        on(carousel, 'pointerleave', event => {
            if (event.pointerType !== 'mouse') return;
            hovered = false;
            schedule();
        });
        on(carousel, 'focusin', () => {
            lastInteraction = Date.now();
            viewport.scrollLeft = 0;
            schedule();
        });
        on(carousel, 'focusout', () => {
            lastInteraction = Date.now();
            later(schedule, 0);
        });
        on(carousel, 'click', () => { lastInteraction = Date.now(); schedule(); });
        on(viewport, 'dragstart', event => event.preventDefault());
        on(viewport, 'pointerdown', event => {
            if (!event.isPrimary || (event.pointerType === 'mouse' && event.button !== 0) || count < 2) return;
            drag = { id: event.pointerId, x: event.clientX, y: event.clientY, dx: 0, dragging: false };
            lastInteraction = Date.now();
            schedule();
        });
        on(viewport, 'pointermove', event => {
            if (!drag || drag.id !== event.pointerId) return;
            const dx = event.clientX - drag.x;
            const dy = event.clientY - drag.y;
            if (!drag.dragging) {
                if (Math.abs(dy) > 10 && Math.abs(dy) > Math.abs(dx)) { drag = null; schedule(); return; }
                if (Math.abs(dx) < 8 || Math.abs(dx) <= Math.abs(dy)) return;
                drag.dragging = true;
                viewport.setPointerCapture(event.pointerId);
                viewport.classList.add('is-dragging');
            }
            drag.dx = Math.max(-stride, Math.min(stride, dx));
            render(true, drag.dx);
        });
        const endDrag = event => {
            if (!drag || drag.id !== event.pointerId) return;
            const ended = drag;
            drag = null;
            viewport.classList.remove('is-dragging');
            if (viewport.hasPointerCapture(event.pointerId)) viewport.releasePointerCapture(event.pointerId);
            if (ended.dragging) {
                suppressClickUntil = Date.now() + 350;
                const direction = event.type === 'pointercancel' ? 0 : Math.abs(ended.dx) >= Math.min(55, stride * 0.2) ? -Math.sign(ended.dx) : 0;
                goTo(current + direction);
            } else schedule();
        };
        releaseDrag = () => {
            const pointerId = drag?.id;
            drag = null;
            viewport.classList.remove('is-dragging');
            if (pointerId !== undefined && viewport.hasPointerCapture(pointerId)) viewport.releasePointerCapture(pointerId);
        };
        on(window, 'pointerup', endDrag);
        on(viewport, 'pointercancel', endDrag);
        on(viewport, 'lostpointercapture', event => { if (drag?.id === event.pointerId) endDrag(event); });
        on(viewport, 'click', event => {
            if (Date.now() >= suppressClickUntil) return;
            event.preventDefault();
            event.stopPropagation();
        }, true);

        const validTrackingId = value => typeof value === 'string' && /^[a-z0-9][a-z0-9_-]{0,79}$/.test(value);
        if (!preview && !root.hasAttribute('data-seasonal-preview') && validTrackingId(config.id)) {
            const campaign = config.id;
            const reportProductActivation = event => {
                if (!event.isTrusted || event.defaultPrevented || Date.now() < suppressClickUntil) return;
                if (event.type === 'auxclick' ? event.button !== 1 : event.button !== undefined && event.button !== 0) return;
                const link = event.target?.closest?.('a.seasonal-product');
                if (!link || !viewport.contains(link) || !link.getAttribute('href')) return;
                const slide = link.closest('.seasonal-showcase__slide');
                const index = Number(slide?.dataset.index);
                const card = Number.isInteger(index) ? cards[index] : null;
                if (!card || !validTrackingId(card.id)) return;
                // One delegated handler counts a card, its photo and its CTA identically, including loop copies.
                // The endpoint is tied to this page's origin, independently of <base> and preview asset URLs.
                const endpoint = new URL('/php/seasonal-showcase-click.php', window.location.origin).href;
                const body = new URLSearchParams({ campaign, card: card.id });
                try {
                    if (typeof navigator.sendBeacon === 'function' && navigator.sendBeacon(endpoint, body)) return;
                } catch (_) { /* A rejected beacon may still be sent with keepalive. */ }
                try {
                    fetch(endpoint, { method: 'POST', body, keepalive: true, credentials: 'same-origin',
                        mode: 'same-origin', redirect: 'error' }).catch(() => {});
                } catch (_) { /* Tracking must never affect the link's normal navigation. */ }
            };
            // Bubble phase follows the viewport's drag suppression; no navigation is cancelled or delayed.
            on(viewport, 'click', reportProductActivation);
            on(viewport, 'auxclick', reportProductActivation);
        }

        on(document, 'visibilitychange', schedule);
        on(motion, 'change', event => {
            if (event.matches) userPaused = true;
            updateToggle();
            render(true);
            schedule();
        });
        if ('IntersectionObserver' in window) {
            const observer = new IntersectionObserver(entries => {
                inView = entries[0].isIntersecting;
                schedule();
            }, { threshold: 0 });
            observers.add(observer);
            observer.observe(carousel);
        } else {
            inView = true;
        }
        let resizeFrame;
        const resize = () => {
            if (destroyed) return;
            cancelFrame(resizeFrame);
            resizeFrame = queueFrame(() => { render(true); viewport.scrollLeft = 0; });
        };
        if ('ResizeObserver' in window) {
            const observer = new ResizeObserver(resize);
            observers.add(observer);
            observer.observe(viewport);
        }
        else on(window, 'resize', resize);
        if (count < 2) {
            root.querySelector('.seasonal-showcase__controls')?.setAttribute('hidden', '');
        }
        render(true);
        viewport.classList.add('is-ready');
        updateToggle();
        schedule();

        // Also end the scheduled display window for visitors who keep the page open overnight.
        const displayEnd = Date.parse(config.display?.endsAt || '');
        if (!preview && Number.isFinite(displayEnd)) {
            const checkDisplay = () => {
                const remaining = displayEnd - Date.now();
                if (remaining <= 0) {
                    root.hidden = true;
                    instance.destroy();
                } else later(checkDisplay, Math.min(remaining, 60000));
            };
            checkDisplay();
        }
        return instance;
    }

    window.N1SeasonalShowcase = { mount };
    const root = document.querySelector('#seasonal-showcase');
    if (!root || root.hasAttribute('data-seasonal-preview')) return;
    (async () => {
        try {
            const response = await fetch('db/seasonal-showcase.json', { cache: 'no-store' });
            if (!response.ok) throw new Error(`HTTP ${response.status}`);
            mount(root, await response.json());
        } catch (error) {
            root.remove();
            console.warn('Не удалось загрузить сезонную витрину.', error);
        }
    })();
})();
