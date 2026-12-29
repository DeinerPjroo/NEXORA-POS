<?php

require __DIR__.'/../backend/vendor/autoload.php';
require __DIR__.'/lib/B4Attempt10Fixtures.php';
switch ($argv[1] ?? '') {
    case 'local':case 'cloud':B4Attempt10Fixtures::prepare($argv[1]);
        break;
    case 'verify-local':case 'verify-cloud':B4Attempt10Fixtures::verify(substr($argv[1], 7));
        break;
    case 'verify':B4Attempt10Fixtures::verify();
        break;
    case 'owner':B4Attempt10Fixtures::owner();
        break;
    case 'revoke':B4Attempt10Fixtures::revokePrepared();
        break;
    default:throw new LogicException('Invalid preparation action');
}
echo json_encode(['prepared_action' => $argv[1], 'secrets_printed' => false]).PHP_EOL;
