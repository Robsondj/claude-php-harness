<?php

declare(strict_types=1);

/*
 * Funções compartilhadas dos hooks do php-harness.
 * Roda com o PHP local (o do harness), nunca com o PHP do projeto.
 */

function ph_input(): array
{
    $raw = stream_get_contents(STDIN);
    $data = json_decode($raw === false ? '' : $raw, true);

    return is_array($data) ? $data : [];
}

function ph_disabled(): bool
{
    return (bool) getenv('PHP_HARNESS_DISABLE');
}

/** Sobe a partir de $path até achar um composer.json (para no HOME ou na raiz). */
function ph_project_root(string $path): ?string
{
    $dir = is_dir($path) ? $path : dirname($path);
    $home = rtrim((string) getenv('HOME'), '/');

    while ($dir !== '' && $dir !== '/' && $dir !== $home) {
        if (is_file($dir . '/composer.json')) {
            return $dir;
        }
        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }
        $dir = $parent;
    }

    return null;
}

function ph_composer(string $root): array
{
    $data = json_decode((string) @file_get_contents($root . '/composer.json'), true);

    return is_array($data) ? $data : [];
}

function ph_php_constraint(string $root): ?string
{
    $c = ph_composer($root);

    return $c['config']['platform']['php'] ?? $c['require']['php'] ?? null;
}

/** Menor versão "X.Y" aceita pela constraint do projeto (ex.: "^7.4|^8.0" -> "7.4"). */
function ph_min_php(string $root): ?string
{
    $constraint = ph_php_constraint($root);
    if ($constraint === null || !preg_match('/(\d+)(?:\.(\d+))?/', $constraint, $m)) {
        return null;
    }

    return $m[1] . '.' . ($m[2] ?? '0');
}

function ph_local_php(): string
{
    return PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
}

function ph_bin(string $root, string $name): ?string
{
    $bin = $root . '/vendor/bin/' . $name;

    return is_file($bin) ? $bin : null;
}

function ph_phpstan_config(string $root): ?string
{
    foreach (['phpstan.neon', 'phpstan.neon.dist', 'phpstan.dist.neon'] as $f) {
        if (is_file($root . '/' . $f)) {
            return $root . '/' . $f;
        }
    }

    return null;
}

/** O projeto já tem seu próprio hook de php -l (ex.: e-cidade)? Então não duplica. */
function ph_project_has_own_lint(string $root): bool
{
    foreach (['/.claude/settings.json', '/.claude/settings.local.json'] as $f) {
        $content = (string) @file_get_contents($root . $f);
        if (str_contains($content, 'php -l') || str_contains($content, 'php-lint')) {
            return true;
        }
    }

    return false;
}

function ph_state_dir(): string
{
    $dir = sys_get_temp_dir() . '/claude-php-harness';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    return $dir;
}

function ph_state_file(string $session, string $suffix = 'files'): string
{
    return ph_state_dir() . '/' . preg_replace('/[^A-Za-z0-9_-]/', '_', $session) . '.' . $suffix;
}

function ph_track(string $session, string $file): void
{
    $real = realpath($file) ?: $file;
    $list = ph_tracked($session);
    if (!in_array($real, $list, true)) {
        file_put_contents(ph_state_file($session), $real . "\n", FILE_APPEND | LOCK_EX);
    }
}

/** @return list<string> */
function ph_tracked(string $session): array
{
    $content = (string) @file_get_contents(ph_state_file($session));

    return array_values(array_unique(array_filter(explode("\n", $content))));
}

function ph_clear(string $session): void
{
    @unlink(ph_state_file($session));
    @unlink(ph_state_file($session, 'attempts'));
}

/** Executa um comando em $cwd; retorna [exitCode, stdout, stderr]. */
function ph_run(string $cmd, string $cwd, int $timeout = 240): array
{
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $cwd);
    if (!is_resource($proc)) {
        return [127, '', 'falha ao executar: ' . $cmd];
    }
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);
    $out = $err = '';
    $start = time();
    while (true) {
        $out .= (string) stream_get_contents($pipes[1]);
        $err .= (string) stream_get_contents($pipes[2]);
        $status = proc_get_status($proc);
        if (!$status['running']) {
            $out .= (string) stream_get_contents($pipes[1]);
            $err .= (string) stream_get_contents($pipes[2]);
            $code = $status['exitcode'];
            break;
        }
        if (time() - $start > $timeout) {
            proc_terminate($proc);
            $code = 124;
            $err .= "\n(timeout)";
            break;
        }
        usleep(50_000);
    }
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($proc);

    return [$code, $out, $err];
}

/**
 * Onde rodar `php -l` com a versão do projeto, por ordem de preferência:
 *   1. container em execução que monta o projeto (ou PHP_HARNESS_CONTAINER=nome) e tem PHP $min
 *   2. imagem local php:$min-cli (docker run descartável)
 * Retorna ['cmd' => prefixo para "sh -c", 'dir' => raiz do projeto dentro do container, 'label' => texto] ou null.
 */
function ph_version_target(string $root, string $min): ?array
{
    [$code, $ids] = ph_run('docker ps -q', $root, 10);
    if ($code !== 0) {
        return null; // docker ausente ou parado
    }

    $forced = getenv('PHP_HARNESS_CONTAINER') ?: null;
    $candidates = [];
    $ids = trim($ids);
    if ($ids !== '') {
        [, $json] = ph_run('docker inspect ' . implode(' ', array_map('escapeshellarg', preg_split('/\s+/', $ids))), $root, 15);
        foreach (json_decode($json, true) ?: [] as $c) {
            $name = ltrim((string) ($c['Name'] ?? ''), '/');
            if ($forced !== null && $name !== $forced) {
                continue;
            }
            foreach ($c['Mounts'] ?? [] as $m) {
                $src = rtrim((string) ($m['Source'] ?? ''), '/');
                if ($src !== '' && ($root === $src || str_starts_with($root . '/', $src . '/'))) {
                    $candidates[] = [$name, rtrim((string) $m['Destination'], '/') . substr($root, strlen($src))];
                    break;
                }
            }
        }
    }

    foreach ($candidates as [$name, $dir]) {
        [$code, $ver] = ph_run('docker exec ' . escapeshellarg($name) . ' php -r ' . escapeshellarg('echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'), $root, 10);
        if ($code === 0 && trim($ver) === $min) {
            return [
                'cmd' => 'docker exec -w ' . escapeshellarg($dir) . ' ' . escapeshellarg($name),
                'dir' => $dir,
                'label' => "container {$name} (PHP {$min})",
            ];
        }
    }

    $image = "php:{$min}-cli";
    [$code] = ph_run('docker image inspect ' . escapeshellarg($image) . ' >/dev/null 2>&1', $root, 10);
    if ($code === 0) {
        return [
            'cmd' => 'docker run --rm -v ' . escapeshellarg($root . ':/app:ro') . ' -w /app ' . escapeshellarg($image),
            'dir' => '/app',
            'label' => "imagem {$image}",
        ];
    }

    return null;
}

/**
 * Linhas alteradas de $file em relação ao HEAD.
 * Retorna null quando "o arquivo inteiro conta" (sem git, sem HEAD, arquivo novo/não rastreado).
 *
 * @return array<int,true>|null
 */
function ph_changed_lines(string $root, string $file): ?array
{
    [$code] = ph_run('git rev-parse --verify -q HEAD', $root, 10);
    if ($code !== 0) {
        return null;
    }
    [$code] = ph_run('git ls-files --error-unmatch ' . escapeshellarg($file), $root, 10);
    if ($code !== 0) {
        return null;
    }
    [, $diff] = ph_run('git diff -U0 HEAD -- ' . escapeshellarg($file), $root, 20);
    $lines = [];
    foreach (explode("\n", $diff) as $l) {
        if (preg_match('/^@@ -\S+ \+(\d+)(?:,(\d+))? @@/', $l, $m)) {
            $start = (int) $m[1];
            $count = isset($m[2]) ? (int) $m[2] : 1;
            for ($i = 0; $i < $count; $i++) {
                $lines[$start + $i] = true;
            }
        }
    }

    return $lines;
}
