# Credenciais exclusivas e listagem de projetos

Implementação e migração realizadas somente no ambiente local em 1º de dezembro de 2026.
Nenhuma alteração foi publicada no servidor.

## Fluxo de criação

O formulário continua solicitando dados do projeto, base e proprietário. O Core
cria o banco, gera uma conta MySQL e senha aleatórias exclusivas, concede acesso
somente àquele banco e instala a estrutura com essa conexão. Não altera a senha
da conta compartilhada antiga ao criar novos projetos.

As operações administrativas de banco ficam em `ProjectDatabaseService`. Os
caminhos de criação, instalação manual e exclusão utilizam esse serviço. A conta
do projeto tem privilégios no próprio schema, incluindo DDL exigido pelas bases
atuais, sem privilégios globais ou opção de conceder permissões a outras contas.

O nome do banco é validado e os caracteres de wildcard do GRANT são tratados
explicitamente conforme `partial_revokes`. O teste de integração também verifica
que um nome semelhante ao banco não recebe autorização incidental.

A configuração é gravada por substituição atômica. Uma falha durante a migração
antes da troca preserva a configuração anterior e remove a conta recém-criada.
O processo não apaga dados para trocar as credenciais. Contas pré-existentes não
são redefinidas por `CREATE USER IF NOT EXISTS`/`ALTER USER`.

## Chave de integração

Cada projeto recebe uma chave aleatória própria em seus metadados privados. O Core
armazena somente o hash na tabela `core_project_api_credentials`, preparada pela
migração `005_project_credentials`. A API de emissão de acesso/recuperação de senha
valida a chave contra o projeto solicitado antes de consultar destinatários ou gerar
tokens. Chave de A não autoriza B. Depois que o projeto é migrado, a chave global
não é aceita para ele, inclusive quando sua chave individual está revogada.

A sincronização preserva a chave válida existente e os campos personalizados dos
metadados. Chave revogada não é reativada automaticamente; recuperação/rotação
exige operação administrativa explícita. A primitiva de revogação é
`ProjectApiCredentials::revoke`, ainda sem formulário dedicado no painel.

A compatibilidade com a chave global permanece apenas para projetos sem registro
de credencial individual. Os endpoints de validação/consumo do token de primeiro
acesso continuam utilizando o próprio token secreto como credencial; a troca remota
de senha e o consumo desse token ainda são etapas distintas nesse fluxo legado.

## Configurar o provisionador

Em produção, informe a seção `project_provisioner` no arquivo privado do ambiente,
com `host`, `user`, `pass` e `account_host`. O exemplo utiliza
`CORE_PROVISIONER_USER` e `CORE_PROVISIONER_PASSWORD` para obter as credenciais do
ambiente. A conta precisa criar bancos, criar/remover contas e conceder privilégios
somente para os schemas gerenciados. Isso deve ser preparado e testado na hospedagem.

`project_db.host` e `project_db.charset` continuam definindo o destino dos novos
projetos. Os campos antigos de usuário/senha não são copiados nos novos projetos.
Credenciais administrativas legadas explícitas em `project_db.admin_*` são
reconhecidas durante a transição, sem ignorar um `admin_user` configurado como root.

Exclusivamente em ambiente explicitamente local/laboratório, ou canônico local sem
ambiente explícito, a ausência de um provisionador configurado permite usar a conexão
administrativa atual do Core para preservar o Docker de desenvolvimento, somente antes da ativação de database_roles. Com a separação ativa, a ausência do arquivo de provisionamento interrompe a operação. Em produção,
a ausência de configuração explícita interrompe o provisionamento.

## Migração das instâncias

O plano e a aplicação manual são executados por CLI:

```text
php app/console/migrate_core.php --apply
php app/console/migrate_project_credentials.php
php app/console/migrate_project_credentials.php --apply --actor=ID_SUPER_ADMIN
php app/console/audit_core_access.php
```

A migração exige SUPER_ADMIN ativo e trava para impedir duas execuções do comando.
Não é iniciada automaticamente pelo bootstrap ou pelo agente. Repita em janela de
manutenção para não concorrer com instalação, restauração ou edição de configurações.

Antes da troca, o comando mantém uma cópia de recuperação das configurações e dos
metadados em `storage/private/project-credentials`, com diretório privado e arquivos
restritos. Essas cópias contêm segredos: não versionar, servir, anexar a relatórios ou
enviar a provedores de IA. O bloqueio HTTP desse diretório foi confirmado localmente.

A execução pode ser retomada: projetos cuja conta já é exclusiva não recebem nova
senha; a chave de API válida é mantida. Se uma execução parar entre a troca do banco
e a atualização da integração, repita o comando após corrigir a causa. Não restaure
somente `project.json` de um backup sem conferir o hash/estado da credencial no Core.

Uma interrupção abrupta do processo entre a criação da conta e a troca do arquivo
pode deixar uma conta órfã. A remoção dessas contas exige conferir os consumidores;
o comando não tenta apagar contas desconhecidas. Contas compartilhadas antigas
também não são removidas automaticamente.

## Resultado confirmado no Docker local

| Conta ativa da instância | Próprio banco | Outros três bancos | Tabela de usuários do Core |
| --- | --- | --- | --- |
| DCA Spot (#8) | Permitido | Bloqueado | Bloqueado |
| Sabiá FC (#12) | Permitido | Bloqueado | Bloqueado |
| Laboratório de Afiliados (#23) | Permitido | Bloqueado | Bloqueado |
| Meireles (#75) | Permitido | Bloqueado | Bloqueado |

Os quatro logins responderam normalmente por HTTP depois da troca. A API real local
recusou chave cruzada e chave global com HTTP 403, sem criar tokens ou enviar e-mail.
Nenhum e-mail real foi disparado para testar o caminho autorizado.

## Pendências de isolamento completo

A revisão posterior removeu os consumidores legados identificados e bloqueou as
duas variantes da conta padrão de projetos no Docker local. A conta não foi excluída
e seus GRANTs foram preservados para recuperação, mas novas conexões são recusadas.
O runtime do Core agora usa DML somente no próprio schema; provisionamento e manutenção foram separados. As integrações usam contas próprias com acesso a tabelas permitidas do Core e project_users da instância correspondente.

O processo PHP e a configuração do Core ainda são compartilhados; os privilégios nas tabelas de integração não limitam linhas por projeto. A separação de processos/usuários e uma ponte de operações autorizadas permanecem necessárias para isolamento completo. Consulte [separação local e limites](core-runtime-roles.md). A recuperação de exclusões parciais continua uma pendência do ciclo de vida.

## Proprietário na listagem

`web/admin/projects/index.php` exibe nome e e-mail do proprietário ao lado do projeto.
A busca inclui projeto, slug, nome do proprietário e e-mail. Os parâmetros são
preparados separadamente, inclusive com prepares nativos; `%` e `_` digitados são
tratados como texto. Filtros malformados são normalizados.

A paginação preserva a busca e os filtros e limita páginas fora do intervalo. Não
foi imposta unicidade de nome ou e-mail: uma pessoa pode possuir diversos projetos.
Nome, e-mail, slug e identificador do projeto ajudam a distinguir os resultados.

## Validação

- Testes de credenciais: criação real de projetos descartáveis, contas/bancos
  exclusivos, migração com preservação de dados, falhas, idempotência, chaves,
  revogação e remoção. Todos os recursos de teste são limpos ao final.
- Testes estruturais: busca por nome/e-mail, paginação, filtros inválidos e proteção
  contra HTML no nome, além dos controles existentes da Central.
- Regressão de segurança, diagnóstico de acessos e checagem de integridade do Core.
- Conferência da listagem no navegador local.

Referências: [MySQL — GRANT](https://dev.mysql.com/doc/refman/8.0/en/grant.html),
[MySQL — CREATE USER](https://dev.mysql.com/doc/refman/8.0/en/create-user.html).
