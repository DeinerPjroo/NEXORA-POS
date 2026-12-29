<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/B4Attempt10Fixtures.php';
require __DIR__.'/lib/B4MigrationPreparation.php';
$cases = 0;
$check = static function ($value) use (&$cases) {
    if (! $value) {
        throw new RuntimeException('Directed contract assertion');
    } $cases++;
};
$names = array_map(static fn () => B4Attempt10Fixtures::identifiers(), range(1, 16));
$check(count(array_unique(array_column($names, 'user'))) === 16 && count(array_unique(array_column($names, 'database'))) === 16);
foreach ($names as $n) {
    if (! preg_match('/\Anx_eval_[a-f0-9]{16}\z/', $n['user']) || ! preg_match('/\Anexora_test_[a-f0-9]{16}\z/', $n['database'])) {
        throw new RuntimeException('Generator contract');
    }
}
$cases++;
$exists = false;
$calls = 0;
$events = [];
$unit = static function ($name, $operation) use (&$events) {
    $events[] = 'admission:'.$name;
    $operation();
    $events[] = 'measurement';
    $events[] = 'authenticated_ack';
};
$install = static function () use (&$exists, &$calls, &$events) {
    $events[] = 'install';
    $exists = true;
    $calls++;

    return 0;
};
B4MigrationPreparation::repository(static fn () => $GLOBALS['exists'], $unit, $install);
$check($calls === 1 && $events === ['admission:repository:install', 'install', 'measurement', 'authenticated_ack']);
try {
    B4MigrationPreparation::repository(static fn () => true, $unit, $install);
    throw new LogicException('Accepted duplicate');
} catch (RuntimeException $e) {
    $check($calls === 1);
}
$primary = new RuntimeException('primary');
try {
    B4MigrationPreparation::repository(static fn () => false, static function () use ($primary) {
        throw $primary;
    }, $install);
    throw new LogicException('Accepted stop');
} catch (RuntimeException $e) {
    $check($e === $primary && $calls === 1);
}
try {
    B4MigrationPreparation::repository(static fn () => false, $unit, static fn () => 1);
    throw new LogicException('Accepted failed install');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'Repository installation failed');
}
try {
    B4MigrationPreparation::repository(static fn () => false, $unit, static fn () => 0);
    throw new LogicException('Accepted missing repository');
} catch (RuntimeException $e) {
    $check($e->getMessage() === 'Repository installation not confirmed');
}
try {
    B4MigrationPreparation::repository(static fn () => false, $unit, static function () use ($primary) {
        throw $primary;
    });
    throw new LogicException('Accepted SQL failure');
} catch (RuntimeException $e) {
    $check($e === $primary);
}
echo json_encode(['passed' => true, 'cases' => $cases, 'sql_fixtures' => 0, 'names' => $names], JSON_THROW_ON_ERROR);
