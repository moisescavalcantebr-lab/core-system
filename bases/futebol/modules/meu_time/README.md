# Meu Time

Modulo para configurar o time gerenciado pelo projeto e seu elenco ativo.

## Preferência de cartões

A configuração antiga friendly_cards_enabled é reaproveitada como padrão de cartões para novos campeonatos, desativado quando não há preferência salva. Criar um campeonato copia a escolha para a própria competição; editar a preferência de Meu Time não altera campeonatos já definidos. O campo não aparece no Grátis.

## Dashboard do Start

No Start, o painel usa dashboard_start.php e o helper de leitura dashboard_helpers.php. O Grátis mantém o painel anterior. O resumo apresenta jogadores, agenda, escalações confirmadas, pendências de conferência, campeonato aberto, indicadores oficiais, até quatro resultados e cinco destaques de participação.

A prioridade de destaque é partida em andamento, primeira escalação confirmada e próxima agendada. Rascunhos anteriores não bloqueiam uma partida pronta. Jogos com prazo vencido são indicados como pendências, sem alterar seu status ao ler o resumo. A conferência continua na Agenda. Não há botões de iniciar/finalizar no painel: ações seguem nas páginas responsáveis.

A classificação reutiliza classificationChampionshipData, contando somente partidas conferidas, com pontuação inicial e cartões do Meu Time sem duplicação. Resultados externos não misturam treinos; a participação usa playerParticipationRanking e inclui todos os tipos de partida conferida.

Quando Financeiro do Futebol está instalado, o resumo reutiliza financeTeamCashSummary e financeTeamOutstanding. Caixa, créditos dos jogadores e disponibilidade são separados; crédito não é somado novamente ao caixa, e entradas pendentes não alteram o saldo. O painel não inicializa schema nem cria dados. Módulos opcionais ausentes são omitidos; falhas são sinalizadas sem apresentar resultados de exemplo.

A dashboard organiza Futebol e Financeiro em grupos separados. O resumo de caixa aparece somente no grupo Financeiro, antes das análises existentes; o saldo redundante do painel antigo fica oculto nesse contexto. Os atalhos Agenda/Competições/Meu Time foram removidos do cabeçalho, mantendo a navegação lateral e os acessos contextuais dos cards.
