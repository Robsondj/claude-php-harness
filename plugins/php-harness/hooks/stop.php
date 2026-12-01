<?php

declare(strict_types=1);

/*
 * Stop: para os arquivos PHP editados nesta sessão
 *   1. formata (Pint se o projeto tiver; PHP-CS-Fixer só com PHP_HARNESS_FORMAT=1)
 *   2. lint com a versão MÍNIMA de PHP do projeto via Docker (se a imagem php:X.Y-cli existir)
 *   3. PHPStan (só se o projeto tiver phpstan.neon), reportando apenas erros em linhas alteradas
 * Se houver problemas, devolve ao Claude (exit 2) — no máximo 2 rodadas seguidas.
 *
 * Variáveis: PHP_HARNESS_DISABLE=1, PHP_HARNESS_NO_FORMAT=1, PHP_HARNESS_FORMAT=1 (habilita php-cs-fixer),
 *            PHP_HARNESS_NO_PHPSTAN=1, PHP_HARNESS_MAX_ROUNDS (padrão 2).
 */

require __DIR__ . '/lib.php';

if (ph_disabled()) {
    exit(0);
}

const MAX_LINES = 30;

$in = ph_input();
$session = (string) ($in['session_id'] ?? 'default');
$files = array_values(array_filter(ph_tracked($session), 'is_file'));

if ($files === []) {
    ph_clear($session);
    exit(0);
}

$attemptsFile = ph_state_file($session, 'attempts');
$maxRounds = (int) (getenv('PHP_HARNESS_MAX_ROUNDS') ?: 2);
$attempts = !empty($in['stop_hook_active']) ? (int) @file_get_contents($attemptsFile) : 0;
if ($attempts >= $maxRounds) {
    ph_clear($session);
    exit(0);
}

// Agrupa por projeto
$byRoot = [];
foreach ($files as $f) {
    $root = ph_project_root($f);
    if ($root !== null) {
        $byRoot[$root][] = $f;
    }
}

$problems = [];

foreach ($byRoot as $root => $rootFiles) {
    $rel = array_map(static fn (string $f): string => ltrim(substr($f, strlen($root)), '/'), $rootFiles);
    $args = implode(' ', array_map('escapeshellarg', $rel));

    // 1. Formatação (só arquivos UTF-8, para não estragar legado ISO-8859-1)
    if (!getenv('PHP_HARNESS_NO_FORMAT')) {
        $utf8 = array_values(array_filter($rel, static fn (string $r): bool => mb_check_encoding((string) file_get_contents($root . '/' . $r), 'UTF-8')));
        if ($utf8 !== []) {
            $fmtArgs = implode(' ', array_map('escapeshellarg', $utf8));
            if ($pint = ph_bin($root, 'pint')) {
                ph_run(escapeshellarg($pint) . ' --quiet ' . $fmtArgs, $root, 120);
            } elseif (getenv('PHP_HARNESS_FORMAT') && ($fixer = ph_bin($root, 'php-cs-fixer'))) {
                ph_run(escapeshellarg($fixer) . ' fix --quiet --path-mode=intersection ' . $fmtArgs, $root, 120);
            }
        }
    }

    // 2. Lint com a versão mínima de PHP do projeto (Docker), quando ela é diferente da local
    $min = ph_min_php($root);
    if ($min !== null && $min !== ph_local_php() && ($target = ph_version_target($root, $min)) !== null) {
        $script = 'for f in "$@"; do php -d short_open_tag=On -d display_errors=1 -d log_errors=0 -l "$f" 2>&1 | grep -v "^No syntax errors" ; done; true';
        [, $out] = ph_run($target['cmd'] . ' sh -c ' . escapeshellarg($script) . ' sh ' . $args, $root, 120);
        foreach (array_filter(array_map('trim', explode("\n", $out))) as $line) {
            if (stripos($line, 'Errors parsing') === false) {
                $problems[] = "[PHP {$min}] " . str_replace($target['dir'] . '/', '', $line);
            }
        }
    }

    // 3. PHPStan (só com config do projeto, para não inventar erro em legado sem baseline)
    $cfg = ph_phpstan_config($root);
    $phpstan = ph_bin($root, 'phpstan');
    if ($cfg !== null && $phpstan !== null && !getenv('PHP_HARNESS_NO_PHPSTAN')) {
        $neon = "includes:\n    - " . $cfg . "\n";
        if ($min !== null) {
            [$maj, $minor] = array_map('intval', explode('.', $min));
            $neon .= "parameters:\n    phpVersion: " . ($maj * 10000 + $minor * 100) . "\n";
        }
        $tmpCfg = ph_state_dir() . '/phpstan-' . md5($root) . '.neon';
        file_put_contents($tmpCfg, $neon);

        [, $out, $err] = ph_run(
            escapeshellarg($phpstan) . ' analyse -c ' . escapeshellarg($tmpCfg)
            . ' --error-format=json --no-progress --no-interaction --memory-limit=2G -- ' . $args,
            $root,
            240
        );
        $json = json_decode($out, true);
        if (!is_array($json)) {
            $msg = trim($err !== '' ? $err : $out);
            if ($msg !== '') {
                $problems[] = '[phpstan] falhou ao rodar: ' . mb_substr($msg, 0, 400);
            }
        } else {
            // Dois formatos: o clássico {"files":{path:{"messages":[...]}},"errors":[...]}
            // e o "agent" do PHPStan recente {"error_details":{path:[...]},"errors":<int>}.
            if (is_array($json['errors'] ?? null)) {
                foreach ($json['errors'] as $e) {
                    $problems[] = '[phpstan] ' . (is_string($e) ? $e : json_encode($e));
                }
            }
            $byFile = [];
            foreach (is_array($json['files'] ?? null) ? $json['files'] : [] as $path => $data) {
                $byFile[$path] = $data['messages'] ?? [];
            }
            foreach (is_array($json['error_details'] ?? null) ? $json['error_details'] : [] as $path => $list) {
                $byFile[$path] = is_array($list) ? $list : [];
            }
            foreach ($byFile as $path => $messages) {
                $abs = str_starts_with((string) $path, '/') ? (string) $path : $root . '/' . $path;
                $changed = ph_changed_lines($root, $abs);
                $relPath = ltrim(substr($abs, strlen($root)), '/');
                foreach ($messages as $m) {
                    if (!is_array($m) || !isset($m['message'])) {
                        continue;
                    }
                    $line = $m['line'] ?? null;
                    if ($changed !== null && $line !== null && !isset($changed[$line])) {
                        continue; // erro pré-existente em linha não alterada
                    }
                    $id = isset($m['identifier']) ? " [{$m['identifier']}]" : '';
                    $problems[] = "{$relPath}:" . ($line ?? '?') . " {$m['message']}{$id}";
                }
            }
        }
    }
}

if ($problems === []) {
    ph_clear($session);
    exit(0);
}

file_put_contents($attemptsFile, (string) ($attempts + 1));

$total = count($problems);
$shown = array_slice($problems, 0, MAX_LINES);
fwrite(STDERR, "php-harness encontrou {$total} problema(s) nas linhas que você alterou. Corrija (sem @phpstan-ignore/baseline):\n");
fwrite(STDERR, implode("\n", $shown) . "\n");
if ($total > MAX_LINES) {
    fwrite(STDERR, '... +' . ($total - MAX_LINES) . " omitidos.\n");
}
exit(2);
