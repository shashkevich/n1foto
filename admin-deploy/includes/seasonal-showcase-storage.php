<?php
declare(strict_types=1);

require_once __DIR__ . '/site-storage.php';
require_once __DIR__ . '/pages.php';

function adminSeasonalCsrfToken(): string
{
    if (empty($_SESSION['seasonal_csrf']) || !is_string($_SESSION['seasonal_csrf'])) {
        $_SESSION['seasonal_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['seasonal_csrf'];
}

function adminSeasonalCheckCsrf($token): bool
{
    return is_string($token) && isset($_SESSION['seasonal_csrf'])
        && is_string($_SESSION['seasonal_csrf']) && hash_equals($_SESSION['seasonal_csrf'], $token);
}

function adminSeasonalConfigPath(): string
{
    return adminSiteFilePath('db/seasonal-showcase.json');
}

/** Optional paths are internal test seams; HTTP requests cannot override them. */
function adminSeasonalStoragePaths(?array $paths = null): array
{
    return array_replace([
        'published' => adminSeasonalConfigPath(),
        'draft' => dirname(__DIR__) . '/storage/seasonal-showcase-draft.php',
        'lock' => dirname(__DIR__) . '/storage/seasonal-showcase.lock',
    ], $paths ?? []);
}

/** Read the bytes used for optimistic concurrency, without modifying the config. */
function adminSeasonalRead(?array $paths = null): array
{
    $paths = adminSeasonalStoragePaths($paths);
    $bytes = @file_get_contents($paths['published']);
    if ($bytes === false) {
        throw new RuntimeException('Не удалось прочитать настройки сезонной витрины.', 500);
    }
    $config = json_decode($bytes, true);
    if (!is_array($config) || json_last_error() !== JSON_ERROR_NONE) {
        throw new RuntimeException('Файл настроек сезонной витрины содержит некорректный JSON.', 500);
    }
    return ['config' => $config, 'revision' => hash('sha256', $bytes)];
}

/** Only existing files inside the public site can become image/page URLs. */
function adminSeasonalLocalFile(string $value, array $extensions, bool $image = false): ?string
{
    $relative = ltrim($value, '/');
    if ($relative === '' || !preg_match('~^[a-zA-Z0-9][a-zA-Z0-9_./-]*$~D', $relative)
        || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $relative)
        || ($image && strpos($relative, 'img/') !== 0)
        || !in_array(strtolower(pathinfo($relative, PATHINFO_EXTENSION)), $extensions, true)) {
        return null;
    }
    $root = realpath(adminSiteRootPath());
    $resolved = realpath(adminSiteFilePath($relative));
    if ($root === false || $resolved === false || !is_file($resolved)) {
        return null;
    }
    $root = strtolower(str_replace('\\', '/', $root));
    $resolved = strtolower(str_replace('\\', '/', $resolved));
    return strpos($resolved, rtrim($root, '/') . '/') === 0 ? $relative : null;
}

function adminSeasonalDate(string $value): ?DateTimeImmutable
{
    if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
        return null;
    }
    try {
        $date = new DateTimeImmutable($value);
        $errors = DateTimeImmutable::getLastErrors();
        return is_array($errors) && ($errors['warning_count'] || $errors['error_count']) ? null : $date;
    } catch (Exception $exception) {
        return null;
    }
}

/** PHP 7.4-compatible list check; array_is_list is available only since PHP 8.1. */
function adminSeasonalIsList(array $values): bool
{
    $expected = 0;
    foreach ($values as $key => $value) {
        if ($key !== $expected++) return false;
    }
    return true;
}

/** Validate and normalize the complete editable schema. Returns config + field errors. */
function adminSeasonalValidate($input, ?array $existing = null): array
{
    $errors = [];
    if (!is_array($input)) {
        return ['config' => [], 'errors' => ['config' => 'Передайте объект настроек витрины.']];
    }
    $text = static function ($value, string $field, int $maximum, bool $required = false) use (&$errors): string {
        if ($value === null && !$required) {
            return '';
        }
        if (!is_string($value)) {
            $errors[$field] = 'Укажите текстовое значение.';
            return '';
        }
        $value = trim($value);
        $length = preg_match_all('/./us', $value);
        if ($length === false || $length > $maximum || ($required && $length === 0)) {
            $errors[$field] = $required && $value === '' ? 'Заполните это поле.' : 'Допускается не более ' . $maximum . ' символов.';
        }
        return $value;
    };
    $boolean = static function ($value, string $field, bool $default) use (&$errors): bool {
        if (!is_bool($value)) {
            $errors[$field] = 'Укажите включено или выключено.';
            return $default;
        }
        return $value;
    };
    $integer = static function ($value, string $field, int $min, int $max, int $default) use (&$errors): int {
        if (!is_int($value) || $value < $min || $value > $max) {
            $errors[$field] = 'Укажите целое число от ' . $min . ' до ' . $max . '.';
            return $default;
        }
        return $value;
    };
    $color = static function ($value, string $field) use ($text, &$errors): string {
        $value = $text($value, $field, 7, true);
        if (!preg_match('/^#[a-fA-F0-9]{6}$/D', $value)) {
            $errors[$field] = 'Укажите цвет в формате #RRGGBB.';
        }
        return $value;
    };
    // Missing new properties from an older editor must not reset saved customization.
    // Explicitly submitted values (including null) still go through normal validation.
    $valueOrSaved = static function (array $source, string $key, array $saved, $default) {
        return array_key_exists($key, $source) ? $source[$key] : ($saved[$key] ?? $default);
    };
    $identifier = static function ($value, string $field) use ($text, &$errors): string {
        $value = $text($value, $field, 80, true);
        if ($value !== '' && !preg_match('/^[a-z0-9][a-z0-9_-]*$/D', $value)) {
            $errors[$field] = 'Используйте латинские строчные буквы, цифры, дефис и подчёркивание.';
        }
        return $value;
    };
    $image = static function ($value, string $field, bool $required) use ($text, &$errors): string {
        $value = $text($value, $field, 500, $required);
        if ($value === '') {
            return '';
        }
        $validated = adminSeasonalLocalFile($value, ['svg', 'webp', 'avif', 'jpg', 'jpeg', 'png'], true);
        if ($validated === null) {
            $errors[$field] = 'Укажите существующее изображение в папке img: SVG, WebP, AVIF, JPG или PNG.';
            return $value;
        }
        return $validated;
    };
    $dateField = static function ($value, string $field, bool $required) use ($text, &$errors): string {
        $value = $text($value, $field, 40, $required);
        if ($value !== '' && adminSeasonalDate($value) === null) {
            $errors[$field] = 'Укажите существующую дату с часовым поясом, например 2027-01-01T00:00:00+03:00.';
        }
        return $value;
    };

    // Retain already-stored extension fields while normalizing the supported schema.
    $existing = $existing ?? [];
    $config = array_replace($existing, [
        'enabled' => $boolean($input['enabled'] ?? null, 'enabled', false),
        'id' => $identifier($input['id'] ?? null, 'id'),
        'eyebrow' => $text($valueOrSaved($input, 'eyebrow', $existing, ''), 'eyebrow', 160),
        'title' => $text($input['title'] ?? null, 'title', 160, true),
        'subtitle' => $text($valueOrSaved($input, 'subtitle', $existing, ''), 'subtitle', 500),
        'marketingText' => $text($valueOrSaved($input, 'marketingText', $existing, 'Особенные подарки для близких и вашей команды'), 'marketingText', 240),
        'buttonText' => $text($valueOrSaved($input, 'buttonText', $existing, 'Смотреть варианты'), 'buttonText', 60, true),
        'backgroundImage' => $image($valueOrSaved($input, 'backgroundImage', $existing, ''), 'backgroundImage', false),
        'theme' => [],
        'typography' => [],
        'display' => [],
        'countdown' => [],
        'carousel' => [],
        'cards' => [],
    ]);
    if (array_key_exists('marketingText', $input) && !is_string($input['marketingText'])) {
        $errors['marketingText'] = 'Укажите текстовое значение.';
    }
    $theme = is_array($input['theme'] ?? null) ? $input['theme'] : [];
    $savedTheme = is_array($existing['theme'] ?? null) ? $existing['theme'] : [];
    $config['theme'] = $savedTheme;
    foreach (['primary', 'surface', 'text', 'accent'] as $name) {
        $config['theme'][$name] = $color($theme[$name] ?? null, 'theme.' . $name);
    }
    $themeDefaults = [
        'title' => '#FFE000',
        'eyebrow' => '#FFFFFF',
        'subtitle' => '#FFFFFF',
        'marketing' => '#FFFFFF',
        'timerLabels' => '#FFFFFF',
        'timerHeading' => '#FFFFFF',
        'timerBackground' => '#450B79',
        'timerDigits' => '#FFFFFF',
        'activeBorder' => '#B77AFF',
        'activeGlow' => '#D9B6FF',
        'buttonBackground' => '#6915B5',
        'buttonText' => '#FFFFFF',
        'controls' => '#450B79',
    ];
    foreach ($themeDefaults as $name => $default) {
        $config['theme'][$name] = $color($valueOrSaved($theme, $name, $savedTheme, $default), 'theme.' . $name);
    }
    $typography = is_array($input['typography'] ?? null) ? $input['typography'] : [];
    if (array_key_exists('typography', $input)
        && (!is_array($input['typography']) || ($input['typography'] !== [] && adminSeasonalIsList($input['typography'])))) {
        $errors['typography'] = 'Передайте объект настроек размеров текста.';
    }
    $savedTypography = is_array($existing['typography'] ?? null) ? $existing['typography'] : [];
    $config['typography'] = $savedTypography;
    foreach (['title' => [18, 96], 'eyebrow' => [8, 32], 'subtitle' => [10, 40], 'marketing' => [10, 40], 'timerHeading' => [8, 32], 'timerLabels' => [8, 24]] as $name => $range) {
        $size = $valueOrSaved($typography, $name, $savedTypography, null);
        if ($size !== null && (!is_int($size) || $size < $range[0] || $size > $range[1])) {
            $errors['typography.' . $name] = 'Укажите целый размер от ' . $range[0] . ' до ' . $range[1] . ' px или оставьте «Авто».';
        }
        $config['typography'][$name] = $size;
    }
    $display = is_array($input['display'] ?? null) ? $input['display'] : [];
    $savedDisplay = is_array($existing['display'] ?? null) ? $existing['display'] : [];
    $config['display'] = $savedDisplay;
    foreach (['startsAt', 'endsAt'] as $name) {
        $config['display'][$name] = $dateField($valueOrSaved($display, $name, $savedDisplay, ''), 'display.' . $name, false);
    }
    $start = adminSeasonalDate($config['display']['startsAt']);
    $end = adminSeasonalDate($config['display']['endsAt']);
    if ($start && $end && $end <= $start) {
        $errors['display.endsAt'] = 'Окончание показа должно быть позже начала.';
    }
    $countdown = is_array($input['countdown'] ?? null) ? $input['countdown'] : [];
    $savedCountdown = is_array($existing['countdown'] ?? null) ? $existing['countdown'] : [];
    $countdownEnabled = $boolean($countdown['enabled'] ?? null, 'countdown.enabled', true);
    $config['countdown'] = array_replace($savedCountdown, [
        'enabled' => $countdownEnabled,
        'target' => $dateField($countdown['target'] ?? '', 'countdown.target', $countdownEnabled),
        'label' => $text($valueOrSaved($countdown, 'label', $savedCountdown, ''), 'countdown.label', 160),
        'completedLabel' => $text($valueOrSaved($countdown, 'completedLabel', $savedCountdown, ''), 'countdown.completedLabel', 160),
    ]);
    $carousel = is_array($input['carousel'] ?? null) ? $input['carousel'] : [];
    $savedCarousel = is_array($existing['carousel'] ?? null) ? $existing['carousel'] : [];
    $config['carousel'] = array_replace($savedCarousel, [
        'autoplay' => $boolean($carousel['autoplay'] ?? null, 'carousel.autoplay', true),
        'intervalMs' => $integer($carousel['intervalMs'] ?? null, 'carousel.intervalMs', 5000, 3600000, 5000),
        'transitionMs' => $integer($carousel['transitionMs'] ?? null, 'carousel.transitionMs', 500, 600, 550),
        'resumeDelayMs' => $integer($carousel['resumeDelayMs'] ?? null, 'carousel.resumeDelayMs', 10000, 3600000, 10000),
    ]);
    if (!isset($input['cards']) || !is_array($input['cards']) || !adminSeasonalIsList($input['cards']) || count($input['cards']) > 100) {
        $errors['cards'] = 'Допускается список из 0–100 карточек.';
    } else {
        $ids = [];
        $savedCards = [];
        foreach (is_array($existing['cards'] ?? null) ? $existing['cards'] : [] as $savedCard) {
            if (is_array($savedCard) && is_string($savedCard['id'] ?? null)) {
                $savedCards[$savedCard['id']] = $savedCard;
            }
        }
        foreach ($input['cards'] as $index => $card) {
            $prefix = 'cards.' . $index . '.';
            if (!is_array($card)) {
                $errors['cards.' . $index] = 'Карточка должна быть объектом.';
                continue;
            }
            $id = $identifier($card['id'] ?? null, $prefix . 'id');
            if (isset($ids[$id])) {
                $errors[$prefix . 'id'] = 'Идентификаторы карточек не должны повторяться.';
            }
            $ids[$id] = true;
            $savedCard = $savedCards[$id] ?? [];
            $href = $text($card['href'] ?? null, $prefix . 'href', 300, true);
            $validatedHref = $href !== '' ? adminSeasonalLocalFile($href, ['html']) : null;
            if ($href !== '' && $validatedHref === null) {
                $errors[$prefix . 'href'] = 'Выберите существующую страницу сайта с расширением .html.';
            }
            $badge = $text($valueOrSaved($card, 'badge', $savedCard, ''), $prefix . 'badge', 40);
            $config['cards'][] = array_replace($savedCard, [
                'id' => $id,
                'title' => $text($card['title'] ?? null, $prefix . 'title', 160, true),
                'image' => $image($card['image'] ?? null, $prefix . 'image', true),
                'description' => $text($valueOrSaved($card, 'description', $savedCard, ''), $prefix . 'description', 400),
                'href' => $validatedHref ?? $href,
                'priceFrom' => $text($valueOrSaved($card, 'priceFrom', $savedCard, ''), $prefix . 'priceFrom', 48),
                'badge' => $badge,
                'badgeEnabled' => $boolean($valueOrSaved($card, 'badgeEnabled', $savedCard, $badge !== ''), $prefix . 'badgeEnabled', $badge !== ''),
                'badgeBackgroundColor' => $color($valueOrSaved($card, 'badgeBackgroundColor', $savedCard, '#ffffff'), $prefix . 'badgeBackgroundColor'),
                'badgeTextColor' => $color($valueOrSaved($card, 'badgeTextColor', $savedCard, '#735485'), $prefix . 'badgeTextColor'),
                'order' => $integer($card['order'] ?? null, $prefix . 'order', 0, 10000, $index * 10),
                'active' => $boolean($card['active'] ?? null, $prefix . 'active', true),
            ]);
        }
    }
    return ['config' => $config, 'errors' => $errors];
}

class AdminSeasonalValidationException extends RuntimeException
{
    public array $errors;

    public function __construct(array $errors)
    {
        parent::__construct('Проверьте поля настроек и карточек.', 400);
        $this->errors = $errors;
    }
}

const ADMIN_SEASONAL_DRAFT_GUARD = "<?php exit; ?>\n";

/** A stable shared lock covers the editable revision and the publication base. */
function adminSeasonalWithLock(callable $callback, array $paths, int $mode = LOCK_EX): array
{
    $lock = @fopen($paths['lock'], 'c');
    if ($lock === false || !flock($lock, $mode)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('Не удалось заблокировать настройки для сохранения.', 500);
    }
    try {
        return $callback();
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function adminSeasonalEncode(array $data): string
{
    $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($encoded === false) {
        throw new RuntimeException('Не удалось подготовить настройки к сохранению.', 500);
    }
    return $encoded . PHP_EOL;
}

/** Never expose a partial JSON or a partial guarded draft file. */
function adminSeasonalWriteAtomic(string $path, string $bytes, int $permissions = 0644): void
{
    $temporaryPath = null;
    try {
        $directory = dirname($path);
        if (!is_writable($directory)) {
            throw new RuntimeException('Папка настроек недоступна для записи. Изменения не сохранены.', 500);
        }
        $temporaryPath = @tempnam($directory, '.seasonal-');
        if ($temporaryPath === false || realpath(dirname($temporaryPath)) !== realpath($directory)
            || @file_put_contents($temporaryPath, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new RuntimeException('Не удалось записать настройки. Изменения не сохранены.', 500);
        }
        @chmod($temporaryPath, $permissions);
        if (!@rename($temporaryPath, $path)) {
            throw new RuntimeException('Не удалось заменить файл настроек. Изменения не сохранены.', 500);
        }
        $temporaryPath = null;
    } finally {
        if (is_string($temporaryPath) && is_file($temporaryPath)) @unlink($temporaryPath);
    }
}

/** The PHP exit guard protects the draft even without Apache .htaccess support. */
function adminSeasonalDraftRead(array $paths): ?array
{
    if (!is_file($paths['draft'])) return null;
    $bytes = @file_get_contents($paths['draft']);
    if (!is_string($bytes) || strpos($bytes, ADMIN_SEASONAL_DRAFT_GUARD) !== 0) {
        throw new RuntimeException('Не удалось прочитать защищённый черновик витрины.', 500);
    }
    $draft = json_decode(substr($bytes, strlen(ADMIN_SEASONAL_DRAFT_GUARD)), true);
    if (!is_array($draft) || !is_array($draft['config'] ?? null)
        || !is_string($draft['publishedRevision'] ?? null)
        || !preg_match('/^[a-f0-9]{64}$/D', $draft['publishedRevision'])
        || !is_string($draft['savedAt'] ?? null) || adminSeasonalDate($draft['savedAt']) === null) {
        throw new RuntimeException('Защищённый черновик содержит некорректные данные.', 500);
    }
    return ['data' => $draft, 'revision' => hash('sha256', $bytes)];
}

/** Caller holds the lock. A completed publication marker is a consumed draft. */
function adminSeasonalEditorState(array $paths): array
{
    $published = adminSeasonalRead($paths);
    $storedDraft = adminSeasonalDraftRead($paths);
    $draft = $storedDraft['data'] ?? null;
    $consumed = $draft && (
        ($draft['synced'] ?? false) === true
        || (($draft['publicationRevision'] ?? null) === $published['revision'] && $draft['config'] === $published['config'])
    );
    $hasDraft = $draft !== null && !$consumed;
    return [
        'config' => $hasDraft ? $draft['config'] : $published['config'],
        'revision' => $hasDraft ? $storedDraft['revision'] : $published['revision'],
        'publishedRevision' => $hasDraft ? $draft['publishedRevision'] : $published['revision'],
        'currentPublishedRevision' => $published['revision'],
        'hasDraft' => $hasDraft,
        'hasUnpublishedChanges' => $hasDraft && $draft['config'] !== $published['config'],
        'draftSavedAt' => $hasDraft ? $draft['savedAt'] : null,
    ];
}

function adminSeasonalEditorRead(?array $paths = null): array
{
    $paths = adminSeasonalStoragePaths($paths);
    return adminSeasonalWithLock(static function () use ($paths): array {
        return adminSeasonalEditorState($paths);
    }, $paths, LOCK_SH);
}

/** Draft values win; published extension fields remain available as a fallback. */
function adminSeasonalEditorFallback(array $published, array $editable): array
{
    $fallback = array_replace($published, $editable);
    foreach (['theme', 'typography', 'display', 'countdown', 'carousel'] as $name) {
        $fallback[$name] = array_replace(
            is_array($published[$name] ?? null) ? $published[$name] : [],
            is_array($editable[$name] ?? null) ? $editable[$name] : []
        );
    }
    $publishedCards = [];
    foreach (is_array($published['cards'] ?? null) ? $published['cards'] : [] as $card) {
        if (is_array($card) && is_string($card['id'] ?? null)) $publishedCards[$card['id']] = $card;
    }
    $fallback['cards'] = array_map(static function (array $card) use ($publishedCards): array {
        return array_replace($publishedCards[$card['id'] ?? ''] ?? [], $card);
    }, is_array($editable['cards'] ?? null) ? $editable['cards'] : []);
    return $fallback;
}

/** Action and CSRF checks are shared by HTTP handling and isolated integration tests. */
function adminSeasonalHandleEdit(array $payload, ?array $paths = null): array
{
    if (!adminSeasonalCheckCsrf($payload['csrfToken'] ?? null)) {
        throw new RuntimeException('Сессия редактирования устарела. Обновите страницу.', 403);
    }
    $action = $payload['action'] ?? null;
    if (!is_string($action) || !in_array($action, ['save-draft', 'publish', 'discard-draft'], true)) {
        throw new RuntimeException('Укажите действие: сохранить черновик, опубликовать или вернуть опубликованную версию.', 400);
    }
    foreach ($action === 'discard-draft' ? ['revision'] : ['revision', 'publishedRevision'] as $field) {
        if (!is_string($payload[$field] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $payload[$field])) {
            throw new RuntimeException('Не указана версия настроек. Перечитайте данные перед сохранением.', 400);
        }
    }
    if ($action === 'discard-draft') return adminSeasonalDiscardDraft($payload['revision'], $paths);
    return $action === 'publish'
        ? adminSeasonalPublish($payload['config'] ?? null, $payload['revision'], $payload['publishedRevision'], $paths)
        : adminSeasonalSaveDraft($payload['config'] ?? null, $payload['revision'], $payload['publishedRevision'], $paths);
}

function adminSeasonalSaveDraft($input, string $revision, string $publishedRevision, ?array $paths = null): array
{
    return adminSeasonalEdit('save-draft', $input, $revision, $publishedRevision, $paths);
}

function adminSeasonalPublish($input, string $revision, string $publishedRevision, ?array $paths = null): array
{
    return adminSeasonalEdit('publish', $input, $revision, $publishedRevision, $paths);
}

/** Deliberate recovery from a stale draft; the published file is never touched. */
function adminSeasonalDiscardDraft(string $revision, ?array $paths = null): array
{
    $paths = adminSeasonalStoragePaths($paths);
    return adminSeasonalWithLock(static function () use ($revision, $paths): array {
        $state = adminSeasonalEditorState($paths);
        if (!hash_equals($state['revision'], $revision)) {
            throw new RuntimeException('Черновик изменился в другом окне. Перечитайте данные перед удалением черновика.', 409);
        }
        if (is_file($paths['draft']) && !@unlink($paths['draft'])) {
            // A synchronized private tombstone also consumes a draft on filesystems where unlink fails.
            $published = adminSeasonalRead($paths);
            $synced = ['config' => $published['config'], 'publishedRevision' => $published['revision'], 'savedAt' => gmdate('c'), 'synced' => true];
            adminSeasonalWriteAtomic($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($synced), 0600);
        }
        return adminSeasonalEditorState($paths);
    }, $paths);
}

/** The only path to a public write is the explicitly named publish action. */
function adminSeasonalEdit(string $action, $input, string $revision, string $publishedRevision, ?array $paths = null): array
{
    if (!in_array($action, ['save-draft', 'publish'], true)) {
        throw new RuntimeException('Неизвестное действие с витриной.', 400);
    }
    $paths = adminSeasonalStoragePaths($paths);
    return adminSeasonalWithLock(static function () use ($action, $input, $revision, $publishedRevision, $paths): array {
        $state = adminSeasonalEditorState($paths);
        if (!hash_equals($state['revision'], $revision) || !hash_equals($state['publishedRevision'], $publishedRevision)) {
            throw new RuntimeException('Черновик изменился в другом окне. Перечитайте данные; ваши правки остались в форме.', 409);
        }
        if ($action === 'publish' && !hash_equals($state['currentPublishedRevision'], $publishedRevision)) {
            throw new RuntimeException('Опубликованная витрина изменилась после создания черновика. Публикация отменена; черновик сохранён.', 409);
        }
        $published = adminSeasonalRead($paths);
        if ($action === 'publish' && !hash_equals($published['revision'], $publishedRevision)) {
            throw new RuntimeException('Опубликованная витрина изменилась. Публикация отменена; черновик сохранён.', 409);
        }
        $validated = adminSeasonalValidate($input, adminSeasonalEditorFallback($published['config'], $state['config']));
        if ($validated['errors']) throw new AdminSeasonalValidationException($validated['errors']);
        $config = $validated['config'];
        $draft = ['config' => $config, 'publishedRevision' => $state['publishedRevision'], 'savedAt' => gmdate('c')];
        if ($action === 'save-draft') {
            adminSeasonalWriteAtomic($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($draft), 0600);
        } else {
            $publishedBytes = adminSeasonalEncode($config);
            // Prepare a private journal first. If the public write fails, all edits remain a draft.
            // If cleanup fails after a successful write, this marker prevents a stale draft appearing.
            $draft['publicationRevision'] = hash('sha256', $publishedBytes);
            adminSeasonalWriteAtomic($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($draft), 0600);
            if (!hash_equals(adminSeasonalRead($paths)['revision'], $publishedRevision)) {
                throw new RuntimeException('Опубликованная витрина изменилась во время подготовки. Публикация отменена; правки сохранены в черновике.', 409);
            }
            adminSeasonalWriteAtomic($paths['published'], $publishedBytes);
            if (!@unlink($paths['draft'])) {
                $draft['publishedRevision'] = $draft['publicationRevision'];
                $draft['synced'] = true;
                try {
                    adminSeasonalWriteAtomic($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($draft), 0600);
                } catch (RuntimeException $exception) {
                    // The prepared journal also recognizes this exact successful publication.
                }
            }
        }
        return adminSeasonalEditorState($paths);
    }, $paths);
}

function adminSeasonalPageOptions(): array
{
    $options = [];
    foreach (adminSitePages() as $page) {
        $path = $page['path'] === '/' ? 'index.html' : ltrim($page['path'], '/');
        if (adminSeasonalLocalFile($path, ['html']) !== null) {
            $options[$path] = ['href' => $path, 'title' => $page['title']];
        }
    }
    return array_values($options);
}
