# Exclusões com vínculos resolvidos

Implementado, validado e publicado em 02/11/2026 junto com o backup protegido, reset completo e restauração.

## Regras por entidade

- Jogador: inativação permite reativação; encerramento exige ausência de crédito a devolver, dívida, saque, depósito ou comprovante em análise. Mantém os IDs e histórico anteriores e libera somente as credenciais de acesso. A tela prévia agora identifica os registros e oferece links para resolvê-los.
- Partida agendada com histórico: primeiro cancelar. Partida ao vivo/em conferência: resolver o estado antes de excluir. Partida finalizada ou cancelada: exclusão esportiva permitida após resolver as pendências reais, com confirmação explícita.
- Competição: verifica cada partida pelo mesmo helper; mostra partida, jogador, cobrança ou comprovante impeditivo. A exclusão da competição finalizada é a exclusão do histórico dessa própria competição, sem um segundo fluxo.
- Financeiro: preserva cobranças, recebimentos, crédito, estornos, comprovantes, caixa e auditorias. Ter crédito disponível impede encerrar o jogador, mas não impede excluir uma partida já regularizada.

Pagamentos válidos de partidas realizadas não são estornados pela exclusão esportiva. Em partidas canceladas, a exclusão exige cobrança encerrada, crédito utilizado devolvido, recebimento antigo regularizado e comprovantes analisados. Cancelar uma cobrança sem ter recebido nada já basta para resolver aquele item; a mera presença de um vínculo antigo não mantém o bloqueio.

## Referências históricas

Nova tabela aditiva `finance_team_activity_archives`, declarada no módulo Financeiro do Time e no schema: guarda identificação do alvo financeiro, IDs originais da partida/competição, descrição, nome da competição, situação esportiva, data e administrador da exclusão. Não depende de FK para as entidades esportivas que serão removidas.

Sob a mesma transação, as referências resolvidas passam a ter `match_id=NULL` em `finance_team_activity_links`, preservando a descrição e o registro de origem no arquivo financeiro. Inclui cobranças e lançamentos do modelo antigo, além de rateios. Não apaga nem altera valores ou estados dos registros financeiros. O arquivo financeiro mostra a origem como registro esportivo excluído e evita links para uma partida inexistente.

A exclusão individual atualiza os números da competição restante. Arquivos de campeonato e treino são recalculados sem reabrir a competição nem mudar sua data original de encerramento. Esse recálculo permanece dentro da transação; uma falha reverte o conjunto.

## Concorrência e confirmação

Prévia de exclusão por GET, alteração somente por POST com CSRF e confirmação explícita. Prévia não autoriza uma exclusão futura sem revalidação. Agenda, mutex financeiro e linhas esportivas são bloqueados antes de conferir novamente as pendências. Falhas revertidas preservam tanto os registros esportivos quanto os vínculos e seus arquivos financeiros.

A migração aditiva é preparada antes da transação, aproveitando o schema já instalado do addon. Nenhuma operação de reinício em massa foi criada e nenhum dado real foi apagado nos testes. Para publicação futura, instalar o novo helper e o schema antes dos loaders e das rotas que passam a usá-los.

## Validação

- `football_start_dashboard_test.php` com `football_resolved_deletion_cases.php`: vínculo regularizado libera partida e competição; mensagem identifica cobrança/comprovante; confirmação e CSRF; comprovação pendente surgida depois da prévia bloqueia POST; falha no DELETE reverte desvinculação e arquivo; origem financeira permanece consultável; pagamento válido não é estornado; recálculo de arquivos de campeonato/treino e data original preservada.
- `player_cycle_test.php`: encerramento e recadastro, crédito/deposito/saque/comprovante impeditivos, transação e credenciais.
- `football_finance_test.php`: regressão financeira completa, pagamentos, créditos, saques, rateios e concorrência.
- `football_championship_test.php`: arquivo e exclusão do campeonato, rollback e preservação de outros registros. Uma expectativa antiga de endpoint de pagamento retirado foi atualizada para a recusa atual de uma conta administrativa na área do jogador; dados legados continuam iguais.
- `football_agenda_lifecycle_test.php`: cancelamento, reagendamento e ciclo esportivo.
- `football_deletion_flow_ui.cjs`: telas de partida, competição e jogador, bloqueios acessíveis e confirmação obrigatória em 1280/768/390/360/320, sem overflow.

Fontes, instalação e rotas da base Futebol e Sabia alinhadas e verificadas pelo Docker. Publicação pendente por decisão do usuário; nenhum acesso ao servidor nesta etapa.

Publicado na entrega conjunta `/opt/private-core-update/football-data-reset-20261102-U1CqXS`, com backup de código, projeto e Core, validação de hashes e serviços saudáveis.
