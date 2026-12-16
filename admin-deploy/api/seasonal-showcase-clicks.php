<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/auth.php';
require dirname(__DIR__) . '/includes/site-storage.php';
adminRequireLogin();
header('Content-Type: application/json; charset=utf-8');

function adminSeasonalClicksResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    adminSeasonalClicksResponse(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}

$helper = adminSiteFilePath('php/seasonal-clicks-storage.php');
if (!is_file($helper)) {
    adminSeasonalClicksResponse(['ok' => false, 'error' => 'Статистика пока недоступна. Дождитесь обновления основной части сайта.'], 503);
}

try {
    require_once $helper;
    if (!function_exists('n1SeasonalClicksSnapshot')) {
        adminSeasonalClicksResponse(['ok' => false, 'error' => 'Статистика пока недоступна. Обновите основную часть сайта.'], 503);
    }
    adminSeasonalClicksResponse(array_merge(['ok' => true], n1SeasonalClicksSnapshot()));
} catch (Throwable $exception) {
    adminSeasonalClicksResponse(['ok' => false, 'error' => 'Не удалось прочитать статистику переходов.'], 503);
}
