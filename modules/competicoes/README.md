# Competicoes

Modulo base para competicoes externas e internas.

- Externa: meu time contra outros times.
- Interna: disputas entre jogadores ou equipes internas.

## Apresentacao do Start

Catalogo, paines de campeonato/treino e formulario seguem o padrao de cards do Futebol, com campos responsivos e acao Criar Partida apenas no cabecalho. As mesmas regras de disponibilidade, limites, pontuacao e classificacao continuam em uso. Ajustes restritos a apresentacao; nao ativa planos, nao cria competicoes novas no projeto e nao migra agendamentos ou resultados. A classificacao de competicoes permanece separada do ranking de participacao do elenco.

## Exclusão e histórico de campeonatos

Excluir abre uma tela de impacto e exige CSRF e confirmação explícita. A exclusão utiliza o mutex da Agenda e uma transação para remover somente registros ligados à competição: partidas, participações, escalações, confirmações/logs, eventos ao vivo, logs de ciclo, estatísticas, súmulas/resultados, classificação/linhas, regras e participantes. Tabelas opcionais são detectadas; erros de exclusão não são ignorados. Vínculos financeiros bloqueiam a operação. Jogadores, Meu Time e outras competições permanecem intactos.

Finalizar exige confirmação e ausência de partidas agendadas, ao vivo ou em revisão. Partidas canceladas não impedem o encerramento. O registro recebe finished_at e closed_snapshot (colunas anuláveis), incluindo nome do time e indicadores/configuração da classificação. O histórico lista campeonatos finalizados com paginação. O encerramento libera o próximo campeonato, mantendo os dados anteriores em consulta. Rotas antigas de edição de campeonato, regras, participantes e classificação não alteram campeonatos finalizados. Exclusão permanente do arquivo continua possível mediante a tela de confirmação e o bloqueio financeiro.

Registros finalizados antes deste recurso continuam acessíveis; sem snapshot antigo, não é possível reconstruir nomes de time de épocas anteriores. A lista sinaliza esses registros. Nenhum campeonato existente é encerrado ou excluído durante a instalação.

## Ciclo explícito de treino

O painel do treino mantém as três colunas do Campeonato, com indicadores próprios: partidas por situação, conferências pendentes, jogadores que participaram e presenças, vitórias por lado, empates e gols dos dois times. Resultados e participação consideram partidas finalizadas; reservas desmarcados na conferência não recebem presença. Registros antigos sem conferência usam o elenco salvo como fonte de participação. O centro mostra a próxima partida e uma prévia de até cinco jogadores, respeitando colunas e ordenação da classificação completa e o arquivo de encerramento; à direita ficam os quatro últimos resultados.

Treino passa a ter criação explícita, entrada no treino vigente, encerramento e histórico próprio em history.php?type=training. Consultar Competições não cria mais o cadastro Treino. Somente um novo treino pode ficar aberto por vez; cadastros legados não são removidos nem encerrados automaticamente. A Agenda usa o treino aberto mais recente, sem preferência pelo antigo nome padrão.

Finalizar treino usa a confirmação e os bloqueios de partidas pendentes do Campeonato. O encerramento preserva nomes, resultados, participantes, configuração e linhas da classificação, libera a criação do próximo treino e bloqueia edição/reabertura e alterações nas regras e na classificação encerrada. O histórico permanece consultável. Mantida a política existente de limites do plano, sem migração de dados.

## Cartões por campeonato

A coluna cards_enabled permite escolher a política em Criar/Editar campeonato, mesmo após cadastrar partidas. Novos campeonatos recebem a preferência de Meu Time; depois de salvos, são independentes dessa preferência. Registros antigos sem escolha explícita permanecem desativados até habilitação pelo administrador, sem apagar totais/eventos anteriores. O Grátis continua sem controles de cartões. A escolha é preservada no snapshot de encerramento.

A previa da classificacao do Treino usa o catalogo individual (jogador, posicao atual, jogos, pontos por resultado e gols registrados), normaliza os nomes antigos e limita o painel a sete colunas selecionadas. A tabela completa conserva todas as opcoes. Encerramentos novos congelam os rotulos e recalculam a tabela antes do arquivo; arquivos anteriores sao preservados.


## Ciclo explícito do Amistoso

Amistoso é criado com nome pelo administrador, no Grátis e no Start. Há um amistoso aberto por vez; abrir a página ou sincronizar o schema não cria um evento automaticamente. Os registros anteriores permanecem intactos, inclusive o antigo Amistoso padrão, que agora pode ser renomeado e finalizado. Finalizar exige resolver as partidas agendadas, ao vivo e em revisão; grava o encerramento e o snapshot e mantém partidas, participações e vínculos financeiros. O histórico oferece Amistosos também no Grátis, sem liberar Treinos ou Campeonatos desse plano. O evento finalizado fica para consulta e libera a criação de outro com indicadores próprios, sem classificação de campeonato.

Amistoso, Treino e Campeonato mantêm somente a data de início no formulário. A data final (`ends_at`) e o instante de encerramento (`finished_at`) são registrados na finalização explícita, usando America/Sao_Paulo. Reenvios preservam o encerramento original; datas finais antigas não são migradas ao abrir ou sincronizar. Os indicadores do card aparecem somente quando há uma competição aberta daquele tipo.


## Desempenho do Meu Time no Campeonato

Campeonato acompanha apenas o desempenho do próprio time. Não solicita nem exibe posição oficial; a classificação individual do Treino permanece disponível. O cadastro desde o início começa com zero pontos; em andamento exige somente a pontuação inicial. Totais e evolução somam três pontos por vitória e um por empate apenas após conferência. A tabela passa a se chamar Desempenho do Meu Time. Colunas e posições antigas permanecem armazenadas, inclusive nos arquivos encerrados, mas a posição não é oferecida ou apresentada nas telas de Campeonato.


## Área do jogador — primeira etapa

Acesso de consulta a partir do Start: Início, partidas/convocações publicadas, competições/histórico, financeiro próprio e perfil limitado a foto e senha. A política e o visual ficam em Meu Time (`player_access.php` e `player_appearance.php`), reutilizados pelas rotas dos addons. As consultas não preparam escalação nem reconstroem classificação. Endereços antigos de confirmação, resultados e escalação são compatíveis sem reativar ações antigas. Ver `docs/futebol-acesso-jogador-etapa1.md` para escopo, testes e sincronização. Não há mudança na autenticação central nem ampliação do papel FINANCE.
