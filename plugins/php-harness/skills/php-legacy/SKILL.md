---
name: php-legacy
description: Regras para alterar código em projetos PHP 7.x / legados (ex.: composer.json com "php": "^7.4"), incluindo código procedural, includes globais e arquivos ISO-8859-1. Use sempre que o projeto não suportar PHP 8.
---

# PHP legado (7.x)

O PHP do terminal é mais novo que o do projeto. `php -l` local NÃO garante compatibilidade. Escreva para a versão mínima do `composer.json`.

## Proibido em PHP 7.4 (só existe em 8.x)
- `match`, `enum`, `readonly`, `never`, `mixed` como tipo, `static` como tipo de retorno
- Union types (`int|string`), intersection types, `null`/`false`/`true` como tipo isolado
- Constructor property promotion (`public function __construct(private Foo $foo)`)
- Named arguments (`foo(bar: 1)`), nullsafe `?->`, `throw` como expressão
- `str_contains`, `str_starts_with`, `str_ends_with`, `array_is_list`, `get_debug_type` (use `strpos(...) !== false`, `substr(...)`)
- Atributos `#[...]`, first-class callable `strlen(...)`, `new` em inicializadores, `catch (Foo)` sem variável
- Em 7.3 ou menos: também sem arrow functions `fn`, typed properties e `??=`

## Permitido em 7.4
- Typed properties, arrow functions `fn() =>`, `??=`, spread em arrays, tipos escalares e `?T`, `void`, `object`.

## Como mexer em legado
- Mudança mínima e cirúrgica. Não modernize, não reformate e não "melhore" código vizinho.
- Respeite o encoding do arquivo (muitos legados são ISO-8859-1): não converta, não adicione caracteres fora do encoding.
- Respeite `short_open_tag` (`<?` sem `php`) se o arquivo já usa.
- Funções globais podem vir de `include/require` (ex.: `db_query`, `db_utils`): procure a definição com grep antes de assumir que não existe.
- SQL: siga o padrão do arquivo, mas nunca concatene input do usuário sem escape/bind.
- Código novo (classes em `app/`, PSR-4) pode ter tipos 7.4, mas siga o padrão das classes vizinhas.
