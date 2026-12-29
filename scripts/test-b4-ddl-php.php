<?php

// Protocol interoperability only: synthetic filesystem channel, never PDO.
require __DIR__.'/lib/B4DdlClient.php';
$input = json_decode(file_get_contents($argv[1]), true, 32, JSON_THROW_ON_ERROR);
$class = new ReflectionClass(B4DdlClient::class);
$client = $class->newInstanceWithoutConstructor();
foreach (['context' => $input['context'], 'descriptor' => $input['cfg'], 'directory' => $input['dir']] as $name => $value) {
    $class->getProperty($name)->setValue($client, $value);
}
$exchange = $class->getMethod('exchange');
$exchange->invoke($client, 'hello', [], 'hello');
$exchange->invoke($client, 'before', ['unit' => 'unit', 'source_sha256' => str_repeat('a', 64)], 'permit');
file_put_contents($input['data'].'/php.bin', str_repeat('x', 9000));
$exchange->invoke($client, 'after', ['unit' => 'unit', 'success' => true], 'checkpoint');
$exchange->invoke($client, 'finished', [], 'finished');
echo json_encode(['protocol_passed' => true, 'sql_used' => false]);
