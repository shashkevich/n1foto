<?php
declare(strict_types=1);

require __DIR__ . '/includes/auth.php';
adminRequireLogin();
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/seasonal-showcase-editor.php';

adminRenderShellStart('Сезонная витрина', 'seasonal-showcase');
adminRenderSeasonalShowcaseEditor(['id' => 'seasonal-showcase']);
adminRenderShellEnd();
