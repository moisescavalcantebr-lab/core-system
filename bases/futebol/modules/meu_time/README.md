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

## Banco padrão por formação

Meu Time guarda os titulares e um banco separado para cada formação. Em um ou dois times, Banco e a contagem selecionados/limite aparecem ao lado do respectivo campo no computador e abaixo dele no celular. As opções dos jogadores disponíveis permitem definir o banco de destino; os selecionados oferecem retirar do banco, trocar de banco ou escalar no campo. No celular, as abas de cada time mostram campo e banco juntos. Não há mensagem ou atalho de ajuste de reservas nessa área.

selection_role em team_roster distingue titular de reserva, preservando os registros existentes como titulares na migração. Um jogador pertence a apenas uma formação, no campo ou no banco. O limite de Configurar Time vale para cada banco; não pode ser reduzido abaixo dos selecionados. Desativar o segundo time devolve seus titulares e reservas aos disponíveis. A posição principal do jogador não muda ao escolher o banco.

Ao preparar amistosos/campeonatos, são copiados somente o Time 1 e seus reservas escolhidos. Treinos copiam as duas formações com os respectivos bancos. As vagas não são completadas automaticamente. Partidas já preparadas mantêm sua seleção; a atualização a partir de Meu Time usa a formação e o banco atuais, respeitando as proteções existentes. Testes usam bancos temporários e cobrem limites, reenvio, troca de banco, campo ocupado, promoção ao campo, redução de limite, permissões e layout em nove formatos de tela, incluindo bancos com quantidades diferentes e telas baixas.

Os dois campos usam a mesma altura e largura, calculadas antes dos bancos e sem depender da quantidade de reservas. Cada faixa lateral tem duas colunas de quatro reservas, sem rolagem interna. Quando a largura exige abas, o banco volta para baixo do campo. A área de disponíveis mantém a paginação existente.

Com duas formações no computador, os bancos ficam juntos entre os campos, separados por uma única linha central. Os campos e bancos começam na mesma altura; os títulos ficam acima dos respectivos campos. Com um time, o conjunto campo/banco é centralizado e compacto. O celular mantém campo e banco na aba do respectivo time.

## Autoescalação

O menu Autoescalar permite completar Time 1, Time 2 ou Os dois times; as opções do segundo time dependem de ele estar ativo e disponível no plano. Somente jogadores ativos que aparecem como disponíveis podem ser escolhidos. Titulares e reservas já selecionados permanecem intactos, assim como o cadastro de posições e as partidas existentes.

A posição principal atual é comparada ao código da vaga, sem usar posição secundária, posição antiga da formação ou a regra legada de RES como coringa. Volantes não são improvisados como meias-atacantes, nem laterais de um lado no outro. Vagas sem candidato compatível permanecem abertas. O sorteio usa correspondência de jogadores e vagas para aproveitar as posições disponíveis sem duplicidades.

O campo é preenchido primeiro. Excedentes podem ir ao banco somente quando suas posições estão ocupadas naquele time, respeitando o limite de cada banco. Ao escolher os dois times, a distribuição prioriza quantidades finais iguais em campo e no banco; preserva as escolhas manuais e busca o melhor equilíbrio possível sem removê-las. Sobras ímpares ficam disponíveis quando adicioná-las quebraria a igualdade. A gravação usa transação e trava da configuração do time, com POST, CSRF e acesso ADMIN. Reenvio não embaralha quem já foi escolhido; falhas desfazem toda a operação.

O menu Autoescalar inclui Remover escalação, com escolha de Time 1, Time 2 ou ambos conforme as formações ativas. A remoção libera titulares e reservas, preserva o cadastro dos jogadores, os metadados do elenco e as partidas já preparadas. A ação usa o mesmo POST com CSRF, permissão ADMIN, trava da configuração e transação; remover um time não altera os registros do outro e o reenvio é idempotente.


## Dashboard com apresentação compartilhada

Grátis e Start usam o mesmo template, com cabeçalho, quatro indicadores, cards, botões, cores, espaçamento e adaptação ao celular iguais. O Grátis consulta somente os amistosos: agenda, escalações prontas, conferências, competição aberta e últimos resultados. Campeonato, participação do elenco e resumo financeiro do Start não são consultados ou exibidos no Grátis. O card de Amistoso oferece criação quando não há um aberto; os anteriores permanecem no histórico. Os últimos resultados dos dois planos acompanham somente competições abertas, em acordo com a Agenda. O Campeonato mostra pontos e jogos conferidos, sem posição oficial. A leitura do dashboard não altera registros ou estados.


## Área do jogador — primeira etapa

Acesso de consulta a partir do Start: Início, partidas/convocações publicadas, competições/histórico, financeiro próprio e perfil limitado a foto e senha. A política e o visual ficam em Meu Time (`player_access.php` e `player_appearance.php`), reutilizados pelas rotas dos addons. As consultas não preparam escalação nem reconstroem classificação. Endereços antigos de confirmação, resultados e escalação são compatíveis sem reativar ações antigas. Ver `docs/futebol-acesso-jogador-etapa1.md` para escopo, testes e sincronização. Não há mudança na autenticação central nem ampliação do papel FINANCE.
