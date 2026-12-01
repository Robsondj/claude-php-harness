# claude-php-harness

Harness pessoal do Claude Code para **qualquer projeto PHP** da máquina, sem commitar nada nos projetos.

## O que tem

| Peça | Quando age | O que faz |
|---|---|---|
| `SessionStart` hook | início da sessão num diretório com `composer.json` | injeta 3–5 linhas: versão de PHP exigida, framework, ferramentas em `vendor/bin` |
| `PostToolUse` hook | após cada Edit/Write em `.php` | `php -l` rápido (pula se o projeto já tem hook próprio de lint) e registra o arquivo |
| `Stop` hook | fim do turno | nos arquivos editados: Pint (se existir) → `php -l` na versão mínima do projeto via Docker → PHPStan (se houver `phpstan.neon`), **só erros em linhas alteradas**; devolve ao Claude no máx. 2 rodadas |
| Skills | sob demanda | `php-modern`, `php-legacy`, `phpstan-fix`, `php-testing` |
| Agent | sob demanda | `php-reviewer` (Sonnet) para revisar diffs |

Tudo é silencioso quando está OK (economiza tokens).

## Instalação

```bash
claude plugin marketplace add ~/claude-php-harness
claude plugin install php-harness@claude-php-harness --scope user
```

Após editar o plugin: `claude plugin marketplace update claude-php-harness` e reinicie a sessão.

## Validação exata de versão (projetos PHP 7.x etc.)

Quando a versão mínima do `composer.json` difere do PHP local, o Stop roda `php -l` nessa versão, nesta ordem:

1. **Container em execução que monta o projeto** (detectado pelos bind mounts, ex.: `e-cidade-web-1` → `/var/www/html`) e cujo PHP é exatamente a versão mínima. Para forçar um container: `PHP_HARNESS_CONTAINER=nome`.
2. **Imagem local `php:X.Y-cli`** (não baixa sozinho): `docker pull php:7.4-cli`.

Se nenhum existir, essa checagem é pulada (o SessionStart avisa).

## Variáveis de ambiente

- `PHP_HARNESS_DISABLE=1` — desliga tudo
- `PHP_HARNESS_NO_FORMAT=1` — não formata
- `PHP_HARNESS_FORMAT=1` — permite PHP-CS-Fixer quando o projeto não tem Pint (desligado por padrão para não reformatar legado)
- `PHP_HARNESS_NO_PHPSTAN=1` — não roda PHPStan
- `PHP_HARNESS_MAX_ROUNDS=2` — quantas vezes o Stop pode devolver erros seguidos
- `PHP_HARNESS_CONTAINER=nome` — força o container usado para validar a versão de PHP

Podem ir no `env` de `~/.claude/settings.json` ou em `.claude/settings.local.json` de um projeto (não commitado).
