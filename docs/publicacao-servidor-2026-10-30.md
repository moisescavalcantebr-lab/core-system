# Publicação do servidor — 30/10/2026

Escopo autorizado: atualizar PHP/Apache, phpMyAdmin, Core, bases publicadas e catálogo de módulos, mantendo o Droplet com 1 GB. A publicação não sincroniza automaticamente os projetos de clientes.

## Preparação e diagnóstico

Destino conferido: `157.230.214.72`, workspace `/opt/workspace`, arquitetura amd64. Antes da publicação: PHP 8.3.35 no aplicativo, PHP 8.3.26 no phpMyAdmin e MySQL 8.0.46. Foram observados 56–72 MiB de memória disponível, nenhum swap e contador de 85 reinicializações do MySQL. Esse contador não identifica, isoladamente, a causa dos reinícios.

O SSH foi autenticado diretamente em terminal com o cliente nativo; nenhuma senha foi registrada. O instalador genérico não foi executado em produção, pois reconstrói serviços no servidor e repete migrações de identidade de projetos. Foram utilizadas imagens construídas localmente e um instalador separado, com preservação dos arquivos Compose reais e reversão de código/runtime.

Foram alinhadas 51 rotas da base Futebol e quatro cópias da base Marketing com o código já existente nos módulos. As bases Cripto, Financeiro e Tips Survivor estão em laboratório no local; suas versões publicadas no servidor foram preservadas.

## Evidências e artefatos

- Pacote: `_deploy/workspace-update.zip`; SHA-256 `06a20382d1d062fc734a91665f8cc582047dea172e481cc7c83b9264e4b76685`.
- Imagens: `php83-corrected-images.tar`; SHA-256 `4c96c24d6c610efe6b899d4f056bbc8c58f979a3ddb449d000f1ead4269b9add`.
- Backup remoto privado: `/opt/private-core-update/release-20261030T232313Z-7FwfRbxT`.
- Cópias locais dos bancos, workspace e configuração privada: `../private-core-backups/server-update-20261030`, fora do site e do Git.
- Backup remoto inclui todos os bancos, dump separado dos cinco bancos de aplicação, arquivos do workspace, configurações privadas, Compose resolvido e imagens anteriores. Arquivos e transferências tiveram integridade conferida por SHA-256.
- Cinco bancos restaurados em MySQL 8.0.46 local descartável, sem rede externa. Tabelas verificadas com `CHECK TABLE`; release, simulações, migrações necessárias e bootstrap do Core aprovados sobre a cópia isolada.
- Sintaxe de 2.152 arquivos PHP conferida. Testes de módulos do Futebol, sincronização, cadastro, identidade Marketing, acesso local e verificador da release aprovados.

Alguns nomes de arquivos antigos do backup Linux são incompatíveis com Windows. Foram omitidos apenas da extração de ensaio; os arquivos integrais de backup permanecem intactos.

## Procedimento de produção

O instalador para somente `app_php` e `app_pma` durante o carregamento das imagens, para reduzir o pico de memória. O MySQL não é parado nem recriado. O código de produto é substituído com cópia anterior disponível para reversão; uploads públicos, páginas de produção, projetos, credenciais e configurações privadas são preservados.

As migrações da Central são idempotentes e verificadas antes da aplicação. A migração antiga de Meu Trabalho não é repetida: os metadados existentes já estão migrados. A publicação confere o hash das configurações privadas e dos arquivos de código/configuração dos projetos antes/depois.

O arquivo `/opt/workspace/docker/docker-compose.runtime-security.yml` seleciona as imagens corrigidas. Ele deve permanecer no conjunto de arquivos Compose dos serviços. Não executar um `compose up` genérico omitindo os overrides reais de e-mail, TLS e runtime.

O instalador registra logs privados e tenta restaurar código e imagens anteriores se as verificações falharem. Não restaura bancos automaticamente, para não sobrescrever alterações legítimas de usuários.

## Resultado

Publicação concluída e verificações posteriores aprovadas.

- PHP do aplicativo e do phpMyAdmin: 8.3.36; Apache do aplicativo: 2.4.69.
- Login do Core e CSS: HTTP 200. Dashboard anônimo: HTTP 302. Ambiente privado: HTTP 403. Caixa de e-mail anônima: HTTP 404.
- Cookie de sessão com Secure, HttpOnly e SameSite conferido. Três páginas de login dos projetos existentes responderam corretamente.
- MySQL permaneceu healthy, com o mesmo container e volume. O contador de reinicializações continuou em 85, sem novo reinício durante a publicação.
- Hashes dos arquivos dos projetos e das configurações privadas permaneceram iguais. Não houve sincronização automática dos projetos.
- RAM mantida em 1 GB, sem swap. A última leitura, após os testes HTTP, mostrou aproximadamente 65 MiB disponíveis; essa leitura não representa um teste de carga nem elimina a limitação de capacidade.

Relatórios locais: `_deploy/server-update-session/014-apply.result.json` e `015-postcheck.result.json`. O backup e os logs completos permanecem protegidos na pasta privada remota indicada acima. O override de runtime foi acrescentado aos arquivos Compose originais de cada serviço; a rotina genérica de deploy ainda precisa respeitar esse arquivo antes de ser utilizada novamente em produção.
