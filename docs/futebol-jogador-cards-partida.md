# Cards superiores da partida do jogador

Estado: publicado em 03/11/2026.

Somente os cards de presença e pagamento foram alterados. Um contêiner responsivo coloca os dois lado a lado quando há largura e os mantém empilhados em celulares; um card isolado ocupa o espaço disponível. Reduzidos espaçamentos, tamanho de títulos, textos auxiliares e padding. Valor/crédito ficam em duas colunas compactas e o link ao financeiro usa o texto Meu financeiro. Botões e seletores continuam com pelo menos 44 px de altura para toque. As regras existentes que ocultam a presença após vínculo financeiro e ocultam a opção de pagamento após confirmação continuam intactas.

Escalação publicada, permissões de consulta, visibilidade de times, momento da publicação e autoescalação não foram modificados. A proposta de o jogador ver apenas seu time quando estiver escalado e o administrador publicar gradualmente permanece em análise para próxima etapa.

Arquivos: availability_panel.php de Partidas, com cópias sincronizadas na base Futebol e Sabiá FC. Manifesto: `_deploy/player-match-summary-manifest.json`.

Validação: suíte integrada de jogador, presença, créditos, financeiro, cancelamentos e exclusões resolvidas aprovada. Conferência do alinhamento dos dois cards em 1280 px e empilhamento em 390/320 px, sem overflow, com capturas revisadas. Teste visual existente de crédito (zero, insuficiente, integral, parcial, pendente, quitado, comprovantes, financeiro e home) aprovado em 1280, 768, 390, 360 e 320 px.

Publicação conjunta: `/opt/private-core-update/player-published-fields-20261103-YGWnRR`. Backup de código e banco antes da ativação, lint e hashes publicados aprovados. Renderização real do treino publicado com dois campos, aba inicial do próprio time, destaque do jogador e cards compactos aprovada. Não havia exemplo elegível de partida de um time ou rascunho com jogador vinculado para os dois outros testes de produção; esses cenários passaram nos testes locais. Nenhuma resposta, escalação ou movimentação financeira foi criada. Registros de negócio do Core e projeto e configurações privadas preservados; vinte arquivos iguais no host e Docker; serviços saudáveis.
