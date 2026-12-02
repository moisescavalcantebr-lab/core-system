# Confirmação para o jogo e cobranças por partida

A confirmação de disponibilidade é independente da escalação, da presença final e do pagamento. Não reaproveita `match_confirmations`, pois o fluxo de preparação já preenche essa tabela para organizar o elenco.

## Administração e jogador

- Agenda > Ações > Confirmação para o jogo, ou o botão na escalação.
- O admin abre/fecha respostas e pode definir um prazo. Sem prazo, o horário agendado ou o início do jogo encerra as respostas do jogador.
- Jogador acessa Ver partida e responde Vou / Não vou. A identidade vem da sessão; campos enviados com outro jogador ou origem administrativa são ignorados.
- O admin registra avisos recebidos pessoalmente ou por WhatsApp enquanto a partida estiver agendada. A tela identifica resposta do jogador ou registro administrativo.
- As respostas aparecem também nos cartões da escalação. Responder não adiciona/remove titulares ou reservas e não grava presença final, recebimento ou classificação. Na extensão de contribuição, uma resposta Vou cria ou reutiliza o recebível configurado na partida, sem movimentar o caixa.
- O acesso do jogador continua dependendo do plano e de uma conta ativa vinculada a um único jogador ativo.

## Financeiro

Rateios > Consultar pendências por partida permite consultar partidas agendadas, em andamento, em conferência e finalizadas. Exibe resposta, cobrança, recebido, restante e comprovantes aguardando conferência. Partidas canceladas não aceitam novos vínculos.

O formulário de criação sugere os confirmados sem cobrança/lançamento vinculado, exige uma prévia assinada e reaproveita as proteções transacionais e de idempotência existentes. Cobranças já existentes são abertas por link; consultar/copiar não cria outra obrigação. Cancelamentos, desistências e valores já distribuídos não são recalculados automaticamente.

Na extensão de crédito, a criação/edição da partida define a contribuição e preserva o Pix do time. Confirmar Vou gera a cobrança configurada. O jogador pode usar crédito e enviar comprovante pela partida; o admin confere o depósito. Pagamentos e comprovantes permanecem visíveis mesmo se o jogador mudar a resposta. Sem contribuição configurada, a confirmação continua sem gerar dívida ou movimento. Comprovantes em conferência não são tratados como pagamento recebido. Nenhum dado da Carteira do Core é utilizado.

A lista de WhatsApp permite escolher nomes e filtrar pagamentos pendentes, comprovantes em conferência ou todos os registros. O padrão exclui quitados e comprovantes aguardando conferência; parciais mostram o restante. A ação apenas copia texto, sem enviar mensagens ou confirmar pagamentos. Reabra a consulta antes de copiar para obter os valores atuais.

## Dados e atualização

`modules/partidas/database/availability.sql` e o schema principal incluem `match_availability_settings` e `match_availability_responses`. Instalações novas recebem as tabelas pelo schema; projetos existentes as criam de forma idempotente na primeira gravação administrativa. Leituras não abrem confirmações nem alteram dados. As chaves estrangeiras removem os dados de confirmação quando a partida é excluída.

Fontes do catálogo, cópias da base Futebol e runtime do Sabiá FC foram sincronizados. Nenhuma configuração de conexão, credencial ou upload é incluída nessa sincronização.

## Validação

- `php scripts/tests/football_tracking_test.php`
- `php scripts/tests/football_finance_test.php`, incluindo `football_match_pending_cases.php`
- `php scripts/tests/football_start_dashboard_test.php`, incluindo `football_match_availability_cases.php`
- `node scripts/tests/football_match_availability_ui.cjs`
- `node scripts/tests/football_finance_match_ui.cjs`

Os testes usam bancos e projetos descartáveis, sem alterar dados do clube ou enviar mensagens. A UI cobre desktop/celular, cópia com alternativa manual, seleção de nomes, filtros e ausência de transbordamento horizontal.
## Publicação de 31/10/2026

Publicados os 74 arquivos autorizados no servidor. Hashes do host e Docker conferidos; sintaxe PHP, janelas de confirmação e redirecionamento de visitantes sem autenticação validados. Core e Sabiá FC responderam HTTP 200 no login. Configurações privadas preservadas; a publicação não abriu confirmações nem alterou respostas ou registros financeiros reais. As tabelas dos projetos existentes continuam sendo preparadas na primeira gravação administrativa.

Backup privado: `/opt/private-core-update/match-confirmation-20261031-CAKzLS7h/code-before.tar.gz`, acompanhado do inventário de arquivos novos para eventual restauração.

Extensão de contribuição e crédito publicada em 31/10/2026: consulte [o fluxo atualizado](futebol-contribuicao-credito-jogador.md). A publicação registrada acima corresponde à versão anterior das confirmações.
