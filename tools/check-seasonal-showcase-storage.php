<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** Isolated regression checks: never publish or save a draft in the actual site. */
require dirname(__DIR__) . '/admin-deploy/includes/seasonal-showcase-storage.php';

$realPublishedBytes = file_get_contents(adminSeasonalConfigPath());
$realPublishedHash = hash('sha256', $realPublishedBytes);
$realDraftPath = adminSeasonalStoragePaths()['draft'];
$realDraftHash = is_file($realDraftPath) ? hash_file('sha256', $realDraftPath) : null;
$fixtureDirectory = __DIR__ . '/.seasonal-storage-test-' . bin2hex(random_bytes(8));
if (!mkdir($fixtureDirectory, 0700)) throw new RuntimeException('Cannot create isolated fixture.');
$paths = [
    'published' => $fixtureDirectory . '/published.json',
    'draft' => $fixtureDirectory . '/draft.php',
    'lock' => $fixtureDirectory . '/storage.lock',
];
$checks = 0;
$failure = null;
$assert = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('FAIL ' . $label);
    $checks++;
    echo 'PASS ' . $label . PHP_EOL;
};
$throws = static function (callable $callback, int $status, string $label) use ($assert): void {
    try { $callback(); } catch (RuntimeException $exception) {
        $assert($exception->getCode() === $status, $label);
        return;
    }
    $assert(false, $label);
};
$sameTypography = static function (array $left, array $right): bool {
    ksort($left);
    ksort($right);
    return $left === $right;
};
$token = bin2hex(random_bytes(32));
$_SESSION = ['seasonal_csrf' => $token];
$payload = static function (string $action, array $config, array $state) use ($token): array {
    return ['action' => $action, 'config' => $config, 'revision' => $state['revision'], 'publishedRevision' => $state['publishedRevision'], 'csrfToken' => $token];
};

try {
    $baseConfig = json_decode($realPublishedBytes, true);
    $baseConfig['fixtureExtension'] = ['preserve' => true];
    $baseConfig['cards'][0]['fixtureCardField'] = 'preserve';
    $baseConfig['cards'][0]['priceFrom'] = '731 ₽';
    $baseConfig['typography'] = is_array($baseConfig['typography'] ?? null) ? $baseConfig['typography'] : [];
    $baseConfig['typography']['fixtureFontExtension'] = ['preserve' => true];
    $fontRanges = ['title' => [18, 96], 'eyebrow' => [8, 32], 'subtitle' => [10, 40], 'marketing' => [10, 40], 'timerHeading' => [8, 32], 'timerLabels' => [8, 24]];
    $fontLegacy = $baseConfig; unset($fontLegacy['typography']);
    $fontDefaults = adminSeasonalValidate($fontLegacy);
    $assert(!$fontDefaults['errors'] && $fontDefaults['config']['typography'] === array_fill_keys(array_keys($fontRanges), null), 'legacy typography defaults to Auto for all six texts');
    $customTypography = ['title' => 56, 'eyebrow' => null, 'subtitle' => 18, 'marketing' => 16, 'timerHeading' => 14, 'timerLabels' => 11, 'fixtureFontExtension' => ['preserve' => true]];
    $fontSaved = $baseConfig; $fontSaved['typography'] = $customTypography;
    $fontRetained = adminSeasonalValidate($fontLegacy, $fontSaved);
    $assert(!$fontRetained['errors'] && $sameTypography($fontRetained['config']['typography'], $customTypography), 'legacy payload preserves saved font sizes and unknown typography extensions');
    $fontPartial = $fontLegacy; $fontPartial['typography'] = ['title' => null];
    $fontReset = adminSeasonalValidate($fontPartial, $fontSaved);
    $expectedReset = $customTypography; $expectedReset['title'] = null;
    $assert(!$fontReset['errors'] && $sameTypography($fontReset['config']['typography'], $expectedReset), 'explicit Auto resets only that font size and omitted fields retain saved values');
    foreach ($fontRanges as $name => $range) {
        $fontMin = $fontLegacy; $fontMin['typography'] = [$name => $range[0]];
        $fontMax = $fontLegacy; $fontMax['typography'] = [$name => $range[1]];
        $assert(!adminSeasonalValidate($fontMin)['errors'] && !adminSeasonalValidate($fontMax)['errors'], 'font size boundaries accepted: ' . $name);
        $fontLow = $fontLegacy; $fontLow['typography'] = [$name => $range[0] - 1];
        $fontHigh = $fontLegacy; $fontHigh['typography'] = [$name => $range[1] + 1];
        $assert(isset(adminSeasonalValidate($fontLow)['errors']['typography.' . $name]) && isset(adminSeasonalValidate($fontHigh)['errors']['typography.' . $name]), 'font sizes outside range rejected: ' . $name);
    }
    foreach ([true, 24.5, '24', '', []] as $index => $invalid) {
        $fontBad = $fontLegacy; $fontBad['typography'] = ['title' => $invalid];
        $assert(isset(adminSeasonalValidate($fontBad)['errors']['typography.title']), 'noninteger font size rejected: ' . $index);
    }
    foreach ([null, 'large', 12, ['invalid-list']] as $index => $invalid) {
        $fontBad = $fontLegacy; $fontBad['typography'] = $invalid;
        $assert(isset(adminSeasonalValidate($fontBad)['errors']['typography']), 'malformed typography object rejected: ' . $index);
    }
    $emptyCards = $baseConfig; $emptyCards['cards'] = [];
    $assert(!adminSeasonalValidate($emptyCards)['errors'], 'empty cards list remains valid');
    foreach ([
        [1 => $baseConfig['cards'][0]],
        [0 => $baseConfig['cards'][0], 'custom' => $baseConfig['cards'][0]],
        [1 => $baseConfig['cards'][0], 0 => $baseConfig['cards'][0]],
        ['first' => $baseConfig['cards'][0]],
    ] as $index => $invalid) {
        $badCards = $baseConfig; $badCards['cards'] = $invalid;
        $assert(isset(adminSeasonalValidate($badCards)['errors']['cards']), 'sparse or mixed card keys rejected: ' . $index);
    }
    $originalBytes = adminSeasonalEncode($baseConfig);
    file_put_contents($paths['published'], $originalBytes);
    $initial = adminSeasonalEditorRead($paths);
    $assert(!$initial['hasDraft'] && !$initial['hasUnpublishedChanges'], 'initial editable state is published');
    $assert($initial['revision'] === hash('sha256', $originalBytes) && $initial['publishedRevision'] === $initial['currentPublishedRevision'], 'initial revisions refer to published bytes');

    $missingAction = $payload('save-draft', $baseConfig, $initial); unset($missingAction['action']);
    $throws(static fn() => adminSeasonalHandleEdit($missingAction, $paths), 400, 'missing action never implies publication');
    $unknownAction = $payload('save', $baseConfig, $initial);
    $throws(static fn() => adminSeasonalHandleEdit($unknownAction, $paths), 400, 'unknown action rejected');
    $invalidCsrf = $payload('publish', $baseConfig, $initial); $invalidCsrf['csrfToken'] = 'invalid';
    $throws(static fn() => adminSeasonalHandleEdit($invalidCsrf, $paths), 403, 'invalid CSRF rejected before write');
    $assert(file_get_contents($paths['published']) === $originalBytes && !is_file($paths['draft']), 'rejected requests change neither public nor draft');

    $draftConfig = $baseConfig; $draftConfig['title'] = 'Изолированный тест черновика'; $draftConfig['typography'] = $customTypography;
    $draft = adminSeasonalHandleEdit($payload('save-draft', $draftConfig, $initial), $paths);
    $assert(file_get_contents($paths['published']) === $originalBytes, 'saving draft leaves published bytes identical');
    $assert(adminSeasonalRead($paths)['config'] === $baseConfig, 'public reader never returns draft');
    $assert($draft['hasDraft'] && $draft['hasUnpublishedChanges'] && $draft['config']['title'] === $draftConfig['title'], 'editor reads saved private draft');
    $assert($draft['publishedRevision'] === $initial['publishedRevision'] && is_string($draft['draftSavedAt']), 'draft stores publication base and timestamp');
    $assert($sameTypography($draft['config']['typography'], $customTypography), 'font sizes and Auto are persisted only in private draft');
    $legacyDraftConfig = $draft['config']; unset($legacyDraftConfig['typography']);
    $draft = adminSeasonalHandleEdit($payload('save-draft', $legacyDraftConfig, $draft), $paths);
    $assert($sameTypography($draft['config']['typography'], $customTypography) && file_get_contents($paths['published']) === $originalBytes, 'legacy draft save preserves font sizes without publishing');
    $assert(strpos(file_get_contents($paths['draft']), ADMIN_SEASONAL_DRAFT_GUARD) === 0, 'private draft starts with PHP exit guard');
    $process = proc_open([PHP_BINARY, $paths['draft']], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) throw new RuntimeException('Cannot execute draft guard check.');
    fclose($pipes[0]); $output = stream_get_contents($pipes[1]); fclose($pipes[1]); $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
    $assert(proc_close($process) === 0 && $output === '' && $errors === '', 'executing guarded draft cannot disclose JSON');
    $draftBytes = file_get_contents($paths['draft']);
    $throws(static fn() => adminSeasonalHandleEdit($payload('save-draft', $baseConfig, $initial), $paths), 409, 'stale editable revision rejected');
    $badConfig = $draft['config']; $badConfig['theme']['controls'] = 'red';
    $throws(static fn() => adminSeasonalHandleEdit($payload('save-draft', $badConfig, $draft), $paths), 400, 'invalid draft config rejected');
    $assert(file_get_contents($paths['draft']) === $draftBytes && file_get_contents($paths['published']) === $originalBytes, 'conflict and validation errors preserve both files');
    $assert($draft['config']['fixtureExtension'] === $baseConfig['fixtureExtension'] && $draft['config']['cards'][0]['fixtureCardField'] === 'preserve' && $draft['config']['cards'][0]['priceFrom'] === '731 ₽', 'unknown extension fields and existing prices survive validation');

    $externalConfig = $baseConfig; $externalConfig['title'] = 'Внешняя публикация в тестовой копии';
    $externalBytes = adminSeasonalEncode($externalConfig); file_put_contents($paths['published'], $externalBytes);
    $afterExternal = adminSeasonalEditorRead($paths);
    $assert($afterExternal['publishedRevision'] === $initial['publishedRevision'] && $afterExternal['currentPublishedRevision'] !== $afterExternal['publishedRevision'], 'external publication does not silently rebase draft');
    $continuedConfig = $afterExternal['config']; $continuedConfig['subtitle'] = 'Сохранённое продолжение черновика';
    $continued = adminSeasonalHandleEdit($payload('save-draft', $continuedConfig, $afterExternal), $paths);
    $assert($continued['publishedRevision'] === $initial['publishedRevision'] && file_get_contents($paths['published']) === $externalBytes, 'later draft saves retain stale base without changing publication');
    $throws(static fn() => adminSeasonalHandleEdit($payload('publish', $continued['config'], $continued), $paths), 409, 'publication refuses changed published base');
    $assert(file_get_contents($paths['published']) === $externalBytes, 'published-base conflict preserves external publication');
    $throws(static fn() => adminSeasonalHandleEdit($payload('discard-draft', $continued['config'], $initial), $paths), 409, 'stale discard cannot remove newer draft');
    $discarded = adminSeasonalHandleEdit($payload('discard-draft', $continued['config'], $continued), $paths);
    $assert(!$discarded['hasDraft'] && $discarded['config'] === $externalConfig && $discarded['publishedRevision'] === hash('sha256', $externalBytes), 'explicit discard recovers current published data and base');
    $assert(file_get_contents($paths['published']) === $externalBytes, 'discard never writes public file');

    $unsaved = $discarded['config']; $unsaved['title'] = 'Публикация текущей формы в изолированной копии'; $unsaved['typography'] = $customTypography;
    $published = adminSeasonalHandleEdit($payload('publish', $unsaved, $discarded), $paths);
    $assert(adminSeasonalRead($paths)['config']['title'] === $unsaved['title'], 'explicit publication accepts current unsaved valid form');
    $assert($sameTypography(adminSeasonalRead($paths)['config']['typography'], $customTypography), 'font sizes enter public config only on explicit publication');
    $assert(!$published['hasDraft'] && !$published['hasUnpublishedChanges'] && $published['publishedRevision'] === $published['currentPublishedRevision'], 'publication consumes draft and adopts new revisions');
    $publishedBytes = file_get_contents($paths['published']);
    $throws(static fn() => adminSeasonalHandleEdit($payload('publish', $unsaved, $discarded), $paths), 409, 'stale publication request rejected');
    $nextConfig = $published['config']; $nextConfig['subtitle'] = 'Следующий черновик'; $nextConfig['typography']['title'] = null;
    $nextDraft = adminSeasonalHandleEdit($payload('save-draft', $nextConfig, $published), $paths);
    $assert(file_get_contents($paths['published']) === $publishedBytes, 'new draft after publication remains private');
    $nextPublished = adminSeasonalHandleEdit($payload('publish', $nextDraft['config'], $nextDraft), $paths);
    $assert(adminSeasonalRead($paths)['config']['subtitle'] === $nextConfig['subtitle'] && !$nextPublished['hasDraft'], 'explicit draft publication updates public and consumes private draft');
    $assert($sameTypography(adminSeasonalRead($paths)['config']['typography'], $nextConfig['typography']), 'explicit Auto reset survives draft publication');

    $currentPublic = adminSeasonalRead($paths);
    $journal = ['config' => $currentPublic['config'], 'publishedRevision' => $initial['publishedRevision'], 'savedAt' => gmdate('c'), 'publicationRevision' => $currentPublic['revision']];
    file_put_contents($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($journal));
    $assert(!adminSeasonalEditorRead($paths)['hasDraft'], 'completed publication journal cannot resurrect stale draft');
    $journal['synced'] = true;
    file_put_contents($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($journal));
    $externalConfig['subtitle'] = 'Более позднее внешнее изменение'; file_put_contents($paths['published'], adminSeasonalEncode($externalConfig));
    $synced = adminSeasonalEditorRead($paths);
    $assert(!$synced['hasDraft'] && $synced['config'] === $externalConfig, 'synchronized cleanup fallback stays consumed after external edits');
    $pendingConfig = $externalConfig; $pendingConfig['title'] = 'Подготовленная, но не завершённая публикация';
    $pending = ['config' => $pendingConfig, 'publishedRevision' => $synced['publishedRevision'], 'savedAt' => gmdate('c'), 'publicationRevision' => hash('sha256', adminSeasonalEncode($pendingConfig))];
    file_put_contents($paths['draft'], ADMIN_SEASONAL_DRAFT_GUARD . adminSeasonalEncode($pending));
    $assert(adminSeasonalEditorRead($paths)['hasDraft'] && adminSeasonalRead($paths)['config'] === $externalConfig, 'interrupted publication preserves edits privately');
    $assert(hash_file('sha256', adminSeasonalConfigPath()) === $realPublishedHash, 'real site published JSON remains byte-for-byte unchanged');
    $assert((is_file($realDraftPath) ? hash_file('sha256', $realDraftPath) : null) === $realDraftHash, 'real site private draft remains unchanged');
} catch (Throwable $exception) {
    $failure = $exception;
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
} finally {
    foreach ($paths as $path) if (is_file($path)) unlink($path);
    if (!rmdir($fixtureDirectory)) {
        $failure = $failure ?? new RuntimeException('Fixture cleanup failed.');
        fwrite(STDERR, 'Fixture cleanup failed.' . PHP_EOL);
    }
}
echo $checks . ' isolated checks passed; fixture removed.' . PHP_EOL;
exit($failure ? 1 : 0);
