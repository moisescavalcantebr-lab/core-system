# Fechamento da revisão local de consumidores legados

Revisão concluída em 1º de dezembro de 2026, somente no Docker local. Não houve
deploy, conexão ao servidor remoto ou envio de e-mail. Não foram cadastrados agentes
adicionais e a configuração da OpenAI não foi alterada.

## Resultado

As duas variantes da antiga conta compartilhada foram bloqueadas com `ACCOUNT LOCK`.
A ação foi reversível e auditada em `project_logs`. Não houve remoção de contas,
revogação de GRANTs ou alteração das senhas dos projetos migrados.

Antes do bloqueio, a consulta confirmou três projetos no catálogo atual, todos com
contas e chaves individuais verificadas, nenhum diretório de projeto não catalogado,
nenhuma conexão ativa da identidade antiga e nenhum schema acessível por seus GRANTs
fora do catálogo. O levantamento anterior de quatro instâncias permanece como registro
histórico da migração; a revisão utiliza o catálogo atual, sem recriar instâncias ausentes.

Depois do bloqueio, criação e primeiro acesso HTTP foram testados em instâncias
descartáveis das bases Futebol, Financeiro, Cripto e Marketing. Foram verificados
formulário, CSRF, senha, expiração, isolamento, rollback e uso único de token, além
da limpeza do banco e da conta. As instâncias de teste foram removidas.

## Consumidores corrigidos

| Componente | Situação encontrada | Ajuste |
| --- | --- | --- |
| `app/console/install_core.php` | Recriava conta compartilhada com senha fixa e GRANT amplo, e substituía configurações administrativas existentes | Removida essa preparação; configurações existentes são preservadas; provisionador explícito pode vir do ambiente |
| `scripts/server-project-db-repair.sh` | Reintroduzia usuário/senha compartilhados e acesso a todos os projetos | Reparo desativado com erro explícito e orientação para o fluxo atual |
| `scripts/server-project-db-check.sh` | Criava/excluía banco de nome fixo e dependia da senha compartilhada | Substituído por diagnóstico somente de leitura no container PHP |
| `scripts/servidor-reparar-banco-core.ps1` | Chamava o reparo antigo e executava a verificação no container MySQL | Removida a chamada de recriação da conta; verificação direcionada ao container PHP; script não foi executado remotamente |
| `scripts/server-app-env-check.sh` | Exibia identificadores de conexão | Agora mostra somente indicadores de configuração |
| Testes de Cripto, tokens locais, blog, afiliados, funil e relacionamento | Limpeza usava conta compartilhada ou removia o banco sem encerrar a nova conta exclusiva | Limpeza passou a utilizar `ProjectDatabaseService` e a configuração individual validada |
| Sincronização de bases/módulos, aplicação de configurações e revisão de upgrade | Ainda executavam `database.php` por `require` | Agora usam leitura literal sem executar PHP do projeto |
| Preparação/publicação do piloto de afiliados e migração de identidade Meu Trabalho | Também executavam a configuração privada do projeto | Mesma leitura literal; migração de identidade validada em fixture própria |

As referências restantes a `project_db` no provisionamento usam host/charset ou a
compatibilidade administrativa explícita, sem reutilizar o usuário/senha legados
como credenciais das instâncias. Diagnósticos e testes podem manter referências ao
campo legado para detectar configuração antiga e verificar seu bloqueio.

## Correção adicional de permissão de arquivo

O teste HTTP encontrou uma regressão na criação via terminal: arquivos restritos
criados pelo usuário do CLI não eram legíveis pelo processo web. A substituição
atômica foi centralizada em `ProjectPrivateFile`.

Arquivos novos usam permissões de leitura compatíveis com o fluxo CLI/web existente.
Arquivos que já eram restritos preservam proprietário, grupo e modo; se isso não for
possível, a operação falha antes da substituição. Links são recusados. Os caminhos
de configuração, metadados e arquivos temporários continuam bloqueados no Apache.
Essa solução mantém o contrato atual da hospedagem; não implementa isolamento entre
usuários do sistema operacional. A definição de um grupo compartilhado restrito pode
substituir a leitura geral quando o deploy tiver identidades de processo separadas.

## Diagnóstico e operação local

```text
php app/console/retire_legacy_project_account.php
php app/console/retire_legacy_project_account.php --apply --actor=ID_SUPER_ADMIN
php app/console/audit_core_access.php
php app/console/check_core.php
```

Sem `--apply`, o primeiro comando só consulta. A aplicação exige SUPER_ADMIN ativo,
ambiente local, identidade distinta de Core/provisionador, contas das instâncias
isoladas, chaves migradas, ausência de conexões antigas e ausência de consumidores
não catalogados. Papéis, privilégios globais ou grants por tabela inesperados impedem
o bloqueio automático. O processo usa a mesma trava da migração de credenciais.

A operação verifica as variantes de host existentes da identidade antiga. Uma falha
na auditoria desfaz os bloqueios realizados pela própria operação. Reexecução sobre
contas já bloqueadas não as desbloqueia. O diagnóstico de acesso distingue o erro
`account_locked` de falhas genéricas de conexão, sem mostrar nomes de contas/senhas.

Para recuperação administrativa, o MySQL permite `ALTER USER ... ACCOUNT UNLOCK`.
Não há desbloqueio automático nem comando que recrie os GRANTs compartilhados.
Reavalie os consumidores antes de qualquer desbloqueio.

## Permissões do Core: separação local concluída

A separação posterior removeu os privilégios administrativos do runtime local. Provisionamento e manutenção têm identidades próprias; primeiro acesso utiliza uma integração por projeto e preserva a transação senha/token. O DDL de vínculos de dados e configurações comerciais foi levado à migração 006. Testes descartáveis usam manutenção explícita por CLI.

As aplicações ainda compartilham o processo PHP e os privilégios de integração no Core são por tabela, sem isolamento SQL por linha. O provisionador mantém CREATE USER global e precisa de isolamento de processo em uma próxima etapa. Instalação de módulos nos bancos individuais continua exigindo DDL nesses bancos. Consulte [papéis, operação e limites atuais](core-runtime-roles.md).

## Verificações

- 34 testes de criação/migração, escopo de API, falhas, remoção e aposentadoria legada.
- 26 testes de leitura segura, permissões, links e filtragem do diagnóstico.
- 95 verificações estruturais, de permissões, interface e Central em banco temporário.
- 114 verificações de segurança HTTP, autenticação, CSRF, uploads e tokens.
- Primeiro acesso HTTP nas quatro bases citadas após o bloqueio real da conta antiga.
- Migração de identidade Meu Trabalho testada com conflitos, IDs, vínculos, dados,
  arquivos privados, aliases e retomada em bancos temporários.
- Verificação de sintaxe dos arquivos alterados, scripts shell e wrapper PowerShell,
  sem executar instalação, reparo remoto ou deploy.

Referência: [MySQL 8.0 — Account Locking](https://dev.mysql.com/doc/refman/8.0/en/account-locking.html).
