<?php
declare(strict_types=1);

/** Aggregate counters only: no visitor identifiers, cookies, IPs or event history. */
const N1_SEASONAL_CLICKS_GUARD = "<?php exit; ?>\n";

function n1SeasonalClicksPaths(?array $overrides = null): array
{
    $root = dirname(__DIR__);
    return array_replace([
        'published' => $root . '/db/seasonal-showcase.json',
        'data' => $root . '/db/.seasonal-clicks.php',
        'lock' => $root . '/db/.seasonal-clicks.lock',
    ], $overrides ?? []);
}

function n1SeasonalClicksValidId($value): bool
{
    return is_string($value) && preg_match('/^[a-z0-9][a-z0-9_-]{0,79}$/D', $value) === 1;
}

/** Normalize actual HTTP(S) origins without trusting forwarded host/protocol headers. */
function n1SeasonalClicksOrigin(string $url, bool $authorityOnly = false): ?string
{
    if ($url === '' || preg_match('/[\x00-\x20\x7f]/', $url)) return null;
    $parts = parse_url($url);
    if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])
        || isset($parts['user']) || isset($parts['pass'])) return null;
    $scheme = strtolower($parts['scheme']);
    $host = strtolower($parts['host']);
    if (!in_array($scheme, ['http', 'https'], true)
        || !preg_match('/^(?:[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?|\[[0-9a-f:.]+\])$/D', $host)) return null;
    if ($authorityOnly && ((!empty($parts['path']) && $parts['path'] !== '/')
        || array_key_exists('query', $parts) || array_key_exists('fragment', $parts))) return null;
    $port = $parts['port'] ?? ($scheme === 'https' ? 443 : 80);
    if ($port < 1 || $port > 65535) return null;
    return $scheme . '://' . $host . ':' . $port;
}

function n1SeasonalClicksSameOrigin(array $server): bool
{
    $host = $server['HTTP_HOST'] ?? null;
    if (!is_string($host) || $host === '') return false;
    $https = (!empty($server['HTTPS']) && strtolower((string) $server['HTTPS']) !== 'off')
        || (string) ($server['SERVER_PORT'] ?? '') === '443';
    $expected = n1SeasonalClicksOrigin(($https ? 'https://' : 'http://') . $host, true);
    if ($expected === null) return false;
    $fetchSite = strtolower(trim((string) ($server['HTTP_SEC_FETCH_SITE'] ?? '')));
    if (isset($server['HTTP_SEC_FETCH_SITE']) && $fetchSite !== 'same-origin') return false;

    // Some browsers omit Origin on same-origin POSTs and send only the page referrer.
    $hasOrigin = array_key_exists('HTTP_ORIGIN', $server);
    $source = $hasOrigin ? $server['HTTP_ORIGIN'] : ($server['HTTP_REFERER'] ?? null);
    $sourceOrigin = is_string($source) ? n1SeasonalClicksOrigin($source, $hasOrigin) : null;
    if ($sourceOrigin === null) return false;
    if ($sourceOrigin === $expected) return true;

    // TLS can terminate before PHP. Only accept the HTTPS origin on the same host
    // if the browser itself confirmed a same-origin request.
    return !$https && $fetchSite === 'same-origin' && $sourceOrigin === n1SeasonalClicksOrigin('https://' . $host, true);
}

function n1SeasonalClicksPublished(array $paths): array
{
    $bytes = @file_get_contents($paths['published']);
    $config = is_string($bytes) ? json_decode($bytes, true) : null;
    if (!is_array($config) || json_last_error() !== JSON_ERROR_NONE || !n1SeasonalClicksValidId($config['id'] ?? null)) {
        throw new RuntimeException('Не удалось прочитать опубликованную витрину.', 503);
    }
    return $config;
}

function n1SeasonalClicksDate($value): ?int
{
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:Z|[+-]\d{2}:\d{2})$/D', $value)) return null;
    try {
        $date = new DateTimeImmutable($value);
        $errors = DateTimeImmutable::getLastErrors();
        if (is_array($errors) && ($errors['warning_count'] || $errors['error_count'])) return null;
        return $date->getTimestamp();
    } catch (Exception $exception) {
        return null;
    }
}

function n1SeasonalClicksCanCount(array $config, string $campaign, string $cardId, int $now): bool
{
    if (($config['enabled'] ?? false) !== true || ($config['id'] ?? null) !== $campaign) return false;
    $display = $config['display'] ?? [];
    if (!is_array($display)) return false;
    foreach (['startsAt', 'endsAt'] as $bound) {
        if (!isset($display[$bound]) || $display[$bound] === '') continue;
        $timestamp = n1SeasonalClicksDate($display[$bound]);
        if ($timestamp === null || ($bound === 'startsAt' && $now < $timestamp)
            || ($bound === 'endsAt' && $now >= $timestamp)) return false;
    }
    foreach (is_array($config['cards'] ?? null) ? $config['cards'] : [] as $card) {
        if (is_array($card) && ($card['id'] ?? null) === $cardId && ($card['active'] ?? false) === true) return true;
    }
    return false;
}

/** Counts remain exactly representable in both PHP integers and browser JSON numbers. */
function n1SeasonalClicksLimit(): int
{
    return min(PHP_INT_MAX, 9007199254740991);
}

function n1SeasonalClicksTotal(array $cards): int
{
    $total = 0;
    foreach ($cards as $cardId => $count) {
        if (!n1SeasonalClicksValidId((string) $cardId) || !is_int($count) || $count < 0
            || $count > n1SeasonalClicksLimit() - $total) {
            throw new RuntimeException('Файл статистики содержит некорректные счётчики.', 503);
        }
        $total += $count;
    }
    return $total;
}

/** Missing storage means a fresh counter; unreadable/corrupt storage is never reset. */
function n1SeasonalClicksRead(array $paths): array
{
    if (!file_exists($paths['data'])) return ['version' => 1, 'campaigns' => []];
    $bytes = is_file($paths['data']) ? @file_get_contents($paths['data']) : false;
    if (!is_string($bytes) || strpos($bytes, N1_SEASONAL_CLICKS_GUARD) !== 0) {
        throw new RuntimeException('Не удалось прочитать защищённую статистику витрины.', 503);
    }
    $data = json_decode(substr($bytes, strlen(N1_SEASONAL_CLICKS_GUARD)), true);
    if (!is_array($data) || json_last_error() !== JSON_ERROR_NONE || ($data['version'] ?? null) !== 1
        || !is_array($data['campaigns'] ?? null)) {
        throw new RuntimeException('Файл статистики повреждён; счётчики сохранены без изменений.', 503);
    }
    foreach ($data['campaigns'] as $campaign => $entry) {
        if (!n1SeasonalClicksValidId((string) $campaign) || !is_array($entry) || !is_array($entry['cards'] ?? null)) {
            throw new RuntimeException('Файл статистики содержит некорректную кампанию.', 503);
        }
        n1SeasonalClicksTotal($entry['cards']);
    }
    return $data;
}

function n1SeasonalClicksWrite(array $paths, array $data): void
{
    $campaigns = [];
    foreach ($data['campaigns'] as $campaign => $entry) {
        $entry['cards'] = (object) $entry['cards'];
        $campaigns[$campaign] = $entry;
    }
    $data['campaigns'] = (object) $campaigns;
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if (!is_string($json)) throw new RuntimeException('Не удалось подготовить статистику к сохранению.', 503);
    $bytes = N1_SEASONAL_CLICKS_GUARD . $json . PHP_EOL;
    $directory = dirname($paths['data']);
    $temporary = null;
    try {
        if (!is_writable($directory)) throw new RuntimeException('Статистика временно недоступна для записи.', 503);
        $temporary = @tempnam($directory, '.seasonal-clicks-');
        if (!is_string($temporary) || realpath(dirname($temporary)) !== realpath($directory)
            || @file_put_contents($temporary, $bytes, LOCK_EX) !== strlen($bytes)) {
            throw new RuntimeException('Не удалось сохранить статистику; исходные счётчики не изменены.', 503);
        }
        // The guard and HTTP access rule protect the aggregate data; the admin vhost can read it.
        @chmod($temporary, 0644);
        if (!@rename($temporary, $paths['data'])) {
            throw new RuntimeException('Не удалось заменить файл статистики; исходные счётчики не изменены.', 503);
        }
        $temporary = null;
    } finally {
        if (is_string($temporary) && is_file($temporary)) @unlink($temporary);
    }
}

/** All increments share a stable lock; atomic replacement keeps readers consistent. */
function n1SeasonalClicksRecord(string $campaign, string $cardId, ?array $overrides = null, ?int $now = null): bool
{
    if (!n1SeasonalClicksValidId($campaign) || !n1SeasonalClicksValidId($cardId)) {
        throw new InvalidArgumentException('Некорректные идентификаторы витрины.', 400);
    }
    $paths = n1SeasonalClicksPaths($overrides);
    $now = $now ?? time();
    if (!n1SeasonalClicksCanCount(n1SeasonalClicksPublished($paths), $campaign, $cardId, $now)) return false;
    $lock = @fopen($paths['lock'], 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        if (is_resource($lock)) fclose($lock);
        throw new RuntimeException('Статистика временно недоступна.', 503);
    }
    try {
        // A form may have been published while this request waited for another increment.
        if (!n1SeasonalClicksCanCount(n1SeasonalClicksPublished($paths), $campaign, $cardId, $now)) return false;
        $data = n1SeasonalClicksRead($paths);
        $cards = $data['campaigns'][$campaign]['cards'] ?? [];
        if (n1SeasonalClicksTotal($cards) >= n1SeasonalClicksLimit()) throw new RuntimeException('Достигнут предел счётчика.', 503);
        if (!isset($data['campaigns'][$campaign])) $data['campaigns'][$campaign] = ['cards' => []];
        $data['campaigns'][$campaign]['cards'][$cardId] = ($cards[$cardId] ?? 0) + 1;
        n1SeasonalClicksWrite($paths, $data);
        return true;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Read-only snapshot: atomic data replacement means no writer lock is needed here. */
function n1SeasonalClicksSnapshot(?array $overrides = null): array
{
    $paths = n1SeasonalClicksPaths($overrides);
    $campaign = n1SeasonalClicksPublished($paths)['id'];
    $data = n1SeasonalClicksRead($paths);
    $cards = $data['campaigns'][$campaign]['cards'] ?? [];
    return ['campaignId' => $campaign, 'total' => n1SeasonalClicksTotal($cards), 'cards' => (object) $cards];
}

/** Shared request checks for HTTP handling and isolated integration tests. */
function n1SeasonalClicksHandle(array $server, array $post, ?array $overrides = null, ?int $now = null): int
{
    if (($server['REQUEST_METHOD'] ?? '') !== 'POST') throw new InvalidArgumentException('Метод не поддерживается.', 405);
    if (!n1SeasonalClicksSameOrigin($server)) throw new InvalidArgumentException('Недопустимый источник запроса.', 403);
    if ((int) ($server['CONTENT_LENGTH'] ?? 0) > 1024) throw new InvalidArgumentException('Слишком большой запрос.', 413);
    $type = strtolower(trim(explode(';', (string) ($server['CONTENT_TYPE'] ?? ''))[0]));
    if ($type !== 'application/x-www-form-urlencoded') throw new InvalidArgumentException('Неподдерживаемый тип запроса.', 415);
    if (count($post) !== 2 || !n1SeasonalClicksValidId($post['campaign'] ?? null) || !n1SeasonalClicksValidId($post['card'] ?? null)) {
        throw new InvalidArgumentException('Некорректные идентификаторы витрины.', 400);
    }
    return n1SeasonalClicksRecord($post['campaign'], $post['card'], $overrides, $now) ? 204 : 404;
}
