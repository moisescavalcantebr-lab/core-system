# Separação de papéis do Core — ambiente local

Aplicada e validada em 01/12/2026 no Docker local. Nenhuma publicação no servidor, chamada OpenAI ou mensagem externa foi realizada.

## Papéis e permissões

| Papel | Escopo | Limites |
| --- | --- | --- |
| Runtime do Core | SELECT, INSERT, UPDATE e DELETE no schema do Core | Sem DDL, privilégios globais, delegação ou leitura dos bancos de projetos |
| Provisionador | Administração dos schemas project_*, delegação das tabelas de integração e CREATE USER global | Sem leitura de core_users nem DDL no Core; credencial própria, ainda acessível ao processo PHP para criação de projetos |
| Manutenção | Identidade administrativa anterior, acessada explicitamente por CLI | Arquivo maintenance.php com proprietário root e modo 0600; indisponível ao usuário web |
| Projeto | Conta exclusiva com privilégios no próprio schema | Sem acesso ao Core ou aos outros bancos de projetos |
| Integração de projeto | Tabelas comerciais/operacionais explicitamente permitidas no Core e project_users do próprio projeto | Sem core_users, DDL no Core, delegação ou project_users de outro projeto |

CREATE USER é um privilégio global de administração de contas; não fica limitado pelo prefixo project_. O provisionador continua sendo um componente privilegiado e deve futuramente executar em serviço/processo próprio. Não conceder suas credenciais a agentes.

As tabelas permitidas estão nas constantes BRIDGE_READ e BRIDGE_WRITE de app/services/system/CoreDatabaseRoles.php. Os privilégios sobre essas tabelas são por tabela, **não por linha**. Os filtros de projeto continuam sob responsabilidade da aplicação. Esta etapa não oferece isolamento completo contra comprometimento do processo PHP compartilhado. As pontes ainda carregam a configuração do Core, mas escolhem a credencial individual de integração.

## Fluxo preservado

O formulário de criação continua igual. O runtime grava os metadados; o provisionador cria banco, conta de projeto e conta de integração; o instalador grava configurações privadas. Primeiro acesso usa a integração em uma transação que altera senha e consome token juntos. O bloqueio SQL foi limitado às tabelas efetivamente alteradas. Remoção completa também remove a conta individual de integração. Sincronização, instalação e clonagem protegem app/config/core_bridge.php contra cópia ou exclusão acidental. Uma integração existente de outro banco é recusada.

A migração 006_core_runtime_roles leva o DDL de vínculos de dados e settings_json para manutenção explícita. Requisições normais apenas verificam essas estruturas. Migrações do Core e da Central de E-mail usam manutenção explícita por CLI. Testes que criam bancos descartáveis usam app/tests/database_config.php, restrito a CLI.

## Operação e recuperação

No container app_php, como root:

```sh
php /var/www/html/app/console/separate_core_roles.php
php /var/www/html/app/console/separate_core_roles.php --apply --actor=ID_SUPER_ADMIN
php /var/www/html/app/console/check_core.php
php /var/www/html/app/console/audit_core_access.php
```

O primeiro comando mostra o plano. Aplicação exige ambiente local/laboratório/desenvolvimento e SUPER_ADMIN ativo; após ativação, repetições verificam o runtime sem recriar contas. O instalador inicial mantém o bootstrap padrão do Docker quando não existe configuração; em ambiente já configurado usa a manutenção explícita.

storage/private/core-roles contém maintenance.php (0600), provisioner.php (0640, grupo www-data) e previous-environment.php (0600, recuperação). A configuração anterior contém segredos e não deve ser impressa, servida ou versionada. Falhas durante a preparação restauram a configuração e tentam retirar contas criadas na mesma operação; interrupções abruptas exigem inspeção administrativa antes de repetir. Recuperação após ativação exige revisão manual dos consumidores e permissões; não há rollback automático de uma ativação já concluída.

O preparador atual depende do usuário/grupo www-data do Docker e recusa partial_revokes ativo. Hospedagem com permissões, usuários ou comportamento de GRANT diferente exige adaptação e testes antes de qualquer deploy. O schema do Core não pode usar o namespace project_.

## Validação

- 19 verificações reais com recursos descartáveis: runtime sem DDL/CREATE USER, provisionador sem core_users/DDL do Core, integrações distintas, rejeição de credencial copiada, negação entre projetos, senha/token atômicos, criação e remoção, idempotência e leitura dos arquivos privados sob usuário web.
- Primeiro acesso HTTP nas bases futebol, financeiro, cripto e marketing, com CSRF, senha, expiração, isolamento, rollback e uso único. Sem e-mail.
- 95 verificações estruturais; 114 de segurança; 34 de credenciais; 26 de leitura e diagnóstico seguro.
- Backup/reset/restore em seis bases e gestão de dados de futebol; rotas de tráfego; 524 verificações do piloto de e-mail com provedores simulados.
- Checagem real do Core executada como www-data: 21 tabelas essenciais e seis migrações válidas. Auditoria de privilégios confirma runtime sem administração e sem leitura dos três bancos de projetos; conta legada bloqueada.

O próximo nível de proteção é separar serviços e identidades do sistema operacional e substituir pontes SQL por operações autorizadas com escopo de projeto. Isso permanece pendente, sem alterar a conclusão dos testes desta etapa.
