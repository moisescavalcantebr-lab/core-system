# Solicitações de jogadores na dashboard

Estado: publicado e validado em 03/11/2026, mantendo quatro cards.

A dashboard mantém quatro indicadores: uma linha no computador e duas colunas no celular. O card Jogadores reúne o total de ativos em destaque, os números de cadastros pendentes e inativos com realces discretos e o atalho compacto Pedidos com a contagem de solicitações de acesso. Pedidos fica amarelo quando há solicitações aguardando aprovação e abre diretamente a conferência com filtro pending. O título e o total de ativos abrem a lista de jogadores. Os links são separados, sem âncoras aninhadas.

Solicitações de acesso e jogadores pendentes são contagens diferentes. Pedidos conta somente solicitações pending, excluindo aprovadas e recusadas. Com zero, mantém o acesso à conferência e informa no título Nenhuma solicitação pendente. O recurso respeita os planos com acesso do jogador e a presença da página administrativa instalada. O Grátis mantém quatro indicadores sem o atalho de pedidos.

A consulta não cria tabelas nem modifica registros. Tabela ausente significa zero; falha de leitura informa indisponibilidade. A aprovação continua no painel existente. Mudanças em dashboard_start.php e dashboard_helpers.php, sincronizadas no módulo, base Futebol e Sabiá FC. Manifesto: _deploy/dashboard-player-requests-manifest.json, oito arquivos, sem migração.

Validação: suíte integrada de dashboard, jogador, presença, créditos, pendências e cancelamentos aprovada. Cobertos pedidos pendentes, aprovados, recusados, zero, recurso ausente e tabela ausente sem alterações. Verificação visual em 1280, 768, 390 e 360 px nos planos Grátis e Start, sempre quatro cards e sem transbordamento. Captura final de 390 px revisada.

Publicação: /opt/private-core-update/dashboard-player-requests-20261103-VKOwRe. Backup prévio de código e banco concluído; renderização autenticada real confirmou quatro cards e a contagem dos pedidos. Dados do projeto, Core e configurações privadas preservados. Oito hashes conferidos no host e no Docker, acesso protegido e serviços saudáveis.

Correção visual publicada em 03/11/2026: borda superior azul de 2 px (#38bdf8) restaurada no card Jogadores para celular e computador, mantendo quatro cards. Release /opt/private-core-update/dashboard-player-border-20261103-uhi6RD. Três cópias sincronizadas; renderização e hashes host/Docker aprovados, dados preservados.
