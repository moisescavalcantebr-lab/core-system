# Agenda do Futebol

Addon de Competições e Partidas. Não possui tabelas próprias: consulta os mesmos jogos e reaproveita os formulários, validações e endpoints de Partidas. Instalar com Competições/Partidas presentes. Grátis lista somente Amistoso; Start inclui as competições do time. Apenas administradores acessam a Agenda.

Lista paginada (12 por página) com filtros por competição e situação: agendada, em andamento e revisão. Criar direciona ao formulário existente após escolher a competição. Editar/excluir são oferecidos apenas para agendamentos; vínculos financeiros impedem exclusão. Conferência e cancelamento preservam os fluxos existentes. Próxima partida de cada competição é informativa; a ordem global para iniciar permanece em Partidas.

Agendamentos não têm teto fixo de quatro. Uma política opcional matches_scheduled_per_competition pode definir limite por competição (0 significa sem limite específico). Preparações continuam limitadas a quatro e há apenas um jogo em andamento. Sem alterações de plano ou dados na instalação.

## Preparar na Agenda; iniciar em Partidas (0.2.0)

A Agenda usa faixas com identificação destacada da competição, data/local e botão de preparar/continuar/revisar. Editar e excluir permanecem em Ações. Partidas não lista agendamentos nem rascunhos: mostra somente a primeira escalação confirmada por data/id, com o botão de iniciar, ou a partida em andamento. Agendamentos sem confirmação não bloqueiam a escolha entre as partidas prontas. Continua permitido preparar quatro escalações, e somente um jogo pode estar em andamento.
