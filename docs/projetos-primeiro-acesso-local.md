# Primeiro acesso local dos projetos

## Causa

Os projetos sao gerados por copia recursiva de `bases/<slug>`. Os modelos de criacao de senha acessavam a URL publica do Core (`https://localhost:8443`) de dentro do container PHP. Nesse contexto localhost representa o proprio container, enquanto 8443 e a porta publicada no Windows. A recusa de conexao era exibida como warning; esse texto tambem impedia o envio posterior do status HTTP.

## Correcao local — 23/10/2026

As sete bases (base, cripto, financeiro, futebol, marketing, meu-trabalho e tips-survivor) utilizam `app/helpers/project_local_tokens.php` antes da chamada HTTP. A copia canonica esta em `app/services/projects/templates/project_local_tokens.php`. O instalador existente copia o helper e a pagina junto com cada base, sem precisar mudar a URL publica, SSL ou Docker.

A ponte local so funciona em ambiente local/desenvolvimento/laboratorio; configuracao explicita de producao impede sua ativacao. Na ausencia de ambiente explicito, somente os hosts localhost, 127.0.0.1 e [::1] sao reconhecidos. Configuracao invalida falha sem recorrer ao HTTP externo.

A validacao exige token vigente e nao utilizado, projeto ativo, ID, slug, caminho, base e e-mail do proprietario correspondentes. O banco de destino deve corresponder ao nome derivado do slug. Senha e consumo do token sao gravados na mesma transacao MySQL. O formulario possui CSRF e confirmacao da senha. A criacao inicial local especifica de Cripto, autorizada pela sessao do Core, foi preservada.

As paginas de primeiro acesso e o helper foram atualizados tambem nos tres projetos locais existentes: dca-spot, sabia-fc e meu-financeiro-01. Nao houve instalacao, migracao ou alteracao de senhas ou tokens desses projetos.

O caminho HTTP de producao foi preservado; ganhou timeout e tratamento de avisos. Esta revisao nao publica nem comprova o funcionamento do servidor de producao.

## Verificacao

No container PHP local:

```powershell
docker exec app_php php /var/www/html/scripts/tests/project_local_tokens_test.php
docker exec app_php php /var/www/html/scripts/tests/project_local_tokens_environment_test.php
```

O primeiro teste confere a igualdade dos helpers nas sete bases e cria projetos temporarios pelo ProjectProvisioner para Futebol, Financeiro, Cripto e Marketing. Verifica formulario HTTP, CSRF, confirmacao de senha, criacao do administrador, expiracao, tokens usados, proprietario incorreto, isolamento de projeto/base/banco, uso unico e rollback de uma falha simulada apos gravar a senha. Nao chama sendAccessEmail. Remove apenas os projetos e bancos temporarios access-check-<hex>.

O segundo teste usa arquivos isolados e verifica producao, hosts externos e falha fechada de configuracao local invalida, sem banco de dados.

Ao alterar a copia canonica, sincronizar os helpers das bases e executar os dois testes. Ao criar uma nova base, partir de uma base atualizada, incluindo pagina e helper; o teste de igualdade inclui automaticamente as bases que possuem web/create-password.php. Projetos ja existentes nao sao atualizados automaticamente por alteracoes futuras nas bases.
