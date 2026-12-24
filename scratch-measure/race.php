<?php
// One racer: wait for the shared start time, then do what Comb's Index::save does.
require __DIR__.'/../vendor/autoload.php';
[$_, $dir, $start] = $argv;
while (microtime(true) < (float) $start) { usleep(50); }
try { (new Illuminate\Filesystem\Filesystem)->ensureDirectoryExists($dir); echo "ok\n"; }
catch (Throwable $e) { echo 'fail: '.$e->getMessage()."\n"; }
