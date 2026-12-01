---
name: phpstan-fix
description: Como corrigir erros do PHPStan/Larastan (inclusive os reportados pelo hook php-harness no fim do turno) sem mascará-los. Use quando aparecerem erros do phpstan ou quando pedirem para "passar no phpstan".
---

# Corrigindo erros do PHPStan

## Regras
- Corrija a causa. NÃO use `@phpstan-ignore`, `@var` mentiroso, `assert()` sem motivo, cast forçado, nem adicionar ao baseline/ignoreErrors — a não ser que o usuário peça.
- Só corrija erros nas linhas que você alterou ou que sua mudança causou. Erros pré-existentes: mencione, não conserte sem pedir.
- Rode apenas nos arquivos afetados (rápido e com pouca saída):
  `vendor/bin/phpstan analyse --no-progress --error-format=raw -- caminho/Arquivo.php`

## Correções típicas (pelo identifier)
- `argument.type` / `return.type`: ajuste o tipo real ou trate o caso `null` (early return / exceção). Não alargue o tipo só para calar.
- `property.notFound` / `method.notFound` em Model Eloquent: adicione `@property`/`@method` no docblock do model ou use o relacionamento/escopo correto.
- `missingType.iterableValue`: tipe o array no docblock (`@param array<string, int> $x`, `list<Foo>`).
- `offsetAccess.notFound`: verifique a chave (`isset`/`??`) ou use um DTO tipado.
- `nullsafe`/`null` possível: trate o null explicitamente em vez de `!`.
- `function.notFound` em legado: a função vem de um include; confirme e configure `scanFiles`/`bootstrapFiles` só se o usuário quiser.
- Erros de versão ("... is supported only on PHP 8.x"): reescreva sem o recurso (ver skill php-legacy).
