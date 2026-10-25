# Modulo Partidas

Modulo neutro para agenda e controle de partidas, confrontos ou eventos competitivos.

## Primeira versao

- Eventos/competicoes.
- Partidas com participantes A e B.
- Local, data, status e observacoes.
- Estrutura preparada para placar, resultados e escalacao.


## Agenda e preparacao do Amistoso gratis (0.3.0)

Criacao exige competicao: no Gratis, Amistoso externo. Novos amistosos sao sempre agendados, sem jogadores ou snapshot. A pagina Partidas e a agenda central, com referencia a competicao, adversario, data e local. Preparacao e confirmacao acontecem por POST com CSRF e permissao administrativa; Meu Time e copiado somente em Escalar time. Consultar o jogo nao o escala. Preparacao usa preparation_state (none/draft/confirmed), sem mudar o enum de status existente.

Uma trava de linha (match_agenda_mutex, id=1) serializa preparar, confirmar, atualizar escala, desfazer e iniciar. Somente uma partida pode estar em preparacao/confirmada ou em andamento. Confirmar exige titular e jogadores ativos; iniciar exige confirmacao. Editar jogadores invalida a confirmacao; partida iniciada nao permite alterar a escala por esses controladores. Atualizar a partir de Meu Time exige confirmacao da interface e substitui explicitamente titulares e reservas, em transacao; bloqueado se houver pagamentos vinculados. Desfazer preparacao preserva o agendamento e a ultima escala, mas libera a escolha de outro jogo.

Revisao e derivada, sem finalizar automaticamente: status scheduled e data anterior ao dia atual em America/Sao_Paulo. Horario ultrapassado no mesmo dia nao vence o jogo. Revisoes nao bloqueiam outra preparacao, permanecem listadas e admitem reagendamento (voltando sem preparacao ativa) ou finalizacao com os dois placares informados. Nao sao apagadas ou canceladas como atalho. Partidas live nunca entram em revisao apenas pela data. Finalizadas seguem para o historico da competicao. Limite de agendamentos do plano permanece existente.

Migracao aditiva: coluna preparation_state com padrao none e tabela singleton de trava. Escalacoes e resultados anteriores sao preservados; registros antigos exigem preparar/confirmar explicitamente, reaproveitando a copia existente, e so sao substituidos pelo comando de atualizar. Codigo e schema sao sincronizados no catalogo, base e projeto local. Backup privado antes da migracao e conferencia de todas as linhas anteriores. Nao reverter para codigo que copie automaticamente escalacoes em partidas ainda sem preparo; preservar os estados e historicos. Treinos e campeonatos do Start conservam seu fluxo anterior. Nenhuma publicacao em producao nesta etapa.


### Organizacao das telas (0.3.1)

No Gratis, Partidas exibe somente a partida em andamento ou o aviso de que nao ha jogo iniciado. Agendamentos e revisoes ficam em Amistoso, com Criar partida e Ver partida. O detalhe dos jogos agendados/em andamento encaminha para lineup.php, que mostra dados e escala sem gravar ao abrir. Escalar time permanece uma acao explicita; confirmacao, exclusividade, revisao e inicio mantem as regras da agenda. Desfazer ou falhar uma preparacao retorna a competicao correspondente. A tela nova permite consultar um jogo em revisao ou bloqueado por outro, sem oferecer alteracao de escala. Historico finalizado preserva o detalhe anterior.

Campo de preparacao usa o mesmo padrao visual de Meu Time: gramado em faixas, contorno interno, pequenas areas, arcos e fichas com avatar/nome/posicao. Responsivo, campo primeiro e jogadores ao lado no computador, em sequencia no celular. Sem migracao ou alteracao de escala, resultado e financeiro nesta reorganizacao.


Partidas conserva o cartao original com adversarios, competicao, data/hora, local e Iniciar partida quando ha amistoso agendado com escalacao confirmada e sem revisao pendente. Rascunhos e jogos vencidos nao sao oferecidos para inicio. A tela de escalacao confirmada encaminha para Partidas; o acompanhamento em andamento permanece no mesmo lugar. Nenhum dado ou schema alterado neste ajuste.


## Placar gratis e conferencia final (0.4.0)

Amistoso Gratis usa somente placar no acompanhamento: controles grandes de gols, salvamento automatico e Encerrar jogo. Sem campo, cartoes ou painel reservado ao Start nessa tela. No celular, o cabecalho/rodape geral fica oculto apenas durante o acompanhamento; Menu oferece links rapidos e acesso ao menu completo existente, com opcao de fechar. Demais paginas e Start preservam sua navegacao.

Encerrar salva o placar provisorio, muda status de live para review, grava closed_at e libera imediatamente outra preparacao. Nao cria presencas, nao pontua jogadores e nao altera resultados definitivos ou classificacao. O Amistoso lista Aguardando conferencia separadamente de Revisao pendente por data vencida (scheduled e dia anterior). Jogo review nunca e tratado como agendamento vencido.

A conferencia permite corrigir o placar e selecionar os jogadores que realmente participaram, com titulares e reservas da escalacao salva previamente marcados na tela; basta desmarcar quem nao participou. Essa selecao inicial nao grava presencas ao abrir a pagina. Exige confirmacao explicita da lista, inclusive se nenhum participante puder ser informado. Finalizar grava presencas selecionadas como present/1.0 e demais como no_response/0.0, sem penalidade inferida. Somente entao status finished entra no historico e resumo. Guarda reviewed_at e reviewed_by_user_id. Datas vencidas podem ser reagendadas para hoje/em diante, excluidas sem resultado (se nao houver vinculos financeiros) ou conferidas/finalizadas se o jogo ocorreu. Jogo encerrado deve ser conferido e nao pode ser excluido como agendamento. Historico exibe no maximo quatro resultados, mantendo total e acesso a todas as finalizadas.

live_revision protege placares contra abas antigas. Salvamento, encerramento e conferencia compartilham a trava global da agenda; cliente serializa salvamentos e conclui o ultimo antes de encerrar. Falha de rede mostra erro e tentativa manual; conflito oferece reabrir a partida. Reenvio de encerramento/conferencia nao duplica participacao nem altera resultado ja finalizado. Falha de qualquer gravacao reverte toda a conferencia. Os controladores antigos do Gratis nao podem finalizar diretamente nem inferir presencas. Start conserva seu fluxo anterior nesta etapa.

Migracao: acrescentar valor review ao enum de matches.status e colunas live_revision (0), closed_at/reviewed_at/reviewed_by_user_id (NULL), sem converter jogos existentes ou recalcular participacoes historicas. Aplicar com backup privado completo e comparar todas as linhas anteriores. Codigo/schema devem permanecer compativeis com review no rollback; nao retirar o valor do enum enquanto houver jogos pendentes. Nenhuma publicacao em producao nesta etapa. Atualizar a pagina do placar depois da instalacao para carregar o novo controle de versao.

Reservas na preparacao externa: respeitam reserves_count de Meu Time. A selecao prioriza os disponiveis ja vinculados ao elenco e completa com jogadores ativos sem vaga em campo, incluindo cadastrados sem linha em team_roster; nao inclui titulares do segundo time. Escalacoes salvas nao mudam ao abrir ou alterar configuracoes: o comando explicito Atualizar a partir de Meu Time refaz a copia, sujeito aos bloqueios financeiros existentes.

## Organizacao visual do Start

Start reaproveita o campo e a apresentacao compacta do elenco ja usados no Gratis, com abas nos jogos externos e dois campos lado a lado no treino. O placar existente fica em dois paineis (controles e acoes), sem o bloco de espaco reservado para recursos futuros. Mantidos endpoints, regras de escalacao, distribuicao dos times, cartoes, inicio, finalizacao e presencas anteriores do Start. Nao implementa eventos por jogador, alternancia de modo placar/campo ou o fluxo de conferencia do Gratis no Start. Corrigida apenas a leitura do atributo action no salvamento do placar, pois os botoes action podem ocultar a propriedade do formulario. Nenhuma mudanca de plano, dados ou schema nesta etapa.


## Amistoso Start: preparacao, dois modos e conferencia

Amistosos externos compartilham o fluxo de agenda em todos os planos: criar apenas agenda, preparar explicitamente a copia de Meu Time, confirmar, conferir titulares/reservas em Partidas e iniciar. Dados de jogos e escalacoes anteriores sao preservados; um agendamento antigo conserva a copia existente e exige preparar/confirmar. Atualizar a partir de Meu Time continua sendo uma acao explicita. Datas vencidas e jogos encerrados ficam em revisao, liberando outra preparacao. O painel do Amistoso tem editar/excluir na agenda, inicio apenas em Partidas, revisoes separadas e quatro ultimos resultados. Campeonatos e treinos conservam os fluxos anteriores.

No Start/Plus, o Amistoso tem So placar e Placar e campo. O campo e as reservas usam a escalacao congelada da partida. Selecionar um jogador permite gol, amarelo ou vermelho; cartoes respeitam a preferencia de Meu Time. Os eventos e totais sao gravados atomicamente, com ator e revisao otimista. Um reenvio com revisao antiga nao duplica eventos. Desfazer preserva a linha e registra revoked_at/revoked_by_user_id, corrigindo o respectivo total. O placar manual pode conter gols nao atribuidos e gols do adversario, mas nao pode ser menor que os gols ativos atribuidos a jogadores. Eventos nao inferem substituicoes, minutos, expulsao automatica ou estatisticas retroativas.

Encerrar envia a review sem registrar presencas. A conferencia permite desfazer eventos incorretos, conferir o placar e selecionar os participantes; jogadores com eventos ativos precisam constar na lista. Apenas a confirmacao final envia o jogo ao historico e conta uma participacao por jogador selecionado. Apos finished nao se alteram eventos por esses endpoints. Resultados antigos nao recebem jogadores ou eventos inventados. O Gratis continua somente com placar, sem campo interativo/eventos/cartoes.

O ledger live_match_events e compartilhado com o addon legado placar_ao_vivo, sem criar um segundo registro de eventos: event_type passa a aceitar goal/yellow_card/red_card e recebe as colunas nullable de desfazer. Rotas legadas de placar e resultados encaminham amistosos ao fluxo atual. Instalacoes futuras recebem a tabela no schema de Partidas; em tabelas legadas a migracao e aditiva. Backup privado antes da aplicacao local e comparacao das tabelas existentes; nenhum deploy remoto nem alteracao de plano. Rollback: preservar o ledger, enum e colunas novas; nao remover registros ou retornar as rotas antigas que finalizam amistosos sem conferencia. Restaurar banco completo somente com avaliacao das gravacoes posteriores ao backup.
