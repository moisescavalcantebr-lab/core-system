# Encerramento de ciclo do jogador

Implementado e publicado em 02/11/2026, na entrega conjunta de cancelamento de partidas e regularização financeira.

## Estados e identidade

Inativo continua sendo o mesmo jogador e pode ser reativado. Excluir exige inativação prévia e converte o cadastro em `archived`, que é terminal. Não é executado DELETE de jogador, usuário, participante, presença, cobrança, movimento ou comprovante. Nome/apelido e identificadores históricos permanecem; contato, nascimento, foto vinculada, observações e campos atuais de elenco são limpos do cadastro operacional. Não há limpeza física de arquivos históricos compartilhados.

A conta PLAYER ou FINANCE antiga permanece com o mesmo ID, para preservar autoria e depósitos, porém recebe usuário/e-mail técnico aleatório, senha aleatória e status inativo. O login original fica livre. ADMIN ou conta com múltiplos jogadores exige regularização antes do encerramento. Sessões de usuários inativos passam a ser recusadas pelo helper de autenticação da base Futebol e do Sabia.

Um novo cadastro público com o mesmo nome, WhatsApp e usuário passa pela conferência habitual e recebe novos IDs de usuário, participante e jogador, sem transferência de histórico, crédito ou pendência. Reutilizar o histórico significa reativar um cadastro apenas inativo; um ciclo encerrado não é reativado.

## Conferência financeira

Dentro do mutex financeiro e da transação, a exclusão verifica: cobranças abertas com restante positivo; crédito bruto diferente de zero (inclusive inconsistências negativas); saques pendentes/aprovados; lançamentos pendentes identificados pelo jogador; depósitos pendentes vinculados à conta; comprovantes aguardando análise do fluxo anterior, mesmo em cobranças já canceladas.

Qualquer impeditivo mantém o cadastro intacto e informa os motivos. Não há baixa automática, saque, cancelamento ou ajuste de caixa. Falha no registro de encerramento reverte conjuntamente as mudanças de jogador, participante e credenciais.

Rotas antigas de edição e reativação usam o mesmo bloqueio de perfis/cadastros e recusam `archived`. Novas cobranças, créditos, transferências e lançamentos financeiros recusam esse destinatário, com revalidação sob o mutex para formulários antigos. As listas operacionais excluem encerrados; o histórico financeiro permite consultá-los explicitamente.

## Consulta

Jogadores Inativos oferece **Cadastros encerrados**, com nome, data, consulta do cadastro e histórico financeiro por ID. O perfil encerrado é somente leitura. Os vínculos de presença e eventos esportivos permanecem no jogador original.

## Instalação e publicação futura

`modules/jogadores/database/lifecycle.sql` cria apenas `player_cycle_closures`, com jogador, administrador, data e nome histórico. O schema novo contém a tabela e o estado terminal. Em instalações anteriores, `playerCycleEnsureSchema` acrescenta o estado ao enum antes de abrir a transação e cria a tabela. O módulo declara a nova tabela em seus metadados. A expansão do enum não apaga valores existentes e não converte cadastros antigos automaticamente.

Fontes, instalação e rotas da base Futebol e do projeto Sabia foram sincronizadas. O helper de autenticação também foi alinhado entre base e projeto. Não foram modificados registros reais no banco local ou no servidor. Testes utilizam bancos descartáveis. Migração e backup devem compor a próxima publicação conjunta; nenhum serviço foi reiniciado.

Cadastros que já foram fisicamente excluídos pelo fluxo antigo não podem ter o histórico reconstruído automaticamente. Se houver contas órfãs bloqueando recadastro no servidor, conferir os vínculos por IDs e cópias de segurança antes de qualquer reparação; não associar registros somente pelo nome ou telefone.

## Validação

- `player_cycle_test.php`: impeditivos financeiros atuais e legados, perfis administrativos, rollback de credenciais, migração de enum antigo, repetição idempotente, presença com FK preservada, comprovantes preservados, recadastro com IDs novos e saldo/dívida zero, cobrança com referência antiga recusada, depósito concorrente, rotas antigas, sessão FINANCE inativa, inativação/reativação normal e encerramento sem login.
- `player_registration_test.php`: aprovação, cadastro público, convites, limite/camisa, idempotência e rollback.
- `football_finance_test.php`: regressão completa de crédito, pagamentos parciais, saques, rateios e concorrência.

## Publicação de 02/11/2026

Backup privado: `/opt/private-core-update/match-finance-cycle-20261102-tUqoLi`. Pacote de 168 arquivos (28 novos), com hashes no servidor e Docker conferidos. Código e banco preservados antes da alteração. Migração aditiva e checagem financeira somente leitura passaram. Rotas anônimas exigem autenticação; configurações privadas permaneceram iguais. Serviços disponíveis, login HTTP 200 e nenhum erro fatal ou de sintaxe recente no PHP. Nenhum estorno ou encerramento de jogador foi executado automaticamente em dados reais.
