# Lista de presença com um link

Estado: publicado em 03/11/2026.

A mensagem para WhatsApp contém os dados da partida e somente o link curto de confirmação de presença de cada jogador ativo. O segundo link de solicitar acesso foi removido da mensagem, e as orientações finais foram encurtadas.

Ao abrir o link: jogador com acesso ativo entra com usuário e senha, se necessário, e responde Vou ou Não vou. Se já estiver conectado à conta correta, responde diretamente. Sem acesso ativo, a página oferece o botão Solicitar acesso, vinculado ao mesmo jogador por token assinado. O pedido continua com nome, usuário e senha e aprovação pelo administrador; conta inativa continua exigindo contato com o administrador, sem reativação pública. Links inválidos não oferecem solicitação. A confirmação rápida continua sem opções de pagamento.

Links anteriores de acesso e presença permanecem compatíveis. Nenhuma conta, resposta ou solicitação é criada ao gerar ou abrir a lista. Nenhuma mudança no login foi necessária.

Arquivos alterados: presence_links.php e availability.php administrativos e presenca.php público do módulo Partidas, com cópias sincronizadas na base Futebol e no Sabiá FC. Manifesto: `_deploy/presence-single-link-manifest.json`.

Validação: teste integrado completo de presença, login, solicitação e aprovação; quatro jogadores ativos com quatro links de presença e nenhum segundo link; botão da página vinculado ao jogador; proteção de link inválido; cópia com clipboard e alternativa manual; layout em 320, 360, 390 e 1280 px sem transbordamento ou erros JavaScript. Captura do botão em 390 px revisada.

Publicação conjunta: `/opt/private-core-update/team-config-presence-20261103-bKHUgB`. Backup do código e do banco, lint, renderização autenticada de lista/configuração/time/confirmação, botão sem acesso e formulário de solicitação, destinos HTTPS e prévia pura de reconciliação aprovados. Os 35 arquivos foram verificados no host e Docker. Dados de negócio, Core e configurações privadas preservados. A escalação atual não foi ajustada pela publicação.
