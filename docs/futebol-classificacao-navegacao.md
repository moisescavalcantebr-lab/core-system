# Classificação no Futebol — análise de navegação

O módulo continua necessário. `competicoes/view.php` usa seus campos e painéis; os treinos usam o cálculo individual; campeonatos consultam o desempenho e a evolução do Meu Time; encerramentos preservam configurações e resultados no snapshot. Excluir o módulo ou suas tabelas quebraria esse fluxo.

O índice independente de Classificação é uma listagem genérica de tabelas e linhas. No Futebol ele duplica a entrada pelas competições e apresenta ações antigas fora do contexto do treino/campeonato. Foi retirado somente esse atalho do sidebar.

A base Futebol e seu projeto local usam `menu: null` no manifesto instalado de Classificação. O catálogo genérico mantém seu menu para outras bases. A proteção específica já existente no sidebar da base foi alinhada ao projeto do servidor: a classificação continua oculta mesmo se uma sincronização normalizar o manifesto pelo catálogo. Não alterar `footballPlanModuleVisible()` para esconder o menu: essa função também protege as rotas usadas dentro das competições.

Consulta pelo administrador:

- Competições → Campeonato → Desempenho do Meu Time.
- Competições → Treino → Classificação individual.
- Histórico → competição encerrada, com seus dados preservados.

Nenhum schema, conta, partida, tabela de classificação ou registro histórico foi removido. Os testes existentes de módulos, campeonato e acompanhamento (incluindo treino, classificação e snapshots) passaram. Manifestos locais conferidos byte a byte no Docker. No servidor, o menu renderizado foi conferido, Competições permaneceu acessível e o login do Core respondeu HTTP 200.

Relatórios em `_deploy/classification-menu-session/`. Backups remotos: `/opt/private-core-update/classification-menu-2ba3z4b_` e `/opt/private-core-update/classification-sidebar-h2seyqho`.
