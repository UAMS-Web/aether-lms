<?php
// Wrap Laravel's non-forced mkdir() so a failure records its whole stack before it is rethrown.
$file = $argv[1];
$source = str_replace("\r\n", "\n", (string) file_get_contents($file));
$old = "        return mkdir(\$path, \$mode, \$recursive);\n    }";
$new = "        try { return mkdir(\$path, \$mode, \$recursive); } catch (\\Throwable \$e) { file_put_contents(sys_get_temp_dir().'/mkdir-trace.txt', \$path.\"\\n\".\$e->getMessage().\"\\n\".\$e->getTraceAsString().\"\\n\\n\", FILE_APPEND); throw \$e; }\n    }";
if (substr_count($source, $old) !== 1) { fwrite(STDERR, "anchor not found once\n"); exit(3); }
file_put_contents($file, str_replace($old, $new, $source));
echo "patched\n";
