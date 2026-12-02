# Revisão local de credenciais e isolamento do Core

Atualização posterior: as quatro instâncias foram migradas para credenciais
exclusivas. O mapa abaixo registra a situação anterior à migração; consulte o
[resultado atual e as pendências](project-credentials.md) para a matriz atualizada.

Verificação realizada em 1º de dezembro de 2026, exclusivamente no Docker local.
Esta etapa conclui o levantamento de acessos e a correção da leitura de configuração
por PHP executável. Não conclui a migração das credenciais nem o isolamento dos projetos.

## Resultado comprovado no banco

Foram consultados os privilégios da própria conexão e testada a autorização de
`SELECT 1 ... LIMIT 0`, sem recuperar linhas de usuários e sem testar escritas.

| Identidade utilizada | Core | DCA Spot (#8) | Sabiá FC (#12) | Laboratório Afiliados (#23) | Meireles (#75) |
| --- | --- | --- | --- | --- | --- |
| Runtime do Core | Permitido | Permitido | Permitido | Permitido | Permitido |
| Padrão de projetos | Bloqueado | Permitido | Permitido | Permitido | Permitido |
| Configuração do projeto #8 | Bloqueado | Permitido | Permitido | Permitido | Permitido |
| Configuração do projeto #12 | Bloqueado | Permitido | Permitido | Permitido | Permitido |
| Configuração do projeto #23 | Bloqueado | Permitido | Permitido | Permitido | Permitido |
| Configuração do projeto #75 | Bloqueado | Permitido | Permitido | Permitido | Permitido |

As quatro configurações instaladas usam a mesma identidade do padrão de projetos.
O runtime do Core tem privilégios globais administrativos, de dados e concessão de
permissões. O runtime dos projetos não tem esses privilégios globais e teve o acesso
à tabela `core_users` efetivamente negado. As permissões entre projetos continuam amplas.

Nenhum nome de conta, senha, host, chave, dado de usuário ou GRANT bruto integra
este relatório. O teste negativo refere-se à tabela verificada, não a todas as tabelas
e mecanismos de acesso possíveis ao Core.

## Achados e prioridade

| Prioridade | Situação | Evidência | Consequência e ação |
| --- | --- | --- | --- |
| CRÍTICO | Comprovado | `env/env.production.php`, seção `db`; consulta sanitizada dos privilégios | Runtime do Core pode administrar o servidor MySQL. Separar runtime, manutenção e provisionamento antes de produção; reduzir privilégios após mapear dependências. Não foi simulada exploração. |
| ALTO | Comprovado | Configurações dos quatro projetos e testes da matriz acima; `app/services/projects/ProjectProvisioner.php:86` | Identidade compartilhada permite acesso cruzado aos bancos. Preparar conta exclusiva por projeto e validar negações cruzadas após a migração. |
| ALTO | Comprovado no código; corrigido nos quatro pontos indicados abaixo | Leitura de `app/config/database.php` por `require` no Core | O Core executava código de configuração controlado pelo projeto. A leitura agora aceita apenas array literal, sem execução. |
| ALTO | Comprovado no código; alcance operacional pendente | `app/services/projects/ProjectInstaller.php:255` | Chave global é distribuída nos metadados. Substituir por chave por projeto, com escopo e revogação, preservando os clientes durante a transição. |
| ALTO | Comprovado no código; adoção por cada base/instância ainda precisa ser inventariada | `app/services/projects/templates/project_local_tokens.php:56`; `bases/base/app/helpers/core_bridge.php:14` | Pontes carregam a configuração do Core. Separar credenciais de banco não elimina esse caminho de acesso. Migrar para operações de serviço com escopo e isolamento do ambiente. |
| MÉDIO | Comprovado no código; falha operacional não reproduzida | `app/services/projects/ProjectProvisioner.php:89` | Configuração de administrador pode ser substituída pela conta de runtime em um ramo legado. Revisar a resolução do provisionador antes de reduzir privilégios ou trocar credenciais. |
| MÉDIO | Comprovado no código | `app/actions/projects/delete_full.php:105`; `app/actions/projects/force_delete.php:109` | Exclusão ainda depende da conexão do Core para `DROP DATABASE`; remover esse privilégio agora interromperia o fluxo. Transferir a operação ao serviço de ciclo de vida/provisionamento. |
| MÉDIO | Comprovado no código | `app/services/projects/system/project_data_manager.php:13` | Há DDL em fluxos compartilhados de gestão de dados. Inventariar e levar a migrações explícitas antes de restringir a conta de runtime a DML. |

## Correção concluída nesta etapa

Foi criado `ProjectDatabaseConfig`, que interpreta a configuração gerada como um
array de strings, sem `require`, `include` ou `eval`. A leitura verifica o diretório
permitido, o layout do caminho, links simbólicos em seus componentes, tamanho do
arquivo, campos esperados e identificadores usados na conexão.

O Core passou a utilizar essa leitura em:

- `app/helpers/project_token_recipient.php:21`: validação de destinatário de token.
- `app/services/projects/ProjectInstaller.php:218`: conexão para sincronização de módulos.
- `app/actions/projects/delete_full.php:43`: identificação do banco antes da exclusão.
- `app/actions/projects/force_delete.php:85`: identificação do banco antes da exclusão forçada.

Configuração incompatível ou com código adicional exige revisão e interrompe os
fluxos protegidos. Na exclusão, isso ocorre antes da remoção de arquivos ou banco.
As quatro configurações locais atuais foram reconhecidas pelo novo leitor.

Não foram alterados arquivos das bases ou das instâncias, usuários MySQL, senhas,
GRANTs, registros comerciais ou migrações. Não foi exercitada exclusão, instalação
ou sincronização real de projetos. A Central mantém suas permissões anteriores.

Essa proteção elimina a execução incidental de PHP nesses pontos do Core. Não
impede que aplicações com o mesmo usuário de sistema leiam arquivos acessíveis
nesse ambiente, nem substitui o isolamento do sistema operacional.

## Como repetir a verificação

```text
docker --context desktop-linux exec app_php php /var/www/html/app/console/audit_core_access.php
```

O comando é exclusivo de CLI e não foi disponibilizado como ferramenta do agente.
Ele lê os metadados `id`, `slug` e `path` do catálogo do Core, interpreta configurações
literais e abre conexões para consultar `SHOW GRANTS` e testar `SELECT` sem linhas.
O relatório JSON sanitizado é emitido no terminal, sem gravação automática de arquivo.

`true` indica autorização confirmada no teste; `false` indica negação de privilégio
confirmada; `null` indica resultado inconclusivo, tabela indisponível ou host diferente.
Papéis MySQL não expandidos são sinalizados como pendentes. Escritas e DDL não são
executadas para testar privilégios. O limite é de 100 projetos por execução.

## Ordem recomendada para a implementação seguinte

1. Centralizar a conexão de provisionamento e as operações de criação/exclusão de
   banco. Remover os fallbacks ambíguos e definir credenciais de manutenção separadas.
   Aceite: criar e excluir projeto descartável com runtime sem privilégios globais.
2. Inventariar as pontes Core/projeto e o DDL executado durante requisições. Definir
   operações de serviço com escopo por projeto e mover o DDL a migrações explícitas.
   Aceite: acesso, recuperação de senha, carteira e gestão de dados preservados sem
   distribuição das credenciais privadas do Core.
3. Implementar credencial de API por projeto, com hash no Core, escopo, revogação e
   transição dos clientes. Aceite: a credencial do projeto A não opera sobre B e a
   revogação é imediata. Só então retirar a compatibilidade com a chave global.
4. Criar identidades exclusivas por projeto e migrar as configurações existentes com
   recuperação em caso de falha. Aceite: acesso ao próprio banco preservado e todos
   os acessos cruzados e ao Core negados nos testes de privilégio.
5. Reduzir a conta de runtime do Core e conferir todos os fluxos com dados descartáveis.
   Revogar as credenciais legadas somente após a validação dos consumidores.

O trabalho permanece local. A conexão real com OpenAI e o deploy no servidor não
fazem parte deste fechamento. Não é necessário cadastrar outro agente para esta etapa.

## Validação executada

- `app/tests/core_access.php`: 23 verificações sem banco real, incluindo rejeição de
  código executável, links, caminhos fora do layout, arquivos excessivos e vazamento.
- `app/tests/core_security.php`: 114 verificações de segurança passaram.
- `app/tests/core_foundation.php`: 87 verificações estruturais e da Central passaram,
  em banco temporário isolado.
- `app/console/check_core.php`: Core íntegro, 21 tabelas essenciais e migrações conferidas.

Referência para a consulta de privilégios e seus limites:
[MySQL 8.0 — SHOW GRANTS](https://dev.mysql.com/doc/refman/8.0/en/show-grants.html).

## Atualização posterior

Este documento registra o diagnóstico inicial. A separação de runtime, provisionamento, manutenção e integrações foi aplicada localmente depois desta análise. O estado e os limites atuais estão em [core-runtime-roles.md](core-runtime-roles.md).
