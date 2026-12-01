---
name: php-modern
description: Convenções para escrever/refatorar código PHP 8.x (classes, tipos, enums, readonly, exceptions). Use ao criar ou alterar código PHP em projetos que requerem PHP >= 8.0. Para PHP 7.x use php-legacy.
---

# PHP 8.x — convenções

Antes de tudo: siga o estilo já existente no projeto (vizinhança do arquivo > esta skill). Não reformate código que você não alterou.

## Tipos e estrutura
- `declare(strict_types=1);` em arquivos novos (só se o projeto já usa).
- Tipar tudo: parâmetros, retornos, propriedades. Use `?T`/union types em vez de docblocks quando possível; docblock só para generics (`@return list<User>`, `array<string,int>`).
- Constructor property promotion + `readonly` para value objects e DTOs.
- `enum` (backed) no lugar de constantes de classe/strings mágicas.
- `match` no lugar de `switch` que retorna valor.
- `final` por padrão em classes novas que não foram feitas para herança.
- Early return; evite `else` após `return`/`throw`.
- Nada de `@` para suprimir erros; nada de `extract()`, `eval`, variáveis variáveis.

## Erros
- Lance exceções específicas (do domínio ou SPL: `InvalidArgumentException`, `DomainException`, `RuntimeException`).
- Não engula exceções; se capturar, faça algo útil ou relance com contexto (`previous:`).

## Segurança
- SQL sempre com bind (PDO prepared / query builder). Nunca concatenar input.
- Escapar saída HTML (`htmlspecialchars` / engine de template).
- Não logar segredos, tokens ou dados pessoais.

## Escopo
- Faça a mudança mínima pedida. Sem renomear/reorganizar além do necessário.
- Se a versão mínima do projeto for 8.0–8.3, não use recursos de versões posteriores (property hooks e visibilidade assimétrica são 8.4; pipe `|>` é 8.5).
