# Campo da escalação publicada para o jogador

Estado: publicado em 03/11/2026.

A consulta do jogador passa a desenhar o campo com titulares nas posições salvas da partida. A configuração congelada da partida tem prioridade sobre Meu Time, usando o helper de leitura já existente. Banco fica abaixo do campo, com foto/iniciais, nome e posição. Jogadores antigos sem posição válida continuam listados com indicação de revisão, para não desaparecerem da consulta.

No treino, os dois times continuam consultáveis e ficam separados em abas com os nomes salvos na partida. A aba do time do jogador abre primeiro; quem não pertence a nenhum dos times começa no primeiro. O próprio jogador recebe borda azul e etiqueta Você no campo ou no banco. As abas têm navegação por teclado (setas, Home e End), um painel visível por vez e atributos ARIA. Sem JavaScript, os dois painéis continuam legíveis. Em partidas de um time, há um único campo sem abas.

Mantidos os critérios atuais de publicação e acesso: o rascunho não é exibido; confirmar manualmente a escalação libera a consulta conforme as permissões atuais. Ambos os times publicados continuam acessíveis aos jogadores autorizados. Não foi implantada restrição apenas aos escalados, autoescalação por resposta ou atualização em tempo real. Os controles administrativos não aparecem no campo do jogador.

O renderizador compartilhado de campo recebeu um parâmetro opcional de identificação do próprio jogador, com padrão zero para preservar as chamadas administrativas existentes. A nova visualização pertence a Partidas e o helper compartilhado da área do jogador em Meu Time delega a ela após validar que a escalação está publicada. Consultas fazem apenas leitura; não há migração.

Manifesto: `_deploy/player-published-fields-manifest.json` (15 arquivos). O ajuste dos dois cards foi publicado junto, com o manifesto `_deploy/player-match-summary-manifest.json` (5 arquivos); Os dois conjuntos foram publicados juntos, preservando metadados e configurações locais de produção. A nova visualização foi ativada antes do helper que a utiliza.

Validação: suíte integrada de dashboard, área do jogador, privacidade do rascunho, consulta sem gravação, presença, créditos, financeiro, cancelamento e exclusão resolvida aprovada. Casos específicos com dois times publicados, aba inicial de cada conta, nomes escapados e destaque do jogador. Testes de abas, teclado, um painel por vez, banco e tela de um time em 1280, 768, 390, 360 e 320 px; testes existentes da área do jogador também aprovados. Captura de 390 px revisada.

O desenvolvimento local não alterou dados de produção.

Publicação conjunta: `/opt/private-core-update/player-published-fields-20261103-YGWnRR`. Backup de código e banco antes da ativação, lint e hashes publicados aprovados. Renderização real do treino publicado com dois campos, aba inicial do próprio time, destaque do jogador e cards compactos aprovada. Não havia exemplo elegível de partida de um time ou rascunho com jogador vinculado para os dois outros testes de produção; esses cenários passaram nos testes locais. Nenhuma resposta, escalação ou movimentação financeira foi criada. Registros de negócio do Core e projeto e configurações privadas preservados; vinte arquivos iguais no host e Docker; serviços saudáveis.
