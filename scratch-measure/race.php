<?php
// One racer: wait for the shared start time, then do what Comb's Index::save does.
require __DIR__.'/../vendor/autoload.php';
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool { throw new ErrorException($msg, 0, $no, $file, $line); });
[$_, $dir, $start] = $argv;
while (microtime(true) < (float) $start) { usleep(50); }
try { (new Illuminate\Filesystem\Filesystem)->ensureDirectoryExists($dir); echo "ok\n"; }
catch (Throwable $e) { echo 'fail: '.$e->getMessage()."\n"; }
