<?php
declare(strict_types=1);

require __DIR__ . '/seasonal-clicks-storage.php';
header('Cache-Control: no-store, max-age=0');
header('X-Content-Type-Options: nosniff');

try {
    http_response_code(n1SeasonalClicksHandle($_SERVER, $_POST));
} catch (InvalidArgumentException $exception) {
    $status = in_array($exception->getCode(), [400, 403, 405, 413, 415], true) ? $exception->getCode() : 400;
    if ($status === 405) header('Allow: POST');
    http_response_code($status);
} catch (Throwable $exception) {
    error_log('[seasonal-showcase-click] ' . $exception->getMessage());
    http_response_code(503);
}
