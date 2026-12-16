(function () {
    'use strict';

    var root = document.querySelector('[data-seasonal-admin]');
    if (!root) return;
    var form = root.querySelector('[data-seasonal-form]');
    var cardsHost = root.querySelector('[data-seasonal-cards]');
    var message = root.querySelector('[data-seasonal-message]');
    var saveButton = root.querySelector('[data-seasonal-save]');
    var publishButton = root.querySelector('[data-seasonal-publish]');
    var previewFrame = root.querySelector('[data-seasonal-preview-frame]');
    var previewStage = root.querySelector('[data-seasonal-preview-stage]');
    var state = {
        config: null, revision: '', publishedRevision: '', currentPublishedRevision: '', hasDraft: false,
        hasUnpublishedChanges: false, draftSavedAt: '', csrfToken: '', pages: [], publicSiteUrl: '',
        saved: '', dirty: false, saving: false, pendingAction: '', loading: false, uploads: 0,
        previewTimer: null, previewFocusCardId: '', previewHeight: 760, previewSent: '', previewForce: false
    };
    var clickStats = { status: 'loading', total: 0, cards: Object.create(null), sequence: 0, controller: null, pending: false };
    var clickNumber = new Intl.NumberFormat('ru-RU');

    function renderClickStatistics() {
        var ready = clickStats.status === 'ready';
        var pending = clickStats.status === 'loading';
        var fallback = pending ? '…' : 'недоступно';
        var total = root.querySelector('[data-seasonal-click-total]');
        var totalText = 'Всего переходов: ' + (ready ? clickNumber.format(clickStats.total) : fallback);
        if (total.textContent !== totalText) total.textContent = totalText;
        total.setAttribute('aria-busy', String(pending));
        total.classList.toggle('is-unavailable', !ready && !pending);
        cardsHost.querySelectorAll('[data-card-clicks]').forEach(function (counter) {
            var id = counter.dataset.cardClicks;
            var count = Object.prototype.hasOwnProperty.call(clickStats.cards, id) ? clickStats.cards[id] : 0;
            var counterText = 'Переходы: ' + (ready ? clickNumber.format(count) : fallback);
            if (counter.textContent !== counterText) counter.textContent = counterText;
            counter.setAttribute('aria-busy', String(pending));
            counter.classList.toggle('is-unavailable', !ready && !pending);
        });
    }

    function validatedClickStatistics(data) {
        if (!Number.isSafeInteger(data.total) || data.total < 0 || !data.cards || typeof data.cards !== 'object' || Array.isArray(data.cards)) {
            throw new Error('Некорректная статистика переходов.');
        }
        var cards = Object.create(null);
        Object.keys(data.cards).forEach(function (id) {
            var count = data.cards[id];
            if (!Number.isSafeInteger(count) || count < 0) throw new Error('Некорректный счётчик карточки.');
            cards[id] = count;
        });
        return { total: data.total, cards: cards };
    }

    async function loadClickStatistics(inBackground) {
        if (!state.config || (inBackground && (document.hidden || clickStats.pending))) return;
        var sequence = ++clickStats.sequence;
        if (clickStats.controller) clickStats.controller.abort();
        clickStats.controller = window.AbortController ? new window.AbortController() : null;
        clickStats.pending = true;
        if (!inBackground || clickStats.status !== 'ready') {
            clickStats.status = 'loading';
            renderClickStatistics();
        }
        try {
            var result = await request('/api/seasonal-showcase-clicks.php', {
                cache: 'no-store', signal: clickStats.controller ? clickStats.controller.signal : undefined
            });
            if (sequence !== clickStats.sequence) return;
            var stats = validatedClickStatistics(result);
            clickStats.total = stats.total;
            clickStats.cards = stats.cards;
            clickStats.status = 'ready';
        } catch (error) {
            if (sequence !== clickStats.sequence) return;
            clickStats.status = 'unavailable';
        } finally {
            if (sequence === clickStats.sequence) {
                clickStats.controller = null;
                clickStats.pending = false;
                renderClickStatistics();
            }
        }
    }

    function element(tag, attributes, children) {
        var node = document.createElement(tag);
        Object.keys(attributes || {}).forEach(function (name) {
            if (name === 'text') node.textContent = attributes[name];
            else if (name === 'className') node.className = attributes[name];
            else node.setAttribute(name, attributes[name]);
        });
        (children || []).forEach(function (child) { node.appendChild(child); });
        return node;
    }

    function getPath(object, path) {
        return path.split('.').reduce(function (value, key) { return value && value[key]; }, object);
    }

    function setPath(object, path, value) {
        var keys = path.split('.');
        var last = keys.pop();
        keys.forEach(function (key) {
            if (!object[key] || typeof object[key] !== 'object') object[key] = {};
            object = object[key];
        });
        object[last] = value;
    }

    function validHex(value) {
        return /^#[0-9a-fA-F]{6}$/.test(value || '');
    }

    function withDefaults(config) {
        var result = JSON.parse(JSON.stringify(config));
        var currentTheme = result.theme || {};
        var primary = currentTheme.primary || '#3d0075';
        result.theme = Object.assign({
            primary: primary, surface: '#f4eef9', text: '#29133f', accent: '#b79356',
            title: '#FFE000', eyebrow: '#FFFFFF', subtitle: '#FFFFFF', marketing: '#FFFFFF',
            timerLabels: '#FFFFFF', timerHeading: '#FFFFFF', timerBackground: '#450B79', timerDigits: '#FFFFFF',
            activeBorder: '#B77AFF', activeGlow: '#D9B6FF', buttonBackground: '#6915B5', buttonText: '#FFFFFF', controls: '#450B79'
        }, currentTheme);
        result.typography = Object.assign({
            title: null, eyebrow: null, subtitle: null, marketing: null, timerHeading: null, timerLabels: null
        }, result.typography || {});
        if (result.eyebrow === undefined) result.eyebrow = '';
        if (result.marketingText === undefined) result.marketingText = 'Особенные подарки для близких и вашей команды';
        if (result.buttonText === undefined) result.buttonText = 'Смотреть варианты';
        result.cards = (result.cards || []).map(function (card) {
            return Object.assign({
                badgeEnabled: !!String(card.badge || '').trim(),
                badgeBackgroundColor: '#ffffff', badgeTextColor: '#735485'
            }, card);
        });
        return result;
    }

    function notify(text, kind) {
        message.textContent = text;
        message.className = 'notice' + (kind === 'error' ? ' notice-danger' : kind === 'success' ? ' notice-success' : '');
        message.hidden = !text;
        message.setAttribute('aria-live', kind === 'error' ? 'assertive' : 'polite');
        root.querySelector('[data-seasonal-save-hint]').textContent = kind === 'error' ? text.split('\n')[0] : kind === 'success' ? text : 'Черновик доступен только в админке. На сайте — после публикации.';
    }

    function savedDraftTime() {
        var date = new Date(state.draftSavedAt);
        if (!state.draftSavedAt || !Number.isFinite(date.getTime())) return '';
        return new Intl.DateTimeFormat('ru-RU', { timeZone: 'Europe/Moscow', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }).format(date) + ' МСК';
    }

    function refreshPublicationState() {
        var text = state.dirty ? 'Есть изменения, ещё не сохранённые в черновик.'
            : state.hasUnpublishedChanges ? 'Черновик сохранён, ещё не опубликован.'
            : 'В форме опубликованная версия.';
        if (!state.dirty && state.hasDraft && savedDraftTime()) text += ' ' + savedDraftTime();
        if (state.publishedRevision && state.currentPublishedRevision && state.publishedRevision !== state.currentPublishedRevision) {
            text += ' Опубликованная версия изменилась. Сравните с ней правки; кнопка «Вернуть опубликованную версию» заменит черновик.';
        }
        root.querySelector('[data-seasonal-publication-state]').textContent = text;
    }

    function refreshPreviewVisibility() {
        if (!state.config) return;
        var config = state.config;
        var now = Date.now();
        var starts = config.display && config.display.startsAt ? Date.parse(config.display.startsAt) : null;
        var ends = config.display && config.display.endsAt ? Date.parse(config.display.endsAt) : null;
        var hint = !config.enabled ? 'В этих настройках показ на главной выключен. Предпросмотр остаётся доступен.'
            : ((starts !== null && !Number.isFinite(starts)) || (ends !== null && !Number.isFinite(ends))) ? 'Проверьте даты показа. Предпросмотр работает вне ограничений по датам.'
            : starts !== null && now < starts ? 'По этим настройкам период показа на главной ещё не начался.'
            : ends !== null && now >= ends ? 'По этим настройкам период показа на главной уже завершён.'
            : !config.cards.some(function (card) { return card.active; }) ? 'Нет активных карточек: на главной витрина будет скрыта.'
            : 'Изменения видны здесь сразу. На главной — только после публикации.';
        root.querySelector('[data-seasonal-preview-visibility]').textContent = hint;
    }

    function resizePreview() {
        var available = previewStage.clientWidth;
        if (!available) return;
        var deviceWidth = Number(root.querySelector('[data-seasonal-preview-width]').value) || 1280;
        var scale = Math.min(1, available / deviceWidth);
        previewFrame.style.width = deviceWidth + 'px';
        previewFrame.style.height = state.previewHeight + 'px';
        previewFrame.style.transform = 'scale(' + scale + ')';
        previewFrame.style.left = Math.max(0, (available - deviceWidth * scale) / 2) + 'px';
        previewStage.style.height = Math.ceil(state.previewHeight * scale) + 'px';
        root.querySelector('[data-seasonal-preview-zoom]').textContent = Math.round(scale * 100) + '% · ' + deviceWidth + ' px';
    }

    function schedulePreview(focusCardId, force) {
        if (focusCardId !== undefined) state.previewFocusCardId = focusCardId || '';
        state.previewForce = state.previewForce || !!force;
        window.clearTimeout(state.previewTimer);
        state.previewTimer = window.setTimeout(function () {
            if (!state.config || !previewFrame.contentWindow) return;
            var payload = { type: 'seasonal-preview:update', config: state.config };
            if (state.previewFocusCardId) payload.focusCardId = state.previewFocusCardId;
            var serialized = JSON.stringify(payload);
            if (serialized !== state.previewSent || state.previewForce) {
                previewFrame.contentWindow.postMessage(payload, window.location.origin);
                state.previewSent = serialized;
                state.previewForce = false;
            }
            refreshPreviewVisibility();
            resizePreview();
        }, 120);
    }

    function refreshDirty() {
        state.dirty = !!state.config && JSON.stringify(state.config) !== state.saved;
        var label = root.querySelector('[data-seasonal-dirty]');
        label.textContent = state.uploads ? 'Загрузка изображения…' : state.dirty ? 'Есть несохранённые изменения' : 'Изменений нет';
        label.classList.toggle('is-dirty', state.dirty);
        saveButton.disabled = !state.dirty || state.saving || state.loading || state.uploads > 0;
        publishButton.disabled = !(state.dirty || state.hasUnpublishedChanges) || state.saving || state.loading || state.uploads > 0;
        saveButton.textContent = state.saving && state.pendingAction === 'save-draft' ? 'Сохранение черновика…' : 'Сохранить черновик';
        publishButton.textContent = state.saving && state.pendingAction === 'publish' ? 'Публикация…' : 'Опубликовать на сайте';
        root.querySelector('[data-seasonal-reload]').disabled = state.saving || state.loading || state.uploads > 0;
        root.querySelector('[data-seasonal-retry]').disabled = state.saving || state.loading || state.uploads > 0;
        var discardButton = root.querySelector('[data-seasonal-discard]');
        discardButton.hidden = !(state.dirty || state.hasDraft || state.publishedRevision !== state.currentPublishedRevision);
        discardButton.disabled = state.saving || state.loading || state.uploads > 0;
        discardButton.textContent = state.saving && state.pendingAction === 'discard-draft' ? 'Возврат версии…' : 'Вернуть опубликованную версию';
        form.querySelectorAll('input[type="file"]').forEach(function (input) {
            input.disabled = state.saving || state.loading || input.dataset.uploading === 'true';
        });
        refreshPublicationState();
        schedulePreview();
    }

    async function request(url, options) {
        var response = await fetch(url, Object.assign({ credentials: 'same-origin', headers: { Accept: 'application/json' } }, options || {}));
        if (response.redirected || !(response.headers.get('content-type') || '').includes('application/json')) {
            throw new Error('Сессия истекла. Откройте админку в другой вкладке и войдите, затем повторите действие здесь. Несохранённые изменения остаются в этой форме.');
        }
        var data = await response.json();
        if (!response.ok || !data.ok) {
            var details = data.errors ? Object.values(data.errors).map(String).join('\n') : '';
            var error = new Error((data.error || 'Не удалось выполнить действие.') + (details ? '\n' + details : ''));
            error.status = response.status;
            throw error;
        }
        return data;
    }

    function moscowInput(value) {
        if (!value) return '';
        var date = new Date(value);
        if (!Number.isFinite(date.getTime())) return '';
        var parts = {};
        new Intl.DateTimeFormat('en-GB', {
            timeZone: 'Europe/Moscow', year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
        }).formatToParts(date).forEach(function (part) { parts[part.type] = part.value; });
        return parts.year + '-' + parts.month + '-' + parts.day + 'T' + parts.hour + ':' + parts.minute;
    }

    function imageUrl(path) {
        if (!/^img\/[a-zA-Z0-9_./-]+\.(?:svg|webp|avif|jpe?g|png)$/i.test(path || '') || /(?:^|\/)\.\.(?:\/|$)/.test(path)) return '';
        try { return new URL(path, state.publicSiteUrl).href; } catch (_) { return ''; }
    }

    function updateBackground() {
        var url = imageUrl(state.config.backgroundImage);
        var preview = root.querySelector('[data-seasonal-background-preview]');
        preview.style.backgroundImage = url ? 'url("' + url.replace(/"/g, '%22') + '")' : 'none';
        preview.hidden = !url;
    }

    function updatePreview(article, card) {
        var host = article.querySelector('[data-card-preview]');
        host.replaceChildren();
        var url = imageUrl(card.image);
        if (!url) host.appendChild(document.createTextNode('Нет изображения'));
        else {
            var img = element('img', { src: url, alt: card.title || 'Изображение карточки', loading: 'lazy' });
            img.addEventListener('error', function () { img.remove(); host.prepend(document.createTextNode('Изображение не найдено')); });
            host.appendChild(img);
        }
        if (card.badgeEnabled && String(card.badge || '').trim()) {
            var badge = element('span', { className: 'seasonal-admin-card__badge-preview', text: card.badge });
            var backgroundPicker = article.querySelector('[data-card-color="badgeBackgroundColor"]');
            var textPicker = article.querySelector('[data-card-color="badgeTextColor"]');
            badge.style.backgroundColor = validHex(card.badgeBackgroundColor) ? card.badgeBackgroundColor : backgroundPicker.value;
            badge.style.color = validHex(card.badgeTextColor) ? card.badgeTextColor : textPicker.value;
            host.appendChild(badge);
        }
    }

    function cardField(label, key, value, options) {
        options = options || {};
        var attributes = { 'data-card-field': key };
        if (options.required) attributes.required = '';
        if (options.maxlength) attributes.maxlength = String(options.maxlength);
        if (options.placeholder) attributes.placeholder = options.placeholder;
        var input = element(options.multiline ? 'textarea' : 'input', attributes);
        if (options.multiline) input.rows = 2;
        input.value = value || '';
        var field = element('label', { className: 'field' + (options.wide ? ' seasonal-admin__wide' : '') }, [element('span', { text: label }), input]);
        if (options.hint) field.appendChild(element('small', { text: options.hint }));
        return field;
    }

    function cardColor(label, key, value, fallback) {
        var picker = element('input', { type: 'color', 'data-card-color': key, 'aria-label': label + ': выбрать цвет' });
        picker.value = validHex(value) ? value : fallback;
        var text = element('input', {
            type: 'text', 'data-card-field': key, 'data-color-hex': '',
            pattern: '#[0-9a-fA-F]{6}', maxlength: '7', required: '', autocomplete: 'off', spellcheck: 'false',
            'aria-label': label + ': HEX'
        });
        text.value = value || '';
        return element('div', { className: 'field seasonal-admin__color-field' }, [
            element('span', { text: label }),
            element('div', { className: 'seasonal-admin__color-pair', 'data-color-pair': '' }, [picker, text])
        ]);
    }

    function serviceField(card) {
        var select = element('select', { 'data-card-field': 'href', required: '' });
        select.appendChild(element('option', { value: '', text: 'Выберите страницу услуги' }));
        state.pages.forEach(function (page) {
            select.appendChild(element('option', { value: page.href, text: page.title + ' · /' + page.href }));
        });
        if (card.href && !state.pages.some(function (page) { return page.href === card.href; })) {
            select.appendChild(element('option', { value: card.href, text: '/' + card.href }));
        }
        select.value = card.href || '';
        return element('label', { className: 'field' }, [element('span', { text: 'Страница услуги' }), select]);
    }

    function action(text, name, label) {
        return element('button', { type: 'button', className: 'button button-soft' + (name === 'remove' ? ' seasonal-admin-card__remove' : ''), 'data-card-action': name, 'aria-label': label || text, text: text });
    }

    function renderCards(openId) {
        cardsHost.replaceChildren();
        state.config.cards.forEach(function (card, index) {
            var article = element('article', { className: 'seasonal-admin-card' + (card.active ? '' : ' is-disabled'), 'data-card-id': card.id });
            var preview = element('div', { className: 'seasonal-admin-card__preview', 'data-card-preview': '' });
            var active = element('input', { type: 'checkbox', 'data-card-field': 'active' });
            active.checked = !!card.active;
            var heading = element('div', { className: 'seasonal-admin-card__heading' }, [
                element('div', { className: 'seasonal-admin-card__title-row' }, [
                    element('h4', { 'data-card-heading': '', text: (index + 1) + '. ' + (card.title || 'Новая карточка') }),
                    element('span', { className: 'seasonal-admin-card__clicks', 'data-card-clicks': card.id, text: 'Переходы: …' })
                ]),
                element('label', { className: 'seasonal-admin__check' }, [active, document.createTextNode('Показывать карточку')])
            ]);
            var up = action('↑', 'up', 'Переместить выше');
            var down = action('↓', 'down', 'Переместить ниже');
            up.disabled = index === 0;
            down.disabled = index === state.config.cards.length - 1;
            var tools = element('div', { className: 'seasonal-admin-card__tools' }, [up, down, action('Удалить', 'remove')]);
            article.appendChild(element('div', { className: 'seasonal-admin-card__header' }, [preview, heading, tools]));
            var file = element('input', { type: 'file', accept: 'image/jpeg,image/png,image/webp', 'data-card-upload': '' });
            var badgeEnabled = element('input', { type: 'checkbox', 'data-card-field': 'badgeEnabled' });
            badgeEnabled.checked = !!card.badgeEnabled;
            var fields = element('div', { className: 'seasonal-admin__grid' }, [
                cardField('Название', 'title', card.title, { required: true, maxlength: 160 }),
                serviceField(card),
                cardField('Описание', 'description', card.description, { multiline: true, maxlength: 400, wide: true }),
                cardField('Путь изображения', 'image', card.image, { required: true, wide: true, placeholder: 'img/seasonal/...' }),
                element('div', { className: 'seasonal-admin__upload-row seasonal-admin__wide' }, [
                    element('label', { className: 'button button-soft seasonal-admin__upload' }, [document.createTextNode('Загрузить изображение'), file]),
                    element('span', { className: 'seasonal-admin__hint', text: 'Горизонтальное изображение 4:3, например 1200×900. JPG, PNG или WebP до 10 МБ → оптимизированный WebP' })
                ]),
                cardField('Стартовая стоимость', 'priceFrom', card.priceFrom, { maxlength: 48, wide: true, hint: 'Укажите 390 или 390 ₽ — на сайте будет «от 390 ₽». Пустое поле скрывает стоимость.' }),
                element('fieldset', { className: 'seasonal-admin__badge-settings seasonal-admin__wide' }, [
                    element('legend', { text: 'Маркер на изображении' }),
                    element('label', { className: 'seasonal-admin__check' }, [badgeEnabled, document.createTextNode('Показывать маркер')]),
                    element('div', { className: 'seasonal-admin__grid seasonal-admin__section-fields' }, [
                        cardField('Текст маркера', 'badge', card.badge, { maxlength: 40, wide: true, placeholder: 'От 1 шт. / Тиражами' }),
                        cardColor('Фон маркера', 'badgeBackgroundColor', card.badgeBackgroundColor, '#ffffff'),
                        cardColor('Текст маркера', 'badgeTextColor', card.badgeTextColor, '#735485')
                    ])
                ])
            ]);
            var details = element('details', {}, [element('summary', { text: 'Редактировать карточку' }), fields]);
            details.open = card.id === openId;
            article.appendChild(details);
            cardsHost.appendChild(article);
            updatePreview(article, card);
        });
        updateCount();
        renderClickStatistics();
    }

    function updateCount() {
        var cards = state.config.cards;
        root.querySelector('[data-seasonal-count]').textContent = '(' + cards.filter(function (card) { return card.active; }).length + ' из ' + cards.length + ' включено)';
        root.querySelector('[data-seasonal-empty]').hidden = cards.length > 0;
        root.querySelector('[data-seasonal-add]').disabled = cards.length >= 100;
    }

    function renderSettings() {
        form.querySelectorAll('[data-setting]').forEach(function (input) {
            var value = getPath(state.config, input.dataset.setting);
            if (input.type === 'checkbox') input.checked = !!value;
            else if (input.type === 'datetime-local') input.value = moscowInput(value);
            else if (input.dataset.factor) input.value = Number(value) / Number(input.dataset.factor);
            else input.value = value == null ? '' : String(value);
        });
        form.querySelectorAll('[data-setting-color]').forEach(function (picker) {
            var value = getPath(state.config, picker.dataset.settingColor);
            if (validHex(value)) picker.value = value;
        });
        root.querySelector('[data-setting="countdown.target"]').required = !!state.config.countdown.enabled;
        updateBackground();
    }

    function adoptMetadata(data) {
        state.revision = data.revision;
        state.publishedRevision = data.publishedRevision || '';
        state.currentPublishedRevision = data.currentPublishedRevision || data.publishedRevision || '';
        state.hasDraft = !!data.hasDraft;
        state.hasUnpublishedChanges = !!data.hasUnpublishedChanges;
        state.draftSavedAt = data.draftSavedAt || '';
        state.csrfToken = data.csrfToken || state.csrfToken;
        state.pages = data.pages || state.pages;
        state.publicSiteUrl = data.publicSiteUrl || state.publicSiteUrl;
    }

    function adopt(data) {
        state.config = withDefaults(data.config);
        state.config.cards = (state.config.cards || []).slice().sort(function (a, b) { return a.order - b.order; });
        adoptMetadata(data);
        state.saved = JSON.stringify(state.config);
        renderSettings();
        renderCards();
        root.querySelector('[data-seasonal-workspace]').hidden = false;
        form.hidden = false;
        resizePreview();
        refreshDirty();
    }

    async function load() {
        if (state.loading || state.saving || state.uploads > 0) return;
        state.loading = true;
        var previous = state.config && JSON.stringify(state.config);
        var retry = root.querySelector('[data-seasonal-retry]');
        retry.hidden = true;
        root.querySelector('[data-seasonal-reload]').disabled = true;
        refreshDirty();
        notify('Загрузка настроек витрины…');
        try {
            var data = await request('/api/seasonal-showcase.php');
            if (previous && JSON.stringify(state.config) !== previous) {
                notify('Во время загрузки вы изменили форму. Эти правки сохранены. Нажмите «Перечитать» ещё раз, если нужно заменить их сохранённой версией.');
            } else {
                adopt(data);
                notify('');
            }
            loadClickStatistics();
        } catch (error) {
            notify(error.message, 'error');
            retry.hidden = false;
        } finally { state.loading = false; refreshDirty(); }
    }

    function renumber() {
        state.config.cards.forEach(function (card, index) { card.order = (index + 1) * 10; });
    }

    function getCard(article) {
        return state.config.cards.find(function (card) { return card.id === article.dataset.cardId; });
    }

    form.addEventListener('input', function (event) {
        var input = event.target;
        if (input.dataset.settingColor || input.dataset.cardColor) {
            var colorText = input.closest('[data-color-pair]').querySelector('[data-color-hex]');
            colorText.value = input.value;
            input = colorText;
        }
        if (input.hasAttribute('data-color-hex') && validHex(input.value)) {
            input.closest('[data-color-pair]').querySelector('input[type="color"]').value = input.value;
        }
        if (input.dataset.setting) {
            var value = input.value;
            if (input.type === 'checkbox') value = input.checked;
            else if (input.type === 'number') value = input.dataset.nullable === 'true' && input.value === ''
                ? null : Number(input.value) * Number(input.dataset.factor || 1);
            else if (input.type === 'datetime-local') value = input.value ? input.value.slice(0, 16) + ':00+03:00' : '';
            setPath(state.config, input.dataset.setting, value);
            if (input.dataset.setting === 'backgroundImage') updateBackground();
            if (input.dataset.setting === 'countdown.enabled') root.querySelector('[data-setting="countdown.target"]').required = input.checked;
        } else if (input.dataset.cardField) {
            var article = input.closest('[data-card-id]');
            var card = getCard(article);
            card[input.dataset.cardField] = input.type === 'checkbox' ? input.checked : input.value;
            if (input.dataset.cardField === 'title') {
                article.querySelector('[data-card-heading]').textContent = (state.config.cards.indexOf(card) + 1) + '. ' + (card.title || 'Новая карточка');
            }
            if (['image', 'badge', 'badgeEnabled', 'badgeBackgroundColor', 'badgeTextColor'].includes(input.dataset.cardField)) updatePreview(article, card);
            article.classList.toggle('is-disabled', !card.active);
            updateCount();
            schedulePreview(card.id);
        } else return;
        refreshDirty();
    });

    form.addEventListener('click', function (event) {
        var button = event.target.closest('[data-card-action]');
        if (!button) return;
        var article = button.closest('[data-card-id]');
        var card = getCard(article);
        var index = state.config.cards.indexOf(card);
        var actionName = button.dataset.cardAction;
        if (actionName === 'remove') {
            if (!window.confirm('Удалить карточку «' + (card.title || 'Новая карточка') + '» из редактируемой версии? На сайте это изменится после публикации.')) return;
            state.config.cards.splice(index, 1);
        } else {
            var next = index + (actionName === 'up' ? -1 : 1);
            if (next < 0 || next >= state.config.cards.length) return;
            state.config.cards.splice(index, 1);
            state.config.cards.splice(next, 0, card);
        }
        renumber();
        renderCards(actionName === 'remove' ? '' : card.id);
        schedulePreview(actionName === 'remove' ? '' : card.id);
        refreshDirty();
    });

    root.querySelector('[data-seasonal-add]').addEventListener('click', function () {
        var id = 'card-' + (window.crypto && crypto.randomUUID ? crypto.randomUUID() : Date.now().toString(36) + Math.random().toString(36).slice(2, 8));
        state.config.cards.push({ id: id, title: '', description: '', image: '', href: '', priceFrom: '', badge: '', badgeEnabled: false, badgeBackgroundColor: '#ffffff', badgeTextColor: '#735485', order: (state.config.cards.length + 1) * 10, active: true });
        renderCards(id);
        schedulePreview(id);
        refreshDirty();
        var article = cardsHost.lastElementChild;
        article.scrollIntoView({ block: 'center', behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth' });
        article.querySelector('[data-card-field="title"]').focus({ preventScroll: true });
    });

    form.addEventListener('change', async function (event) {
        var input = event.target;
        var isBackground = input.hasAttribute('data-seasonal-background-upload');
        if (!isBackground && !input.hasAttribute('data-card-upload')) return;
        var file = input.files && input.files[0];
        if (!file) return;
        if (file.size > 10 * 1024 * 1024) { notify('Изображение больше 10 МБ. Выберите файл меньшего размера.', 'error'); input.value = ''; return; }
        var article = input.closest('[data-card-id]');
        var card = article && getCard(article);
        var label = input.closest('label');
        var payload = new FormData();
        payload.append('image', file);
        payload.append('csrfToken', state.csrfToken);
        payload.append('kind', isBackground ? 'background' : 'card');
        state.uploads++;
        input.dataset.uploading = 'true';
        input.disabled = true;
        label.classList.add('is-busy');
        refreshDirty();
        notify('Оптимизация и загрузка изображения…');
        try {
            var result = await request('/api/seasonal-showcase-image.php', { method: 'POST', body: payload });
            if (isBackground) {
                state.config.backgroundImage = result.path;
                root.querySelector('[data-setting="backgroundImage"]').value = result.path;
                updateBackground();
            } else if (state.config.cards.includes(card)) {
                card.image = result.path;
                var currentArticle = Array.from(cardsHost.children).find(function (node) { return node.dataset.cardId === card.id; });
                currentArticle.querySelector('[data-card-field="image"]').value = result.path;
                updatePreview(currentArticle, card);
                schedulePreview(card.id);
            }
            notify('Изображение загружено в предпросмотр. Сохраните черновик или опубликуйте изменения.', 'success');
        } catch (error) { notify(error.message, 'error'); }
        finally {
            state.uploads--;
            delete input.dataset.uploading;
            input.disabled = false;
            input.value = '';
            label.classList.remove('is-busy');
            refreshDirty();
        }
    });

    function revealInvalid() {
        var invalid = Array.from(form.querySelectorAll('input,textarea,select')).find(function (input) { return !input.checkValidity(); });
        if (!invalid) return false;
        var details = invalid.closest('details');
        if (details) details.open = true;
        invalid.focus();
        invalid.reportValidity();
        return true;
    }

    async function persist(action) {
        var canSave = action === 'save-draft' ? state.dirty : state.dirty || state.hasUnpublishedChanges;
        if (state.saving || state.loading || state.uploads || !canSave || revealInvalid()) return;
        if (state.config.display.startsAt && state.config.display.endsAt && Date.parse(state.config.display.startsAt) >= Date.parse(state.config.display.endsAt)) {
            notify('Дата завершения показа должна быть позже даты начала.', 'error');
            return;
        }
        state.saving = true;
        state.pendingAction = action;
        refreshDirty();
        // Keep the entire unsaved form intact if validation or revision checking fails.
        var submitted = JSON.stringify(state.config);
        try {
            var result = await request('/api/seasonal-showcase.php', {
                method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: action, config: JSON.parse(submitted), revision: state.revision, publishedRevision: state.publishedRevision, csrfToken: state.csrfToken })
            });
            if (JSON.stringify(state.config) === submitted) adopt(result);
            else {
                adoptMetadata(result);
                state.saved = JSON.stringify(withDefaults(result.config));
            }
            notify(JSON.stringify(state.config) === state.saved
                ? action === 'publish' ? 'Витрина опубликована на сайте.' : 'Черновик сохранён. Опубликованная версия на сайте не изменилась.'
                : action === 'publish' ? 'Отправленная версия опубликована. Более новые правки остались в форме.' : 'Черновик сохранён. Более новые правки в форме ещё не сохранены.', 'success');
            if (action === 'publish') loadClickStatistics();
        } catch (error) {
            notify(error.status === 409 ? error.message + '\nВаши правки остаются в форме. «Перечитать черновик» загрузит сохранённый черновик. Если изменилась опубликованная версия, сравните с ней правки; «Вернуть опубликованную версию» заменит черновик текущей версией с сайта.' : error.message, 'error');
        } finally { state.saving = false; state.pendingAction = ''; refreshDirty(); }
    }

    // Enter submits only to the private draft. Publishing requires its own click.
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        persist('save-draft');
    });
    publishButton.addEventListener('click', function () { persist('publish'); });

    root.querySelector('[data-seasonal-discard]').addEventListener('click', async function () {
        if (state.saving || state.loading || state.uploads || !state.config) return;
        if (!window.confirm('Вернуть текущую опубликованную версию? Сохранённый черновик и несохранённые правки в форме будут заменены. Сайт останется без изменений.')) return;
        var submitted = JSON.stringify(state.config);
        state.saving = true;
        state.pendingAction = 'discard-draft';
        refreshDirty();
        try {
            var result = await request('/api/seasonal-showcase.php', {
                method: 'POST', headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ action: 'discard-draft', revision: state.revision, publishedRevision: state.publishedRevision, csrfToken: state.csrfToken })
            });
            if (JSON.stringify(state.config) === submitted) adopt(result);
            else { adoptMetadata(result); state.saved = JSON.stringify(withDefaults(result.config)); }
            loadClickStatistics();
            notify(JSON.stringify(state.config) === state.saved ? 'В форме текущая опубликованная версия. Черновик удалён, сайт не изменился.' : 'Черновик удалён. Более новые правки остались в форме.', 'success');
        } catch (error) { notify(error.message, 'error'); }
        finally { state.saving = false; state.pendingAction = ''; refreshDirty(); }
    });

    root.querySelector('[data-seasonal-retry]').addEventListener('click', load);
    root.querySelector('[data-seasonal-reload]').addEventListener('click', function () {
        if (state.dirty && !window.confirm('Перечитать черновик? Несохранённые изменения в этой форме будут заменены сохранённой версией.')) return;
        load();
    });
    window.addEventListener('beforeunload', function (event) {
        if (!state.dirty && !state.uploads) return;
        event.preventDefault();
        event.returnValue = '';
    });
    function refreshVisibleClickStatistics() { loadClickStatistics(true); }
    document.addEventListener('visibilitychange', refreshVisibleClickStatistics);
    window.addEventListener('focus', refreshVisibleClickStatistics);
    window.setInterval(refreshVisibleClickStatistics, 15000);
    window.addEventListener('message', function (event) {
        if (event.origin !== window.location.origin || event.source !== previewFrame.contentWindow || !event.data || typeof event.data !== 'object') return;
        if (event.data.type === 'seasonal-preview:ready') schedulePreview(undefined, true);
        if (event.data.type === 'seasonal-preview:height' && Number.isFinite(event.data.height)) {
            state.previewHeight = Math.min(5000, Math.max(100, Math.ceil(event.data.height)));
            resizePreview();
        }
    });
    previewFrame.addEventListener('load', function () { schedulePreview(undefined, true); });
    root.querySelector('[data-seasonal-preview-width]').addEventListener('change', function () { resizePreview(); });
    if (window.ResizeObserver) new ResizeObserver(resizePreview).observe(previewStage);
    else window.addEventListener('resize', resizePreview);
    load();
})();
