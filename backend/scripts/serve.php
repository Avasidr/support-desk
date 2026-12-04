<?php

use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$port = filter_var($argv[1] ?? 8000, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
if ($port === false || $argc > 2) {
    fwrite(STDERR, "Usage: php scripts/serve.php [port]\n");
    exit(1);
}

$backend = dirname(__DIR__);
$settings = parse_ini_file(dirname($backend).'/docker/php/attachments.ini', false, INI_SCANNER_RAW);
if ($settings === false || ! $settings) {
    throw new RuntimeException('Cannot load the project upload settings.');
}
$command = [PHP_BINARY];
foreach ($settings as $key => $value) {
    $command[] = '-d';
    $command[] = $key.'='.$value;
}
$command[] = '-S';
$command[] = '127.0.0.1:'.$port;
$command[] = $backend.'/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php';
$server = new Process($command, $backend.'/public', timeout: null);
exit($server->run(static fn (string $type, string $output) => fwrite($type === Process::ERR ? STDERR : STDOUT, $output)));
