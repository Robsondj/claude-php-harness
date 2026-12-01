<?php

declare(strict_types=1);

/*
 * SessionStart: injeta um resumo curto do projeto PHP (versão, framework, ferramentas)
 * para o Claude não gastar tokens lendo composer.json/lock para descobrir isso.
 */

require __DIR__ . '/lib.php';

if (ph_disabled()) {
    exit(0);
}

$in = ph_input();
$cwd = (string) ($in['cwd'] ?? getcwd());
$root = is_file($cwd . '/composer.json') ? $cwd : ph_project_root($cwd);
if ($root === null) {
    exit(0);
}

$composer = ph_composer($root);
$constraint = ph_php_constraint($root) ?? '?';
$min = ph_min_php($root);

// Versões instaladas dos frameworks principais (composer.lock)
$lock = json_decode((string) @file_get_contents($root . '/composer.lock'), true);
$installed = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $p) {
    $installed[$p['name']] = ltrim((string) $p['version'], 'v');
}
$frameworks = [];
foreach (['laravel/framework' => 'Laravel', 'symfony/framework-bundle' => 'Symfony', 'illuminate/database' => 'Eloquent', 'livewire/livewire' => 'Livewire', 'inertiajs/inertia-laravel' => 'Inertia', 'pestphp/pest' => 'Pest', 'phpunit/phpunit' => 'PHPUnit'] as $pkg => $label) {
    if (isset($installed[$pkg])) {
        $frameworks[] = "{$label} {$installed[$pkg]}";
    }
}

$tools = [];
foreach (['phpstan', 'pint', 'php-cs-fixer', 'rector', 'phpunit', 'pest'] as $t) {
    if (ph_bin($root, $t)) {
        $tools[] = $t === 'phpstan' ? 'phpstan' . (ph_phpstan_config($root) ? '' : ' (sem config: não roda no Stop)') : $t;
    }
}

$lines = [];
$lines[] = "[php-harness] Projeto PHP em {$root}: requer php {$constraint} (PHP local do terminal: " . ph_local_php() . ').';
if ($frameworks !== []) {
    $lines[] = 'Stack: ' . implode(', ', $frameworks) . '.';
}
if ($tools !== []) {
    $lines[] = 'Ferramentas (vendor/bin): ' . implode(', ', $tools) . '.';
}
if ($min !== null && version_compare($min, '8.0', '<')) {
    $lines[] = "ATENÇÃO: código precisa rodar em PHP {$min} — use a skill php-legacy (nada de sintaxe PHP 8+).";
}
if ($min !== null && $min !== ph_local_php()) {
    $target = ph_version_target($root, $min);
    if ($target !== null) {
        $lines[] = "Validação de sintaxe PHP {$min} no fim do turno via {$target['label']}. Para rodar PHP/testes na versão certa use: {$target['cmd']} <comando>.";
    } else {
        $lines[] = "Validação PHP {$min} indisponível (nenhum container do projeto rodando nem imagem php:{$min}-cli).";
    }
}
$lines[] = 'Hooks: php -l após editar; no fim do turno format + checagens nos arquivos editados (só linhas alteradas).';

echo implode("\n", $lines) . "\n";
exit(0);
