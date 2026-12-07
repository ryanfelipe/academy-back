# academy-back — convenções

A API da área do aluno do Academy (Laravel 13, PHP 8.4). Quem chama é o
`academy-front` (React). Nasceu em 2026-11-26; a passagem e as decisões do Ryan
estão em `../docs/academy-aluno-back.md`, e as regras do Academy em
`../docs/academy.md`. Leia o `CLAUDE.md` da raiz do mono-repo.

**O padrão de código é o da skill `laravel-standards`**: Rota → Controller → um
método de um service → Resource com nome, consultas por `Model::query()`,
contrato de erro `{code, message}` e testes de arquitetura. Aqui fica só o que é
deste projeto.

## O banco é o de todos, e as tabelas são do sistemb-back

- O academy-back usa o banco compartilhado (`new_commerce`), o mesmo do
  sistemb-back e do store-back. **Não tem migration** (o teste de arquitetura
  trava): as tabelas `academy_*` e a `users` nascem nas migrations do
  sistemb-back. Coluna nova se pede lá, em "Pedidos ao admin" na passagem.
- **Nunca rodar `migrate`, `db:seed` nem nada que crie tabela** daqui.
- Os models daqui são só os que a área do aluno usa; os do sistemb-back
  (`app/Models/Academy/`) são a referência das colunas.

## Login

- **Sessão do Laravel por cookie, sem Sanctum**, como os painéis do sistemb-back
  (Ryan, 2026-11-26). As rotas ficam no grupo `web` (cookie, sessão e CSRF),
  prefixo `/api`, e as que pedem login usam `auth` + `auth.session` (a sessão
  cai quando a senha da conta muda, aqui ou na loja).
- O cookie é `academy_session`, preso ao endereço do front (`SESSION_DOMAIN`
  vazio): a API fica no `/api` do próprio front (Ryan, 2026-12-05; no dev, o proxy
  do Vite do academy-front; em produção, o nginx). 30 dias sem uso. Não há rota para pegar o CSRF: o
  `XSRF-TOKEN` vem em toda resposta.
- **A conta é a da loja**, mas só entra quem tem matrícula `active` (no prazo
  ou vencida). A senha vai em minúsculas, como na loja (`CustomerPassword`), só
  bcrypt.

## Fila

- **E-mails:** quem manda é o sistemb-back. O academy-back põe a mensagem na
  fila `emails` da conexão `database` (tabela `jobs` compartilhada) pelo nome
  do handler de lá (`Support/Sistemb/SistembEmails`). Contexto novo de e-mail é
  pedido ao admin.
- **Job deste projeto vai numa fila com nome próprio**, nunca `default` nem
  `emails`: a tabela `jobs` é a mesma, e o worker do sistemb-back pegaria (e
  falharia, a classe não existe lá).

## Testes

- Pest, SQLite na memória, sem migrations. Cada arquivo monta as tabelas com
  os helpers de `tests/Support/schema.php`, que copiam as colunas reais do
  banco: coluna nova no sistemb-back entra lá também.
- Nos testes o CSRF não é conferido, e a app não reinicia entre as requisições
  do mesmo teste: se a sessão acabou, quem responde é o `assertGuest('web')`.
- Nunca serviço externo de verdade nos testes (R2, VdoCipher, Vimeo): o
  `phpunit.xml` zera as chaves e o teste simula.
- Prove que o teste pega o erro: tire a regra, veja falhar, devolva.

## Comandos

```
php artisan serve --host=127.0.0.1 --port=8002   # o front chama em http://academy.e-bordados.test:5179/api
vendor/bin/pest
vendor/bin/pint --dirty --format agent           # depois de editar PHP
```

No dev, o `/etc/hosts` precisa de `127.0.0.1 academy.e-bordados.test`.

## Deploy (2026-12-07)

- **GitHub:** `ryanfelipe/academy-back`. O trabalho fica no `main`; o push no `dev`
  publica no staging (`dev-academy.e-bordados.net/api`, app `academy-back` do
  Dokploy). Para publicar o que está no `main`: `git push origin main:dev`.
- **Imagem:** `Dockerfile` na receita do sistemb-back (serversideup/php 8.4,
  porta 8080), **com `AUTORUN_LARAVEL_MIGRATION=false`**: daqui nunca se migra.
- **Sem worker:** o academy-back só põe e-mail na fila `emails`, que o worker do
  sistemb-back atende. Job próprio, quando houver, pede um worker para a fila dele.

## Fora

- **Laravel Boost:** não instalar (o esqueleto do Laravel pede; não é do padrão).
- **Documentação da API:** fica para o fim, numa parte própria (Ryan,
  2026-11-26), como foi no sistemb-back.
