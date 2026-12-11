<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/auth.php';
require dirname(__DIR__) . '/includes/seasonal-showcase-storage.php';
adminRequireLogin();
header('Content-Type: application/json; charset=utf-8');

function adminSeasonalResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    adminSeasonalResponse(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}

try {
    if ($method === 'GET') {
        $state = adminSeasonalEditorRead();
    } else {
        $body = file_get_contents('php://input', false, null, 0, 524289);
        if ($body === false || strlen($body) > 524288) {
            adminSeasonalResponse(['ok' => false, 'error' => 'Слишком большой объём настроек.'], 413);
        }
        $payload = json_decode($body, true);
        if (!is_array($payload) || json_last_error() !== JSON_ERROR_NONE) {
            adminSeasonalResponse(['ok' => false, 'error' => 'Передан некорректный JSON.'], 400);
        }
        $state = adminSeasonalHandleEdit($payload);
    }
    adminSeasonalResponse(array_merge(['ok' => true], $state, [
        'csrfToken' => adminSeasonalCsrfToken(),
        'pages' => adminSeasonalPageOptions(),
        'publicSiteUrl' => adminPublicSiteUrl('/'),
    ]));
} catch (AdminSeasonalValidationException $exception) {
    adminSeasonalResponse(['ok' => false, 'error' => $exception->getMessage(), 'errors' => $exception->errors], 400);
} catch (RuntimeException $exception) {
    $status = in_array($exception->getCode(), [400, 403, 409], true) ? $exception->getCode() : 500;
    adminSeasonalResponse(['ok' => false, 'error' => $exception->getMessage()], $status);
} catch (Throwable $exception) {
    adminSeasonalResponse(['ok' => false, 'error' => 'Не удалось обработать настройки сезонной витрины.'], 500);
}
