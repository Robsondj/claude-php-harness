---
name: php-testing
description: Como escrever e rodar testes PHPUnit/Pest de forma eficiente (filtrando para economizar tempo e tokens). Use ao criar testes, corrigir testes quebrados ou validar uma mudança em projeto PHP.
---

# Testes em PHP

## Rodar com pouca saída
- Rode só o que importa, nunca a suíte inteira sem necessidade:
  - PHPUnit: `vendor/bin/phpunit --no-progress --filter NomeDoTeste caminho/do/TesteTest.php`
  - Pest: `vendor/bin/pest --compact --filter "descrição" caminho/do/teste.php`
  - Laravel: `php artisan test --compact --filter=...`
- Se a saída de falha for longa, leia só o primeiro erro, corrija e rode de novo.
- Projeto em Docker/Sail? Use o mesmo comando que o README/AGENTS.md indicam (ex.: `./vendor/bin/sail test`).

## Escrever testes
- Siga a pasta, o estilo (PHPUnit vs Pest) e as factories já existentes — leia 1 teste vizinho antes.
- Um comportamento por teste; nome descreve o comportamento (`test_it_rejects_expired_token` / `it('rejects expired token')`).
- Arrange / Act / Assert claros. Sem lógica condicional no teste.
- Teste o comportamento público, não detalhes internos. Mock só nas bordas (HTTP, fila, e-mail, tempo): `Http::fake()`, `Queue::fake()`, `Carbon::setTestNow()`.
- Banco: use `RefreshDatabase`/transações do projeto; nunca rode testes contra banco de produção.
- Para bug: escreva primeiro o teste que falha, depois corrija.
