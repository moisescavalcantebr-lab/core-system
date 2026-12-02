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


## Agenda central e Amistoso simples (0.6.0)

Os agendamentos ficam na coluna central da propria competicao, mantendo metricas e historico nas laterais. Nao ha pagina Agenda no menu. Partidas seleciona a proxima partida global por data/hora/id, independentemente de ja estar preparada, e apresenta um card compacto para preparar/continuar ou, quando confirmada, conferir titulares/reservas e iniciar. Criacao continua dentro da competicao. Apenas uma preparacao/jogo em andamento; pendencias e retornos ficam na competicao correspondente. agenda.php somente redireciona marcadores antigos.

Amistoso usa somente Time 1 e reservas, com placar simples no Gratis e Start. Campo interativo e novas atribuicoes de gols/cartoes por jogador nao fazem parte do Amistoso. Cartoes agregados no Start continuam conforme configuracao; Gratis nao recebe controles de cartoes. Eventos ja registrados no ledger sao preservados e podem ser conferidos/desfeitos na revisao, mantendo a auditoria. Os recursos das demais competicoes nao foram ampliados nesta etapa.

Criacao e edicao verificam pelo menos duas horas entre inicios, em todas as competicoes do projeto, sob a mesma trava de agenda. Duas horas nao limitam a duracao real. Conflitos antigos nao sao corrigidos automaticamente. O limite de quantidade do plano foi mantido.

Cada partida registra started_at ao iniciar realmente. Agendamentos com 24 horas completas desde match_date e jogos ao vivo com 24 horas desde started_at vao a review, sem pontos, presencas ou resultado validado. Horarios de agenda e started_at sao tratados em America/Sao_Paulo. Jogos antigos em andamento sem inicio real conhecido recebem uma carencia de 24 horas a partir da migracao, sem inventar um inicio retroativo. A rotina preserva placar, cartoes, escalacao e vinculos financeiros, incrementa a revisao para rejeitar abas antigas e registra timeout_scheduled/timeout_live e log. Apenas conferir e finalizar gera historico/participacao; encerrar manualmente tambem libera a proxima partida antes da conferencia.

Na revisao, jogos nao iniciados podem ser reagendados (nova preparacao explicita). Cancelamento exige justificativa e registra responsavel/data, sem apagar o jogo nem estornar pagamentos. A listagem de resultados continua limitada aos quatro ultimos, mantendo o total. Atualizacao da classificacao interna participa da mesma transacao da conferencia.

### Rotina automatica local

O CLI cron/football_agenda.php SLUG verifica apenas o banco daquele projeto e pode rodar em cron a cada minuto. Recusa acesso HTTP e slug invalido. --watch e opcional para execucao continua, com trava de processo. As paginas e endpoints tambem verificam prazos, para recuperar execucoes perdidas.

No Windows com Docker Desktop: scripts/futebol-agenda-local.ps1 -ProjectSlug sabia-fc -InstallTask instala a tarefa Core-Futebol-Agenda-Local-sabia-fc, no usuario atual e a cada minuto. A tarefa usa exclusivamente o contexto desktop-linux com endpoint local npipe e nao acessa SSH. Executa sem console usando scripts/futebol-agenda-local.vbs via wscript.exe; o PowerShell nasce oculto e os subprocessos Docker usam CreateNoWindow com saidas redirecionadas. Isso evita o flash de janelas a cada minuto. Mantem execucao sem senha armazenada, durante a sessao do Windows. Com computador/Docker desligado, a verificacao e recuperada ao voltar. Remocao: Unregister-ScheduledTask -TaskName Core-Futebol-Agenda-Local-sabia-fc -Confirm:$false.

Producao: nao instalada nem alterada. Na futura publicacao autorizada, configurar no host um cron com docker exec app_php php /var/www/html/cron/football_agenda.php SLUG a cada minuto; nao depender de --watch sem gerenciador. Migracao aditiva inclui started_at/review_source/cancellation_reason/canceled_at/canceled_by_user_id e match_lifecycle_logs. Preservar essas colunas/tabela no rollback. Codigo antigo que finaliza direto ou revive jogos nao deve substituir os guards atuais. Restauracao integral de backup requer avaliar gravacoes posteriores.

### Simplificacao de navegacao (0.6.1)

Os agendamentos permanecem exclusivamente na pagina de cada competicao, na coluna central, com metricas a esquerda e historico a direita. Removido o card intermediario de agenda e o item Agenda do menu. Partidas mantem a escolha global cronologica e um unico card compacto para preparar/continuar/iniciar, com link para a competicao. Pendencias e retornos de conferencia ficam na propria competicao. agenda.php somente redireciona links antigos. A ordenacao global, intervalo de duas horas e rotina de revisao de 24 horas continuam sem alteracao; nao ha migracao de dados nesta simplificacao.

## Campeonato no fluxo de partidas (0.7.0)

Campeonatos externos compartilham com o Amistoso o agendamento sem copia, preparo explicito do Time 1 e reservas, confirmacao, inicio em Partidas e encerramento para conferencia. Criacao agenda apenas; editar corrige adversario, rodada/fase, data e local sem placar. Escalacoes antigas sao reaproveitadas, e pagamentos continuam impedindo refresh que substituiria confirmacoes. O Gratis permanece restrito ao Amistoso. Treinos conservam o fluxo anterior e suas duas formacoes.

Reaproveitado para Campeonato o controle existente de So placar / Placar e campo, sem nova tabela de eventos. Gols e cartoes por titular ou reserva atualizam os totais com revisao otimista e transacao; desfazer preserva o registro. Cartoes do Campeonato nao dependem da preferencia de ocultar cartoes do Amistoso. Inputs agregados acompanham os eventos para evitar enviar um total antigo ao encerrar. Eventos incorretos podem ser desfeitos na conferencia; jogadores com eventos ativos precisam constar como participantes. Apenas resultados finalizados entram em pontos, gols, cartoes e quatro ultimos resultados do painel. Posicao oficial continua informada manualmente; nao se calcula tabela dos adversarios nem artilharia ou suspensoes nesta etapa.

Atualizacao de codigo sem conversao de resultados, reset de escalacoes ou novos schemas. Backup privado antes de instalar localmente. Rotina local de 24h, intervalo de duas horas, fila cronologica global, integridade financeira e protecao contra rotas antigas mantidos. Para rollback, preservar o ledger e estados de revisao; nao reabrir atalhos antigos de finalizacao direta.

## Preparacoes paralelas (0.8.0)

Permitidas ate quatro partidas agendadas em preparacao (rascunho ou confirmada), com escalações independentes. Preparar, atualizar, confirmar e editar nao dependem de ser a primeira partida e podem ocorrer enquanto outro jogo esta em andamento. O limite de quatro e validado sob a trava global, inclusive em requisicoes concorrentes; partidas ja preparadas continuam editaveis quando o limite foi atingido.

O inicio permanece exclusivo e cronologico: so a proxima partida confirmada pode iniciar, e e preciso encerrar a partida ao vivo antes de iniciar outra. Partidas exibe o destaque proximo e ate tres outros agendamentos; durante o jogo, a tela de acompanhamento nao exibe a preparacao das proximas partidas. Nenhuma escalação foi desfeita automaticamente. Expiracao de 24h, intervalo de duas horas e conferencia antes do historico preservados. Atualizacao somente de codigo, sem migracao de dados.

No Campeonato, So placar usa a apresentacao simples do Gratis: placar e encerramento, sem totais/controles de cartoes visiveis. Esses controles permanecem no modo Placar e campo, sem alterar eventos ou dados salvos ao trocar de visualizacao.

## Addon Agenda (0.9.0)

Instalado agenda_futebol como addon de Competições/Partidas, com menu próprio e sem tabelas novas. Lista paginada e filtrada reúne agendamentos, jogos ao vivo e conferências; editar/excluir saem do painel da competição. A competição apresenta somente sua próxima partida no card central, sem ações, e mantém métricas e histórico. Partidas preserva a ordem global e as quatro preparações.

Retirado teto global fixo de quatro agendamentos. Política opcional matches_scheduled_per_competition limita por competição, padrão 0 (sem teto específico). Criação e reagendamento conferem essa política sob a trava existente. Rotas de manutenção retornam à Agenda quando instalada, com fallback para a competição em instalações sem addon. agenda.php antigo redireciona à nova Agenda. Não há mudança de plano ou migração de dados.

## Primeira partida pronta (0.10.0)

Removida a lista secundária de agendamentos de Partidas. Preparação fica no addon Agenda. A escolha para iniciar e sua validação no servidor usam matchAgendaNextReady: primeira confirmada por data/id, ignorando rascunhos anteriores, preservando o fluxo legado de tipos ainda não adaptados (Treino). A tela vazia direciona à Agenda. Prévia da escalação confirmada e exclusividade de jogo em andamento preservadas. Sem alterações automáticas nos registros ou escalações.

## Cobranças centralizadas no Financeiro

Os formulários de criar/editar partida não possuem valor financeiro. A criação ignora match_fee recebido por POST e grava zero; a edição não atualiza essa coluna, preservando registros anteriores. A coluna e os pagamentos históricos não são apagados.

A área do jogador não oferece o botão antigo de pagar e não identifica ausência de cobrança como partida grátis. Pagamentos antigos confirmados permanecem visíveis como registros anteriores. Confirmar presença não exige pagamento pela rotina antiga; as validações esportivas de escalação do campeonato/amistoso permanecem iguais. O endpoint partidas_pay.php é mantido somente para compatibilidade, com autenticação e CSRF: informa a desativação e não cria lançamentos ou movimenta saldo.

Cobranças individuais, rateios, créditos, comprovantes e pagamentos continuam no Financeiro, vinculados à partida pelos mecanismos existentes.

## Placar e campo simplificado

O Campeonato registra gols/cartões por jogador e mostra apenas o último evento ativo com opção de desfazer. Durante o jogo, o servidor aceita desfazer somente o último evento ativo; na conferência, os registros continuam disponíveis para correção. Eventos revogados permanecem armazenados. A resposta JSON ao vivo traz somente o último evento, evitando crescimento da tela.

Reservas usam duas colunas. Quando o campeonato permite cartões, dois indicadores do Meu Time aparecem abaixo das reservas. Não há formulário de cartões do adversário nem ajuste agregado manual no Campeonato: cada evento do jogador incrementa o contador da equipe uma vez. O modo Só placar permanece simples. Não há substituições nesta etapa.

## Escolha de reservas na partida

Meu Time configura a quantidade de reservas (0 a 8) e organiza a formação. Os bancos padrão são definidos em Meu Time, separados por formação, e copiados ao preparar a partida.

Na escalação externa, Titulares, Reservas selecionados e Disponíveis ficam separados, inclusive quando um grupo está vazio. Colocar no campo exige uma vaga compatível e respeita a posição escolhida; sem vaga, preserva a seleção anterior. Colocar no banco respeita o limite configurado, libera a vaga de titular e não altera Meu Time. Retirar da convocação devolve o jogador aos disponíveis. Somente os reservas escolhidos são carregados ao preparar ou atualizar a partir de Meu Time, sem completar vagas automaticamente.

As escolhas usam a trava e a transação da preparação, voltam a escalação confirmada para rascunho e ficam bloqueadas após iniciar o jogo. Confirmações existentes preservam dados e vínculos financeiros. Treinos carregam os dois times com seus respectivos bancos.

## Lista compacta da escalação

O elenco externo usa linhas com avatar, nome, posição e o botão Escalar/Ações. Os controles ficam recolhidos por jogador; Colocar no campo abre a escolha de posição, enquanto banco, retirada e ausência seguem os mesmos endpoints e validações. Apenas um jogador fica aberto por vez, Escape fecha as ações e trocar de aba recolhe a seleção. As abas usam Titulares, Banco, Disponíveis e Fora; não há selo Pendente repetido. O limite continua em Configurar Time, sem atalho ou configuração duplicada no elenco da partida.

## Treino no fluxo de preparação

A tela de acompanhamento é única, sem alternância entre Só placar e Placar e campo. Amistoso exibe somente placar e encerramento; Treino e Campeonato exibem automaticamente seus campos, bancos e controles por jogador junto ao placar. A disposição e as configurações atuais dos campos são preservadas nesta unificação. Nenhum resultado ou registro anterior é alterado.

O acompanhamento do Treino usa placar compacto e dois campos maiores em colunas iguais. Em telas largas, os dois bancos ficam entre os campos, separados pelos próprios cards de cada time, sem linha central adicional. Os reservas usam avatares de 36px e ficam sem borda individual; a seleção mantém seu destaque. Em telas menores, ficam abaixo de cada campo; no celular, os times ficam empilhados. A coluna lateral de registros é substituída por uma faixa permanente entre o placar e os campos, no fluxo da página. Sem seleção, mostra orientação e ações desativadas; ao selecionar titular ou reserva, mostra nome/time, Gol e cartões habilitados. O × ou Escape limpa a seleção e desativa as ações sem esconder a faixa. O último registro e Desfazer ficam em uma faixa abaixo dos times. Estilos restritos ao Treino preservam o Campeonato e o Amistoso; regras de registro, revisão e encerramento permanecem iguais.

No acompanhamento do Treino, Placar e campo compartilha o padrão do Campeonato: dois campos, bancos separados em duas colunas, indicadores de cartões por lado, seleção de titular/reserva, registrar gol/cartão e último registro com opção de desfazer. O servidor obtém o lado pela escalação salva, ignora o lado enviado pelo cliente e atualiza o contador correspondente. Cartões seguem a preferência existente de Meu Time. O placar de cada lado não pode ficar abaixo de seus gols por jogador e a conferência exige todos os participantes com eventos ativos, inclusive reservas. Durante o jogo, somente o último evento ativo dos dois lados pode ser desfeito; na conferência, registros anteriores podem ser corrigidos. A revisão otimista e a trava global permanecem. O Amistoso continua com seu placar simples. Não há conversão ou exclusão dos registros anteriores.

Ocultar x fica em cada campo editável e esconde somente os botões de retirada. O menu Autoescalar da preparação permite completar ou remover titulares e banco desta partida, com Time 1, Time 2 ou ambos no Treino e Meu Time em Amistoso/Campeonato. A autoescalação preserva escolhas existentes e usa posições primárias exatas nas vagas do snapshot; jogadores sem posição compatível e os marcados Fora são ignorados. Excedentes de uma posição preenchida podem ir para o banco até o limite de cada lado. Nos dois times, a distribuição prioriza quantidades iguais. A remoção devolve os jogadores aos disponíveis e preserva confirmações, pagamentos e vínculos financeiros. As duas ações usam a trava da preparação, exigem confirmação novamente e ficam bloqueadas após iniciar. Meu Time e o snapshot do campo não são alterados.

A preparação acompanha a apresentação do Campeonato: dois campos iguais à esquerda e elenco compacto à direita no desktop. Os bancos ficam na aba Banco, com dois botões para escolher Time 1 ou Time 2 e sem repetir avatares ao lado dos campos nesta tela. Titulares, Banco, Disponíveis e Fora mostram contagens; o filtro de time afeta os convocados, enquanto disponíveis e fora continuam globais. Os disponíveis excluem todos os jogadores que já estejam no campo ou banco de qualquer time. As ações de um disponível usam o time selecionado como destino inicial. Os dois campos seguem o mesmo tamanho do Campeonato. No celular, Ver campos abre a formação dos dois lados. A prévia confirmada e o acompanhamento ao vivo mantêm seus bancos separados. A alteração é de apresentação, sem modificar a escalação ou Meu Time.

Agendar → preparar → ajustar os dois times e bancos → confirmar → iniciar em Partidas → encerrar → conferir participantes e placar → histórico. O treino passa a usar o mesmo controle de agenda do Campeonato/Amistoso: criar não copia jogadores nem aceita resultado; preparar copia as duas formações e os respectivos bancos de Meu Time. Atualizar a partir de Meu Time substitui somente a escalação desta partida e continua bloqueado por pagamentos vinculados.

Dois campos iguais e bancos separados aparecem na preparação, na prévia confirmada e no modo Placar e campo. O elenco compacto é agrupado por time, disponíveis e fora. Cada jogador pode mudar de time, posição ou banco; campo exige vaga compatível e banco respeita o limite de cada lado. Falhas preservam a seleção anterior. Alterar invalida a confirmação, não modifica Meu Time e fica bloqueado após iniciar. Confirmar exige ao menos um titular ativo em cada time.

Somente treinos confirmados entram na fila de início. Ao encerrar, o placar permanece em conferência; titulares vêm marcados e reservas precisam ser marcados se jogaram. A classificação individual é recalculada somente na finalização. Escalações, nomes e resultados antigos permanecem preservados; não há migração de dados ou de tabelas nesta adaptação. Testes isolados: football_tracking_test.php com football_training_cases.php, football_championship_test.php e football_training_ui.cjs.


## Área do jogador — primeira etapa

Acesso de consulta a partir do Start: Início, partidas/convocações publicadas, competições/histórico, financeiro próprio e perfil limitado a foto e senha. A política e o visual ficam em Meu Time (`player_access.php` e `player_appearance.php`), reutilizados pelas rotas dos addons. As consultas não preparam escalação nem reconstroem classificação. Endereços antigos de confirmação, resultados e escalação são compatíveis sem reativar ações antigas. Ver `docs/futebol-acesso-jogador-etapa1.md` para escopo, testes e sincronização. Não há mudança na autenticação central nem ampliação do papel FINANCE.


## Contribuição por partida e crédito do jogador

A partida permite configurar Sem contribuição ou Valor fixo por jogador, usando o Pix do time salvo como referência daquela partida. Ao responder Vou, o jogador recebe uma cobrança vinculada à partida; reconfirmações reaproveitam o vínculo. Configurar uma contribuição para jogadores já confirmados gera somente os recebíveis faltantes, sem alterar caixa ou escalação.

O jogador pode usar explicitamente crédito confirmado, complementar o restante por Pix e enviar comprovante privado pela própria partida. A conferência administrativa registra o depósito uma única vez como crédito recebido e aplica até o restante da cobrança; o excedente permanece disponível. Comprovantes não liberam crédito antes da conferência. Valores reservados para saque não podem ser usados. Consultas mostram depósito aplicado, crédito usado, restante e histórico, inclusive depois de uma desistência.

Consulte `docs/futebol-contribuicao-credito-jogador.md` para os controles, migração e testes.
