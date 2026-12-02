# Agenda do Futebol

Addon de Competições e Partidas. Não possui tabelas próprias: consulta os mesmos jogos e reaproveita os formulários, validações e endpoints de Partidas. Instalar com Competições/Partidas presentes. Grátis lista somente Amistoso; Start inclui as competições do time. Apenas administradores acessam a Agenda.

Lista paginada (12 por página) com filtros por competição e situação: agendada, em andamento e revisão. Criar direciona ao formulário existente após escolher a competição. Editar/excluir são oferecidos apenas para agendamentos; vínculos financeiros impedem exclusão. Conferência e cancelamento preservam os fluxos existentes. Próxima partida de cada competição é informativa; a ordem global para iniciar permanece em Partidas.

Agendamentos não têm teto fixo de quatro. Uma política opcional matches_scheduled_per_competition pode definir limite por competição (0 significa sem limite específico). Preparações continuam limitadas a quatro e há apenas um jogo em andamento. Sem alterações de plano ou dados na instalação.

## Preparar na Agenda; iniciar em Partidas (0.2.0)

A Agenda usa faixas com identificação destacada da competição, data/local e botão de preparar/continuar/revisar. Editar e excluir permanecem em Ações. Partidas não lista agendamentos nem rascunhos: mostra somente a primeira escalação confirmada por data/id, com o botão de iniciar, ou a partida em andamento. Agendamentos sem confirmação não bloqueiam a escolha entre as partidas prontas. Continua permitido preparar quatro escalações, e somente um jogo pode estar em andamento.

## Categorias e histórico centralizado (0.3.0)

Criar partida oferece somente Amistoso, Treino e Campeonato, conforme o plano e a disponibilidade de treino. Cada opção aponta ao cadastro aberto do tipo: campeonato ativo mais recente (rascunho quando não há ativo), Amistoso/Treino permanentes quando disponíveis. Tipos antigos não são oferecidos para novos agendamentos.

O filtro da Agenda usa os mesmos três tipos e permite consultar também competições encerradas. Finalizadas reúne resultados conferidos de todas as competições, ordenados do mais recente ao mais antigo, com placar e detalhes. Links recebidos com competition_id continuam filtrando uma competição específica.

Treino agora usa criacao e encerramento explicitos: a Agenda seleciona o treino aberto mais recente e deixa de priorizar o cadastro antigo chamado Treino. Apos finalizar, crie um novo treino em Competicoes para voltar a agendar nessa categoria.


## Finalizadas das competições abertas

A aba Finalizadas mostra somente partidas de competições em rascunho ou ativas. Ao encerrar uma competição, seus resultados deixam a listagem, o contador e a paginação da Agenda e permanecem no histórico da competição. O link Ver histórico de competições respeita o tipo selecionado e o plano. Agendamentos, partidas ao vivo e conferências não são ocultados por este filtro. Nenhum dado é movido ou excluído.
