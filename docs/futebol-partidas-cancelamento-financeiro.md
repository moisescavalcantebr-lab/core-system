# Cancelamento de partida e regularização financeira

Implementado, validado e publicado em 02/11/2026 junto com o encerramento de ciclo dos jogadores.

## Partida

Cancelar com justificativa está disponível para partidas agendadas, ao vivo e em conferência, pela Agenda, detalhes e menu do jogo ao vivo. Não depende de cobranças quitadas. O cancelamento muda somente o estado esportivo, preserva participantes e movimentações e libera o acompanhamento ativo. Resultado já finalizado exige o fluxo de revisão do resultado. Reagendar continua mantendo a mesma identidade e os pagamentos; não cria outra cobrança.

Uma tentativa de excluir agendamento com presença, histórico ou vínculo financeiro encaminha para cancelar. Somente agendamento sem histórico relevante pode ser apagado fisicamente. Atualizar a escalação não apaga confirmações nem os campos financeiros legados e não exige pagamentos resolvidos.

O cancelamento e os pagamentos usam a mesma ordem de bloqueios: agenda quando aplicável, mutex financeiro e partida. Revisão de versão, ADMIN ativo, POST e CSRF são exigidos.

## Financeiro

O menu **Partidas canceladas** mostra prévia por partida com cobranças, crédito a devolver, valores restantes a cancelar e comprovantes em análise. O admin/financeiro confere os valores e confirma explicitamente. A prévia tem hash; valores alterados exigem reabrir. A operação é transacional, auditada e idempotente.

- Crédito utilizado: cancela a aplicação original e devolve disponibilidade ao mesmo dono, sem entrada/saída de caixa.
- Cobranças restantes: cancela a obrigação, mantendo histórico e valor original.
- Recebimento direto legado: converte o valor realmente recebido e ainda não devolvido em crédito do pagador identificado, vinculado ao lançamento original, sem criar nova entrada de caixa. Devoluções anteriores em dinheiro são descontadas. Recebimentos com pagador externo exigem conferência manual e não são convertidos automaticamente em saldo de outro jogador.
- Lançamentos de recebimento previstos do jogador: cancelados na regularização.
- Comprovantes aguardando: continuam disponíveis. Se confirmados depois, o depósito inteiro vira crédito; nunca quita partida cancelada. Não são aprovados automaticamente.

Uma quantia convertida de recebimento legado para crédito deixa de ser elegível para devolução direta do mesmo pagamento. A devolução por Pix passa pelo saque do crédito, evitando devolver duas vezes.

Não foram criadas novas permissões nem vínculos entre admin e jogador. Foram usadas as permissões financeiras que já existiam.

## Painel e cobranças

Cobranças de partida cancelada não entram no total exigível nem em listas para WhatsApp. O jogador vê essas cobranças separadas, em revisão, sem botão de pagamento. A consulta histórica continua disponível. O crédito utilizado ainda fica indisponível até a regularização ser confirmada. Outras cobranças do jogador permanecem exigíveis. A exclusão de jogador continua impedida enquanto houver cobrança de partida cancelada aguardando regularização.

## Validação

- `football_start_dashboard_test.php`, incluindo `football_match_cancellation_cases.php`: exclusão segura, CSRF, cancelamento com cobranças, estornos parcial/integral/legado (descontando devolução anterior), caixa preservado, rollback com falha injetada, reenvio sem duplicidade, comprovante tardio vira crédito e histórico esportivo preservado.
- `football_finance_test.php`: regressão financeira, saques, rateios, recebimentos e concorrência.
- `football_agenda_lifecycle_test.php`: ciclo esportivo, reagendamento e preservação financeira.
- `player_cycle_test.php`: bloqueios e encerramento seguro, migração de instalações anteriores, credenciais, histórico e recadastro.
- `football_match_cancellation_ui.cjs` e `football_player_finance_ui.cjs`: interfaces em 1280, 768, 390, 360 e 320 px, sem overflow.

Fontes, cópias instaladas e rotas da base Futebol e Sabia foram alinhadas. A alteração de banco é somente a já prevista no encerramento de jogadores: tabela de auditoria e estado terminal `archived`. A publicação não cancela partidas nem devolve valores automaticamente; os registros reais continuam aguardando ações explícitas da administração.

## Publicação de 02/11/2026

Backup privado: `/opt/private-core-update/match-finance-cycle-20261102-tUqoLi`. Pacote de 168 arquivos (28 novos), com hashes no servidor e Docker conferidos. Código e banco preservados antes da alteração. Migração aditiva e checagem financeira somente leitura passaram. Rotas anônimas exigem autenticação; configurações privadas permaneceram iguais. Serviços disponíveis, login HTTP 200 e nenhum erro fatal ou de sintaxe recente no PHP. Nenhum estorno ou encerramento de jogador foi executado automaticamente em dados reais.
