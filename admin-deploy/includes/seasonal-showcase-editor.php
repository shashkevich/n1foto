<?php
declare(strict_types=1);

function adminRenderSeasonalShowcaseEditor(array $sitePage): void
{
    if (($sitePage['id'] ?? '') !== 'seasonal-showcase') {
        return;
    }
    $renderColor = static function (string $key, string $label, ?string $shortLabel = null): void {
        ?>
        <div class="field seasonal-admin__color-field">
          <span><?= adminEscape($shortLabel ?? $label) ?></span>
          <div class="seasonal-admin__color-pair" data-color-pair>
            <input type="color" data-setting-color="theme.<?= adminEscape($key) ?>" aria-label="<?= adminEscape($label) ?>: выбрать цвет">
            <input type="text" data-setting="theme.<?= adminEscape($key) ?>" data-color-hex pattern="#[0-9a-fA-F]{6}" maxlength="7" required autocomplete="off" spellcheck="false" aria-label="<?= adminEscape($label) ?>: HEX" placeholder="#3d0075">
          </div>
        </div>
        <?php
    };
    $renderTextStyle = static function (string $key, string $label, int $min, int $max) use ($renderColor): void {
        ?>
        <div class="seasonal-admin__text-options">
          <?php $renderColor($key, 'Цвет: ' . $label, 'Цвет'); ?>
          <label class="field seasonal-admin__font-field">
            <span>Размер, px</span>
            <input type="number" data-setting="typography.<?= adminEscape($key) ?>" data-nullable="true" min="<?= $min ?>" max="<?= $max ?>" step="1" placeholder="Авто" aria-label="<?= adminEscape('Размер: ' . $label . ', px') ?>" title="Авто — адаптивный размер">
          </label>
        </div>
        <?php
    };
    ?>
    <link rel="stylesheet" href="/assets/seasonal-showcase-admin.css?v=20261215-1">
    <section class="seasonal-admin" id="seasonal-showcase-editor" data-seasonal-admin>
      <div class="section-heading embedded-heading">
        <div>
          <h2>Управление витриной</h2>
          <p>Тексты, оформление, таймер и карточки праздничного блока на главной.</p>
        </div>
        <a class="button button-soft" href="<?= adminEscape(adminPublicSiteUrl('/')) ?>" target="_blank" rel="noopener">Открыть опубликованную версию</a>
      </div>
      <div class="notice" data-seasonal-message role="status" aria-live="polite">Загрузка настроек витрины…</div>
      <button class="button button-soft" type="button" data-seasonal-retry hidden>Повторить загрузку</button>
      <div class="seasonal-admin__workspace" data-seasonal-workspace hidden>
      <details class="panel seasonal-admin__preview" id="seasonal-live-preview" data-seasonal-preview-panel open>
        <summary>Предпросмотр витрины</summary>
        <div class="seasonal-admin__preview-toolbar">
          <label class="field"><span>Размер экрана</span><select data-seasonal-preview-width><option value="1280">Компьютер · 1280 px</option><option value="768">Планшет · 768 px</option><option value="390">Смартфон · 390 px</option></select></label>
          <span class="seasonal-admin__preview-zoom" data-seasonal-preview-zoom></span>
        </div>
        <p class="seasonal-admin__publication-state" data-seasonal-publication-state role="status" aria-live="polite"></p>
        <div class="seasonal-admin__preview-viewport">
          <div class="seasonal-admin__preview-stage" data-seasonal-preview-stage>
            <iframe src="/seasonal-showcase-preview.php" title="Предпросмотр сезонной витрины" data-seasonal-preview-frame></iframe>
          </div>
        </div>
        <p class="seasonal-admin__hint" data-seasonal-preview-visibility>Изменения видны здесь сразу. На главной — только после публикации.</p>
      </details>
      <form class="seasonal-admin__form" data-seasonal-form novalidate hidden>
        <nav class="seasonal-admin__tabs" aria-label="Настройки сезонной витрины">
          <a class="seasonal-admin__preview-link" href="#seasonal-live-preview">Предпросмотр ↑</a>
          <a href="#seasonal-main-settings">Основные настройки</a>
          <a href="#seasonal-colors">Цветовое оформление</a>
          <a href="#seasonal-timer">Таймер</a>
          <a href="#seasonal-carousel">Карусель</a>
          <a href="#seasonal-cards">Карточки</a>
        </nav>
        <section class="panel seasonal-admin__settings" id="seasonal-main-settings">
          <h3>Основные настройки</h3>
          <div class="seasonal-admin__row">
            <label class="seasonal-admin__check"><input type="checkbox" data-setting="enabled"> Показывать витрину на главной</label>
            <span class="seasonal-admin__dirty" data-seasonal-dirty aria-live="polite">Изменений нет</span>
          </div>
            <div class="seasonal-admin__copy-grid seasonal-admin__section-fields">
              <div class="seasonal-admin__copy-item">
                <label class="field"><span>Заголовок</span><input data-setting="title" maxlength="160" required></label>
                <?php $renderTextStyle('title', 'Заголовок', 18, 96); ?>
              </div>
              <div class="seasonal-admin__copy-item">
                <label class="field"><span>Надпись над заголовком</span><input data-setting="eyebrow" maxlength="160"></label>
                <?php $renderTextStyle('eyebrow', 'Надпись над заголовком', 8, 32); ?>
              </div>
              <div class="seasonal-admin__copy-item">
                <label class="field"><span>Подзаголовок</span><textarea data-setting="subtitle" maxlength="500" rows="2"></textarea></label>
                <?php $renderTextStyle('subtitle', 'Подзаголовок', 10, 40); ?>
              </div>
              <div class="seasonal-admin__copy-item">
                <label class="field"><span>Текст под таймером</span><textarea data-setting="marketingText" maxlength="240" rows="2"></textarea></label>
                <?php $renderTextStyle('marketing', 'Текст под таймером', 10, 40); ?>
                <p class="seasonal-admin__hint">Показывается один раз. Пустое поле скрывает текст.</p>
              </div>
              <div class="seasonal-admin__copy-item seasonal-admin__wide">
                <label class="field"><span>Надпись на кнопке карточки</span><input data-setting="buttonText" maxlength="60" required></label>
                <div class="seasonal-admin__grid seasonal-admin__copy-options">
                  <?php $renderColor('buttonBackground', 'Фон кнопки'); ?>
                  <?php $renderColor('buttonText', 'Текст кнопки'); ?>
                </div>
              </div>
            </div>
            <p class="seasonal-admin__hint">Пустой размер «Авто» сохраняет адаптивный размер текста.</p>
            <div class="seasonal-admin__grid seasonal-admin__section-fields">
              <label class="field"><span>Начать показ · московское время</span><input type="datetime-local" data-setting="display.startsAt"></label>
              <label class="field"><span>Завершить показ · московское время</span><input type="datetime-local" data-setting="display.endsAt"></label>
            </div>
            <p class="seasonal-admin__hint">Пустая дата снимает ограничение с этой стороны. Вне заданного периода витрина скрыта.</p>
            <h4 class="seasonal-admin__subheading">Фоновое изображение</h4>
            <div class="seasonal-admin__grid">
              <label class="field seasonal-admin__wide"><span>Путь фонового изображения</span><input data-setting="backgroundImage" placeholder="img/seasonal/winter-background.svg"><small>Изображение из папки img. Можно оставить пустым.</small></label>
              <div class="seasonal-admin__wide seasonal-admin__upload-row">
                <label class="button button-soft seasonal-admin__upload">Загрузить фон<input type="file" accept="image/jpeg,image/png,image/webp" data-seasonal-background-upload></label>
                <span class="seasonal-admin__hint">JPG, PNG или WebP до 10 МБ. Сохранится оптимизированный WebP.</span>
              </div>
              <div class="seasonal-admin__background seasonal-admin__wide" data-seasonal-background-preview aria-label="Предпросмотр фона"></div>
            </div>
        </section>
        <section class="panel" id="seasonal-colors">
            <h3>Цветовое оформление</h3>
            <p class="seasonal-admin__hint">Выберите цвет в палитре или введите HEX вида #3d0075.</p>
            <h4 class="seasonal-admin__subheading">Основная палитра</h4>
            <div class="seasonal-admin__colors">
              <?php foreach (['primary' => 'Фирменный цвет', 'surface' => 'Подложка', 'text' => 'Текст карточек', 'accent' => 'Акцент'] as $key => $label) { $renderColor($key, $label); } ?>
            </div>
            <h4 class="seasonal-admin__subheading">Таймер</h4>
            <div class="seasonal-admin__colors">
              <?php foreach (['timerBackground' => 'Фон цифр', 'timerDigits' => 'Цифры'] as $key => $label) { $renderColor($key, $label); } ?>
              <div class="seasonal-admin__copy-item seasonal-admin__wide">
                <p class="seasonal-admin__control-title">Подписи единиц времени</p>
                <?php $renderTextStyle('timerLabels', 'Подписи единиц времени', 8, 24); ?>
              </div>
            </div>
            <h4 class="seasonal-admin__subheading">Активная карточка и управление</h4>
            <div class="seasonal-admin__colors">
              <?php foreach (['activeBorder' => 'Обводка карточки', 'activeGlow' => 'Свечение карточки', 'controls' => 'Элементы управления каруселью'] as $key => $label) { $renderColor($key, $label); } ?>
            </div>
        </section>
        <section class="panel" id="seasonal-timer">
            <h3>Таймер</h3>
            <div class="seasonal-admin__grid">
              <label class="seasonal-admin__check seasonal-admin__wide"><input type="checkbox" data-setting="countdown.enabled"> Показывать таймер</label>
              <label class="field seasonal-admin__wide"><span>Событие · московское время</span><input type="datetime-local" data-setting="countdown.target"></label>
              <div class="seasonal-admin__copy-item seasonal-admin__wide">
                <div class="seasonal-admin__grid">
                  <label class="field"><span>Надпись над таймером</span><input data-setting="countdown.label" maxlength="160"></label>
                  <label class="field"><span>Надпись после наступления события</span><input data-setting="countdown.completedLabel" maxlength="160"></label>
                </div>
                <?php $renderTextStyle('timerHeading', 'Надписи над таймером', 8, 32); ?>
                <p class="seasonal-admin__hint">Цвет и размер общие для обеих надписей.</p>
              </div>
            </div>
        </section>
        <section class="panel" id="seasonal-carousel">
            <h3>Карусель</h3>
            <div class="seasonal-admin__grid">
              <label class="seasonal-admin__check seasonal-admin__wide"><input type="checkbox" data-setting="carousel.autoplay"> Включить автопрокрутку</label>
              <label class="field"><span>Интервал, секунд</span><input type="number" min="5" max="3600" step="1" data-setting="carousel.intervalMs" data-factor="1000" required></label>
              <label class="field"><span>Переход, миллисекунд</span><input type="number" min="500" max="600" step="10" data-setting="carousel.transitionMs" required></label>
              <label class="field"><span>Пауза после ручного управления, секунд</span><input type="number" min="10" max="3600" step="1" data-setting="carousel.resumeDelayMs" data-factor="1000" required></label>
            </div>
        </section>
        <section class="panel" id="seasonal-cards">
          <div class="seasonal-admin__row seasonal-admin__cards-heading">
            <div><h3>Карточки <span data-seasonal-count></span></h3><p class="seasonal-admin__hint">Карточки показываются в этом порядке. Выключенную карточку можно сохранить для следующей акции.</p></div>
            <button type="button" class="button button-soft" data-seasonal-add>Добавить карточку</button>
          </div>
          <p class="seasonal-admin__click-total" data-seasonal-click-total role="status" aria-live="polite" aria-busy="true">Всего переходов: …</p>
          <div class="seasonal-admin__cards" data-seasonal-cards></div>
          <p class="seasonal-admin__empty" data-seasonal-empty hidden>Карточек пока нет. Добавьте первую карточку, чтобы витрина появилась на главной.</p>
        </section>
        <div class="seasonal-admin__savebar">
          <span data-seasonal-save-hint>Черновик доступен только в админке. На сайте — после публикации.</span>
          <div class="seasonal-admin__draft-tools">
            <button type="button" class="button button-soft" data-seasonal-reload>Перечитать черновик</button>
            <button type="button" class="button button-soft" data-seasonal-discard hidden>Вернуть опубликованную версию</button>
          </div>
          <div class="seasonal-admin__save-actions">
            <button type="submit" class="button button-soft" data-seasonal-save disabled>Сохранить черновик</button>
            <button type="button" class="button button-primary" data-seasonal-publish disabled>Опубликовать на сайте</button>
          </div>
        </div>
      </form>
      </div>
    </section>
    <script src="/assets/seasonal-showcase-admin.js?v=20261216-1" defer></script>
    <?php
}
