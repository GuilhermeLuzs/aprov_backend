# APROV — API

A APROV é uma plataforma de avaliação de produtos e serviços com gamificação.
Este repositório é a API, em Laravel 12, que atende o aplicativo do cliente
(`aprov_mobile`) e o web das empresas parceiras e da administração
(`aprov_web`): contas, catálogo, avaliações com mídia e recompensa, Feed,
carteira, loja de acessórios e cupons, badges, denúncias, suporte e os painéis
da empresa e do Master.

## Tecnologias

- PHP 8.2+ e Laravel 12
- Laravel Sanctum: token no app, sessão com cookie no web
- MySQL (MariaDB no XAMPP, MySQL 8.4 no RDS da AWS)
- Groq, para o chat do Maurício e o "comentário condizente"
- Python com MediaPipe (`cv-service/`), para a câmera guiada
- GitHub Actions, para o deploy na AWS

## Estrutura de pastas

```
app/
  Http/         controllers, requests e resources de cada rota
  Models/       um model por tabela
  Services/     regras de negócio (recompensa, antifraude, estorno, badges, loja virtual)
  Support/      peças pequenas reaproveitadas (respostas, estatísticas)
  Console/      comandos do agendador
database/
  migrations/   as tabelas
  seeders/      dados de exemplo e contas de teste
  seed-media/   fotos e vídeos dos dados de exemplo
routes/api.php  todas as rotas
cv-service/     serviço Python da câmera guiada (Docker)
tests/          testes de unidade e de rotas
```

## O que você precisa

- PHP 8.2 ou mais novo e Composer
- MySQL rodando (o do XAMPP serve)

## Como rodar

```bash
composer install
cp .env.example .env
php artisan key:generate
mysql -uroot -e "CREATE DATABASE aprov_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

No `.env`, preencha `PANEL_TEST_PASSWORD` com a senha das contas de teste do
web. Depois:

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve --port=8001
```

A API sobe em `http://127.0.0.1:8001`, a porta que o web procura. Num segundo
terminal, rode `php artisan schedule:work`: é ele que libera as recompensas
retidas.

| Conta de teste | E-mail | Senha |
|---|---|---|
| Cliente (app) | `mariana@aprov.com` | `aprov123` |
| Empresa (web) | `empresa@aprov.com` | a de `PANEL_TEST_PASSWORD` |
| Master (web) | `master@aprov.com` | a de `PANEL_TEST_PASSWORD` |

A Groq, a câmera guiada, o e-mail e a loja virtual são opcionais e ligados por
chaves do `.env`; sem elas, a API roda e só aquele recurso fica desligado.

O manual completo, com a instalação das três partes, a implantação na AWS e a
execução, vai junto com a ERS do projeto.

## Como rodar os testes

Os testes usam um banco MySQL separado, `aprov_db_test`, para não mexer nos
dados do `aprov_db`. Crie o banco vazio uma vez:

```bash
mysql -uroot -e "CREATE DATABASE aprov_db_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
```

Depois é só rodar:

```bash
php artisan test
```

Os próprios testes criam as tabelas a cada execução. Nenhum teste chama serviço
de fora: a Groq, a visão computacional e a loja virtual são simuladas.

## Formato das respostas

Toda resposta sai no mesmo molde, inclusive as de erro. Deu certo:

```json
{
  "success": true,
  "message": "Login feito.",
  "data": { }
}
```

Deu errado:

```json
{
  "success": false,
  "message": "Este nome de usuário já está em uso.",
  "errors": { "username": ["Este nome de usuário já está em uso."] }
}
```

Em `errors` vêm as mensagens campo a campo, quando o erro for de validação. O
`message` é sempre uma frase pronta para mostrar na tela, em português. Dentro do
controller, isso vem dos métodos `sendResponse` e `sendError`; os erros que o
Laravel lança sozinho (validação, token, rota que não existe) são moldados em
`bootstrap/app.php`.

## Rotas

Mande `Accept: application/json` em toda chamada. O app manda o token no
cabeçalho `Authorization: Bearer <token>`; o web entra por sessão, com
`/sanctum/csrf-cookie` antes do login. As 110 rotas, com parâmetros, respostas
e erros, estão documentadas na nota `endpoints` da documentação do projeto.
