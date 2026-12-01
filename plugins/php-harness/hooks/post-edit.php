<?php

declare(strict_types=1);

/*
 * PostToolUse (Edit|Write|MultiEdit): registra o arquivo editado para o Stop
 * e roda um `php -l` rápido. Silencioso quando está tudo OK.
 */

require __DIR__ . '/lib.php';

if (ph_disabled()) {
    exit(0);
}

$in = ph_input();
$file = (string) ($in['tool_input']['file_path'] ?? '');

if (!str_ends_with($file, '.php') || !is_file($file)) {
    exit(0);
}

$root = ph_project_root($file);
if ($root === null) {
    exit(0);
}

ph_track((string) ($in['session_id'] ?? 'default'), $file);

if (ph_project_has_own_lint($root)) {
    exit(0);
}

// Lint com o PHP local. Para projetos com PHP mais antigo, o Stop valida com a versão exata via Docker.
[$code, $out, $err] = ph_run(
    escapeshellarg(PHP_BINARY) . ' -d short_open_tag=On -d display_errors=1 -d log_errors=0 -l ' . escapeshellarg($file),
    $root,
    10
);

if ($code !== 0) {
    fwrite(STDERR, "Erro de sintaxe PHP em {$file}:\n" . trim($out . "\n" . $err) . "\n");
    exit(2);
}

exit(0);
