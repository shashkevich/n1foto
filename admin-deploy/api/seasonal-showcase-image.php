<?php
declare(strict_types=1);

require dirname(__DIR__) . '/includes/auth.php';
require dirname(__DIR__) . '/includes/seasonal-showcase-storage.php';
require dirname(__DIR__) . '/includes/image-upload.php';
adminRequireLogin();
header('Content-Type: application/json; charset=utf-8');

function adminSeasonalImageResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Метод не поддерживается.'], 405);
}
if (!adminSeasonalCheckCsrf($_POST['csrfToken'] ?? null)) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Сессия редактирования устарела. Обновите страницу.'], 403);
}
$kind = $_POST['kind'] ?? 'card';
if (!is_string($kind) || !in_array($kind, ['card', 'background'], true)) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Неизвестный вид изображения.'], 400);
}
$image = $_FILES['image'] ?? null;
if (!is_array($image) || ($image['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || !is_string($image['tmp_name'] ?? null) || !is_uploaded_file($image['tmp_name'])) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Выберите изображение JPG, PNG или WebP размером до 10 МБ.'], 400);
}
if ((int) ($image['size'] ?? 0) > ADMIN_IMAGE_INPUT_LIMIT) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Размер изображения не должен превышать 10 МБ.'], 400);
}

$directory = adminSiteFilePath('img/seasonal/uploads');
if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Не удалось создать папку для изображений.'], 500);
}
$root = realpath(adminSiteFilePath('img'));
$resolved = realpath($directory);
if ($root === false || $resolved === false
    || strpos(strtolower(str_replace('\\', '/', $resolved)), rtrim(strtolower(str_replace('\\', '/', $root)), '/') . '/') !== 0) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Недоступна папка изображений сезонной витрины.'], 500);
}

try {
    $name = $kind . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(8)) . '.webp';
    adminSaveOptimizedImage($image['tmp_name'], $directory . '/' . $name);
    // Uploading only stages an asset; the config changes on the explicit Save action.
    adminSeasonalImageResponse(['ok' => true, 'path' => 'img/seasonal/uploads/' . $name]);
} catch (RuntimeException $exception) {
    adminSeasonalImageResponse(['ok' => false, 'error' => $exception->getMessage()], $exception->getCode() === 400 ? 400 : 500);
} catch (Throwable $exception) {
    adminSeasonalImageResponse(['ok' => false, 'error' => 'Не удалось обработать изображение.'], 500);
}
