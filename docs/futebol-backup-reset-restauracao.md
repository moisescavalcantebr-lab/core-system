> Atualização publicada em 02/11/2026: o recurso foi extraído de Meu Time para **Sistema → Backup do projeto**, compartilhado pelas bases. Consulte `docs/backup-sistema-projetos.md`. Migração publicada no servidor, com dados existentes preservados.

# Backup protegido, reset completo e restauração do Futebol

Implementado e testado em 02/11/2026. Publicado em conjunto com as exclusões de vínculos resolvidos.

## Uso

Configurações oferece **Backup e reinício**, disponível somente ao administrador responsável cadastrado no Core. Cada operação exige a senha atual. Reset e restauração exigem três avisos confirmados, digitação de uma frase específica e prévia ainda válida. É possível continuar sem baixar um backup, após reconhecer essa escolha. Pendências financeiras são apresentadas e não impedem o reset completo autorizado.

O reset limpa jogadores e demais acessos não administrativos, participantes, dados de Meu Time, escalações, partidas, competições, regras, classificações, históricos esportivos e todo o financeiro do projeto ligado aos jogadores. Catálogos padrão e Meu Time são recriados. Administração, nome/tema/logo do projeto, modo de integração financeira, plano, vínculo com o Core e carteira entre admin e Core permanecem intactos. O reset não devolve dinheiro nem efetua pagamentos. Nenhuma rotina de reset parcial foi criada.

## Backup e responsável

O arquivo `.futebol` contém somente dados do banco, sem SQL executável fornecido pelo usuário e sem credenciais administrativas ou de banco. Dados são compactados e cifrados com AES-256-GCM, nonce aleatório e autenticação do conteúdo. O responsável tem identificador aleatório estável no Core, independente do arquivo que será apagado. O vínculo inicial é conferido com o registro do projeto no Core, seu caminho/slug/banco e o admin ativo de e-mail correspondente; depois fica preso ao ID da conta administrativa e à identidade do responsável. Mudança de responsável exige resolução no Core; transferência para outro admin não está implementada.

O mesmo responsável pode importar para outro projeto compatível desse Core, preservando a administração e identidade do destino. Outro responsável, arquivo alterado, formato desconhecido e estrutura de módulos diferente são recusados. IDs administrativos do destino não são sobrescritos. IDs de acesso dos jogadores são remapeados na restauração para evitar colisões e reutilização de sessões antigas; seus vínculos de banco são remapeados conjuntamente. Convites de cadastro ainda não usados são revogados e tokens antigos de recuperação de senha não retornam.

A chave mestra fica em `storage/private/football_data/master.key`, fora dos dados exportados e do reset, com arquivo 0600, diretório 0700 e bloqueio HTTP adicional. Ela e as tabelas `football_data_owners`/`football_data_bindings` precisam ser preservadas nos backups operacionais do servidor/Core. O arquivo do usuário não é um pacote de migração independente para outro Core sem essa chave e identidade.

Fotos e comprovantes físicos não entram no backup do banco e não são apagados pelo reset. A restauração no mesmo projeto encontra seus arquivos preservados. Em outro projeto, arquivos físicos precisam de migração separada e a tela informa essa limitação.

## Integridade

Prévia com quantidades por tabela e valores de caixa, crédito, cobranças e saques. A restauração apresenta a origem e os valores do backup antes de substituir os dados atuais. A ferramenta não mescla bancos.

Todas as alterações de dados são transacionais e respeitam a ordem das FKs, sem desativá-las e sem TRUNCATE/reset de contadores. Migrações de estrutura acontecem antes da transação. Falha na restauração ou na auditoria reverte o conjunto. Chave única de confirmação impede repetição de uma operação concluída. Prévia alterada exige nova conferência. Estruturas de módulos desconhecidas são recusadas em vez de serem deixadas para trás silenciosamente. Limites de 16 MiB de dados e 50 mil registros evitam operações sem limite; volumes maiores pedem backup assistido.

O bootstrap da base Futebol e Sabia usa um bloqueio compartilhado por solicitação. Manutenção adquire bloqueio exclusivo, impedindo concorrência com solicitações do mesmo projeto, e também usa os bloqueios de perfis, agenda e financeiro. A auditoria protegida `football_data_audit` mantém um registro da operação fora da limpeza. Sua geração invalida sessões do ciclo anterior. O responsável que confirma mantém sua sessão e recebe um novo CSRF; outras sessões precisam entrar novamente.

## Testes

`football_project_data_test.php` utiliza quatro bancos descartáveis. Valida criptografia, adulteração/SQL falso, recusa de outro responsável/admin/jogador, reset com crédito/dívida/saque/depósito pendentes, preservação do admin e carteira do Core, restauração, importação em outro projeto do mesmo responsável com colisão do ID do admin, prévia vencida, manutenção concorrente, rollback com falha injetada, controladores de reset/restauração com confirmações, valores recuperados e invalidação de sessões antigas.

`football_project_data_ui.cjs` verifica as telas atual e de importação em 1280/768/390/360/320, campos de senha, três confirmações e ausência de overflow. Regressões de `football_start_dashboard_test.php` e `football_finance_test.php` passaram, incluindo as exclusões com vínculos resolvidos. Os arquivos PHP e os hashes das cópias do Docker foram conferidos.

Os testes não usaram registros reais. A publicação prepara apenas metadados e a chave privada; não executa reset ou restauração no projeto real. O admin fará o teste pela tela após baixar o backup, se desejar.

## Publicação de 02/11/2026

Release e backups privados: `/opt/private-core-update/football-data-reset-20261102-U1CqXS`. Foram publicados 124 arquivos (30 novos), com hashes do servidor e Docker conferidos. Código, banco do projeto e banco do Core preservados antes da ativação. Migração apenas de metadados, chave privada mantida com permissões verificadas para o PHP, acesso HTTP sem exposição da chave e rotas anônimas exigindo autenticação. Configurações privadas permaneceram iguais. Serviços saudáveis e sem erro fatal ou de sintaxe recente. Nenhum reset ou restauração real foi executado pelo agente; testes destrutivos ocorreram apenas em bancos descartáveis. O responsável realizará a confirmação pela interface.
