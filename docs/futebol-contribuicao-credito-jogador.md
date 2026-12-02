# Contribuição da partida, comprovantes e crédito do jogador

Estado: fluxo financeiro publicado em 31/10/2026 junto aos ajustes da Central de Email. A simplificação inicial do painel da partida foi publicada em 31/10/2026; o fluxo exclusivo de crédito descrito ao final também foi publicado em 31/10/2026. Nenhum pagamento ou saldo real foi alterado pelos testes ou pela publicação.

## Fluxo

1. Admin cria/edita o agendamento com Sem contribuição ou Valor fixo por jogador. O Pix e o titular vêm das configurações financeiras do time e ficam guardados para a partida. O campo legado `match_fee` permanece fora desse fluxo.
2. Ao responder Vou (jogador ou marcação administrativa), uma cobrança é criada/reutilizada com vínculo partida/jogador. Responder novamente não cria outra. Ao configurar valor num agendamento que já possui respostas Vou, os recebíveis faltantes são criados na mesma transação.
3. Na partida, o jogador vê valor da partida, crédito disponível e o restante a pagar. Com saldo, confirma usar o menor valor entre crédito disponível e restante: pode quitar ou abater parte da cobrança. A interface informa quanto faltará após o abatimento. Valores reservados para saques ficam indisponíveis; o saldo é revalidado na transação.
4. Novos depósitos/comprovantes usam o fluxo existente de Meu financeiro: após aprovação administrativa, o crédito fica disponível e o jogador escolhe aplicá-lo à partida. Não há novo formulário de depósito na partida. Comprovantes anteriores vinculados à partida permanecem consultáveis em uma seção recolhida; sua conferência administrativa e os vínculos já existentes são preservados.
5. Um depósito gera uma única entrada de caixa e um movimento de crédito de mesmo valor. Apenas o necessário é aplicado à cobrança por um movimento de uso. O excedente fica disponível, sem outra entrada no caixa. Exemplo: depósito R$ 50, restante R$ 30 -> caixa +R$ 50, cobrança quitada R$ 30, crédito livre +R$ 20.
6. Uma cobrança também pode ser quitada com crédito e um depósito parcial em operações independentes. Se o crédito quitar tudo enquanto um depósito aguarda conferência, a aprovação posterior coloca todo esse depósito como crédito disponível.

A escalação, a confirmação e a presença final continuam independentes do pagamento. Desistir não cancela recebimentos nem devolve crédito automaticamente. O painel mantém o pagamento e o comprovante consultáveis.

## Integridade e proteção

- Recebíveis e movimentos reutilizam os mutexes financeiros, transações, chaves de idempotência e auditoria existentes.
- O novo endpoint do jogador deriva a identidade da sessão, verifica conta/plano/vínculo ativo e restringe crédito/comprovante à sua cobrança na partida. ADMIN/FINANCE mantém o fluxo administrativo já existente, inclusive pagamentos em nome de outro jogador.
- Uploads permitem JPG/JPEG, PNG, WebP ou PDF com MIME validado e limite de 2 MB; ficam fora do acesso estático. O download do jogador verifica a titularidade da cobrança. Não aceita nomes/caminhos enviados pelo usuário.
- O comprovante informado não altera dinheiro. A conferência é administrativa e mostra ao jogador o valor efetivamente registrado, distinto do valor informado.
- Configurações de valor/Pix ficam preservadas após criar cobranças/recebimentos. Cancelar ou dispensar uma cobrança não a recria na reconfirmação.
- Depósitos vinculados não podem ser cancelados enquanto sua aplicação estiver ativa. O admin primeiro desfaz a aplicação pelo histórico e depois concilia o depósito. Créditos já utilizados/reservados continuam sujeitos às proteções existentes.
- Os vínculos de depósitos são usados para apresentar contexto e separar a origem do pagamento; não somam o mesmo valor novamente ao caixa ou à cobrança.

## Dados e manutenção

O addon Financeiro do Time inclui `finance_team_match_contributions` e `finance_team_match_deposits` no schema e no inventário do módulo. Instalações existentes recebem as estruturas pelo mecanismo idempotente financeiro em uma gravação administrativa/configuração da contribuição. Leituras do painel não criam cobranças. Não usa a Carteira do Core nem muda credenciais ou configurações de conexão.

As fontes do catálogo, as cópias da base Futebol e o runtime do Sabiá FC são mantidos em conjunto. A rota antiga e inerte `player/partidas_pay.php` foi adaptada para o fluxo atual, sem reativar a carteira legada de partidas.

## Validação

- `php scripts/tests/football_finance_test.php`: legado, pagamentos parciais, concorrência, créditos/saques, excedente, conferência, idempotência, cancelamentos e rollback integral. Inclui `football_match_credit_deposit_cases.php`.
- `php scripts/tests/football_start_dashboard_test.php`: plano/identidade/CSRF, criação com valor/Pix, geração para confirmados anteriores, crédito reservado, upload multipart real em servidor de teste local, recibo privado, aprovação e painel. Inclui `football_player_match_credit_cases.php`.
- `php scripts/tests/football_tracking_test.php`: preparação, amistoso/treino/campeonato, conferência, histórico e proteção financeira.
- `node scripts/tests/football_match_credit_ui.cjs`: criação, crédito parcial, Pix, comprovante, aprovação após quitação e saldo destacado em 1280/768/390/360 px.
- Regressão das telas `football_finance_match_ui.cjs`, `football_match_availability_ui.cjs` e `football_player_area_ui.cjs`.

Os bancos e projetos de teste são descartáveis; o servidor HTTP de upload aceita apenas conexões de loopback. Nenhuma caixa de email ou pagamento real é acessado.
## Publicação de 31/10/2026

Os 137 arquivos da versão conjunta foram verificados no host e Docker. Helpers de pagamento, janelas de confirmação e interface de sincronização automática foram validados no servidor; rotas administrativas e do jogador bloquearam visitantes sem autenticação. Core e Sabiá FC responderam HTTP 200 no login. Configurações privadas e conexões foram preservadas.

Backup privado em `/opt/private-core-update/credit-mail-20261031-zBVggs38`: `code-before.tar.gz`, inventário dos arquivos novos e `sabia-fc-before.sql.gz`. A validação não abriu emails reais nem executou pagamentos.

## Cartão de crédito no celular — 31/10/2026

Publicado ajuste exclusivamente no breakpoint de até 700 px: saldo, reserva para saque e botão ficam em uma coluna; moeda permanece em uma linha e o botão tem área de toque de pelo menos 44 px. Verificado em 320/360/390/430/700 px com texto ampliado e saldo zero/positivo. Geometria do desktop permaneceu idêntica. Cinco cópias do componente foram sincronizadas e verificadas no host/Docker do servidor, com renderização PHP sintética e configurações privadas preservadas. Sem alteração de dados financeiros.

Manifesto: `_deploy/credit-mobile-manifest.json`. Backup privado: `/opt/private-core-update/credit-mobile-20261031-aNdVWZNe/code-before.tar.gz`.

## Simplificação do pagamento na partida — publicada em 31/10/2026

Painel com valor da partida, crédito disponível, restante a pagar e confirmação explícita do uso do crédito. O valor selecionado usa o limite entre saldo livre e restante; o botão distingue quitação e abatimento parcial. Pix permanece disponível para pagamento pendente. Depósitos e novos comprovantes ficam no financeiro existente; comprovantes antigos da partida continuam acessíveis em seção recolhida. Endpoints financeiros, conciliação, histórico e banco de dados não foram alterados.

Cinco cópias sincronizadas (módulo, base e Sabiá FC); PHP e interface verificados com saldo zero, parcial, suficiente, pagamento quitado e comprovante antigo em conferência. Simplificação publicada e validada no servidor: hashes das cinco cópias conferidos no host/Docker, PHP e helpers de pagamento verificados, rotas do jogador/financeiro protegidas para visitantes e configurações privadas preservadas. Manifesto: `_deploy/player-payment-simple-manifest.json`.


Backup privado desta simplificação: `/opt/private-core-update/player-payment-simple-20261031-SfnClM/code-before.tar.gz`. A publicação alterou somente os cinco painéis; não executou pagamentos nem mudou saldos ou registros financeiros.


## Partida com pagamento apenas por crédito — publicada em 31/10/2026

Esta implementação substitui a proposta local de escolha entre Pix e crédito na partida. As informações da partida continuam com times em destaque, data, hora e local separados, sem a rodada 1/1.

- Saldo suficiente: somente Pagar partida, usando o valor exato restante.
- Saldo insuficiente: somente Pagamento parcial, com duas escolhas fechadas: todo o crédito disponível ou zero. Não existe campo de valor livre.
- Zero: mantém a obrigação existente, sem criar recebimento, movimento de crédito ou nova cobrança. Partida já quitada não volta a aparecer como dívida.
- Servidor revalida identidade/CSRF, limite automático e consentimento sob o mutex financeiro. Mudança do saldo/recebível exige reabrir a página, sem descontar valor diferente do confirmado; reenvio mantém a idempotência existente.
- Pix e novos depósitos ficam no Meu financeiro. Adicionar créditos aponta para #adicionar-creditos, abre a seção e informa quando os dados bancários ainda não foram configurados. Cobranças próprias mostram o restante e um atalho para pagar a partida vinculada.
- Crédito disponível, pendências e reservas de saque aparecem separados. Cobrança cancelada/quitada não bloqueia; qualquer cobrança aberta com restante positivo bloqueia novos saques e a aprovação/pagamento de pedidos existentes. Isso vale também para registros administrativos. Bloqueio revalidado dentro da transação; cancelamento/recusa continua disponível para liberar a reserva. Saques já pagos permanecem históricos.
- Pagamento de partida com crédito não cria nova entrada de caixa. Depósito só libera crédito após conferência. Presença e escalação permanecem independentes do pagamento. Comprovantes e registros antigos continuam preservados.

Validação: PHP da área do jogador, CSRF/titularidade, valores automáticos, rejeição de valor arbitrário, zero sem lançamento e zero após quitação; financeiro com saque bloqueado na solicitação/aprovação/pagamento e dívida surgindo após aprovação, além de idempotência, concorrência e rollback. Interface total/parcial/zero em 1280/768/390/360/320 px; regressões financeiras e de presença. Bancos e projetos descartáveis, sem operações reais.

40 arquivos sincronizados no módulo, base e Sabiá FC. Sem alteração de schema. Publicada e validada no servidor. Inventário: `_deploy/player-credit-only-manifest.json`; base remota conferida antes da aplicação.


Publicação do fluxo exclusivo de crédito: 40 hashes conferidos no host/Docker, PHP validado, interface e helpers verificados, bloqueio de saque exercitado com PDO sintético sem consultar ou movimentar dados financeiros reais. Rotas do jogador e de saque bloquearam visitantes; configurações privadas preservadas. Backup privado em `/opt/private-core-update/player-credit-only-20261031-9wMvjX`: `code-before.tar.gz` e `sabia-fc-before.sql.gz`. Sem migração de schema ou execução de pagamentos pela publicação.


## Limpeza da partida após confirmação — publicada em 31/10/2026

Após confirmar pagamento parcial ou manter pendente (zero), a opção fica registrada uma única vez no histórico da cobrança, dentro da mesma transação. Não cria entrada de caixa, movimento de crédito para zero ou nova dívida. Recarregar a partida ou acessar em outra sessão mantém o formulário oculto; o resumo e o atalho para Meu financeiro continuam disponíveis. Auditoria de pagamento positivo continua preservada e falha ao gravar a confirmação desfaz integralmente o desconto.

Pendências de partidas podem ser pagas diretamente na lista do Meu financeiro, usando o mesmo formulário de valor automático e as validações de saldo, identidade e CSRF. Retorno ao financeiro usa destino fixo e âncora da cobrança. Partidas canceladas não oferecem pagamento. A confirmação na partida não impede quitações posteriores pelo financeiro.

Adicionar créditos saiu da partida e fica junto ao saldo disponível apenas no Meu financeiro. A página principal conserva sua estrutura e seu atalho anteriores; a opção de exibir o novo botão é definida no servidor somente pelo financeiro. Sem mudança na regra de saques, no esquema ou nos valores.

Validação em projetos descartáveis: zero persistente e idempotente, confirmação com CSRF/titularidade, parcial de R$ 11 com R$ 3 pendentes, ocultação após reload, quitação pelo financeiro sem novo recebimento, rollback na falha de auditoria e interface em 1280/768/390/360/320 px. Página principal verificada sem o botão novo. Nenhum pagamento real executado.

35 arquivos publicados e conferidos no host/Docker, incluindo cinco cópias do novo formulário compartilhado. Inventário: `_deploy/player-match-clean-manifest.json`. PHP, helpers e renderização sintética do formulário validados; rotas protegidas para visitantes e configurações privadas preservadas.


Backup privado desta publicação: `/opt/private-core-update/player-match-clean-20261031-9cr36S`, com `code-before.tar.gz`, inventário dos arquivos novos e `sabia-fc-before.sql.gz`. Sem migração de schema nem execução de pagamentos reais pela publicação. Sessão SSH encerrada após validação.


## Cabeçalho único e confirmação até o vínculo financeiro — publicado em 31/10/2026

Times aparecem uma única vez, no cabeçalho, com data/hora/local logo abaixo. O cartão Informações da partida e os dados duplicados foram removidos. Placar ao vivo/final e o aviso de conferência continuam preservados no cabeçalho.

Você vai ao jogo? aparece apenas enquanto não houver vínculo financeiro próprio com a partida. A consulta considera cobranças e lançamentos do jogador, inclusive vínculos históricos com cobrança/lançamento cancelado. Outros jogadores e lançamentos sem relação com a partida não bloqueiam sua resposta. Depois do vínculo, o bloco e seus botões somem; o jogador também não consegue mudar a resposta por POST de uma tela antiga. A validação ocorre na transação financeira existente. Correções passam pelo admin, preservando cobranças, pagamentos e caixa; não há cancelamento ou estorno automático. Sem vínculo, confirmação, alteração e prazo mantêm o comportamento anterior.

Validação em projeto descartável: confirmação antes do vínculo, controles ocultos depois dele, rejeição de alteração pelo jogador e correção administrativa sem mudar o caixa; pagamento total/parcial/zero, financeiro e histórico preservados. UI em 1280/768/390/360/320 px, sem duplicação e sem overflow. Página principal e estrutura do financeiro não foram modificadas nesta etapa.

15 cópias publicadas e verificadas no host/Docker, com PHP, cabeçalho único, proteção de presença e consulta sintética de vínculo validados. Rotas autenticadas e configurações privadas preservadas. Sem alteração de schema. Inventário: `_deploy/player-match-heading-manifest.json`.


Backup privado desta publicação: `/opt/private-core-update/player-match-heading-20261031-uAMFth`, contendo `code-before.tar.gz` e `sabia-fc-before.sql.gz`. Nenhuma confirmação, cobrança ou pagamento real foi executado pela validação.


## Meu financeiro centrado em pendências — publicado em 31/10/2026

Resumo único de crédito disponível e total pendente, com Adicionar créditos junto ao saldo. Reserva para saque só aparece no financeiro quando positiva; a página principal preserva a apresentação anterior. Pendências abertas aparecem antes das quitadas/canceladas, com paginação e valor restante em destaque. Detalhes mantêm valor original, já pago e referência da partida. O jogador quita ou abate a cobrança própria, inclusive sem partida vinculada, com valor automático limitado ao saldo livre/restante; não existe zero ou Manter pendente no financeiro. A partida continua somente como origem. Partida cancelada exige revisão administrativa da cobrança.

Depósitos em conferência ficam visíveis e não entram no saldo antes da aprovação. Pix/titular/copiar chave ficam somente em Adicionar créditos. Últimos depósitos analisados mostram valor informado, valor recebido e observações. A aprovação exige confirmação do depósito, data/conta e valor efetivamente recebido; diferença de valor exige justificativa. O informado permanece preservado, e o recebido é registrado no crédito/caixa com auditoria. Aprovação não escolhe nem quita pendências automaticamente.

Envios possuem request_key e fingerprint persistentes na nova tabela finance_team_credit_request_keys, sem movimentos monetários nesta tabela. Reenvio da mesma chave/comprovante não cria outra solicitação; comprovante idêntico do mesmo usuário já pendente/aprovado também é reutilizado, vinculando a nova chave ao pedido original. Divergência de conteúdo/valor é recusada. Solicitação rejeitada pode ser reenviada por um novo formulário. Upload valida MIME, extensão e até 2 MB; falha/duplicidade remove o arquivo novo sem vínculo, e falha ao registrar metadados desfaz a solicitação inteira. Outros modos do módulo Financeiro mantêm o fluxo anterior.

Histórico de movimentações e cobranças encerradas ficam recolhidos e paginados; transferências recentes só aparecem quando existentes. Saques ficam como opção secundária, mantendo o bloqueio financeiro já existente diante de pendências. Quitação usa crédito sem gerar novo recebimento no caixa, com identidade, CSRF, consentimento, mutex, transação e idempotência.

Validação em bancos/projetos descartáveis: cobrança avulsa própria e de outro jogador, CSRF/consentimento, rejeição de valor arbitrário/zero, parcial automático e reenvio; multipart real em loopback com MIME inválido, duas chaves para o mesmo comprovante, reutilização após aprovação, rollback de metadados e limpeza de arquivos; aprovação com R$ 12 informados/R$ 10 recebidos e justificativa, sem quitação automática; R$ 3 quitados mantendo R$ 7 e sem novo caixa. Regressão financeira completa, área do jogador, partidas, saques e UI em 1280/768/390/360/320 px passaram.

51 arquivos publicados e conferidos no host/Docker, incluindo 10 arquivos novos. Inventário: `_deploy/player-finance-redesign-manifest.json`. Versões remotas conferidas; backup de código/banco concluído; migração aplicada somente para criar finance_team_credit_request_keys, com colunas e índices verificados. Dependências instaladas antes dos chamadores. Interface, helpers, validação da conferência, autenticação e configurações privadas verificados. Saldos, cobranças e pagamentos anteriores não foram migrados ou recalculados.


Backup privado desta publicação: `/opt/private-core-update/player-finance-redesign-20261031-hhO5Gm`, com `code-before.tar.gz`, inventário dos arquivos novos, cópia da versão anterior e `sabia-fc-before.sql.gz`. A validação de publicação não executou depósitos nem pagamentos reais.


## Adicionar créditos em página própria — publicado em 31/10/2026

O botão Adicionar créditos fica no canto superior direito do cartão de saldo no Meu financeiro. Pix, titular, cópia de chave, formulário de comprovante e acompanhamento dos últimos depósitos foram movidos para `player/adicionar_creditos.php`, com retorno explícito ao financeiro. O Meu financeiro conserva saldo, pendências, aviso de depósitos em conferência e histórico de movimentações, sem formulário de depósito embutido. O fragmento antigo #adicionar-creditos encaminha para a página nova.

A página nova exige o acesso ativo da área do jogador e filtra os envios pelo usuário autenticado. Dados de outro usuário indicados na URL não alteram a consulta. POST de depósito retorna à página nova. Valor recebido, conferência, MIME, limite de arquivo, CSRF e deduplicação continuam usando os mesmos helpers. Página principal e pagamentos não mudaram.

Validação em banco/projeto descartável: acesso próprio, proteção contra consulta de depósitos alheios, envio/conferência/pagamento, interface separada e botão no canto em 1280/768/390/360/320 px; regressões de partida e página principal preservadas. Publicação com 20 arquivos (cinco novos), PHP e hashes conferidos no host/Docker, rotas protegidas e configurações privadas preservadas. Sem migração de schema ou execução de pagamentos reais.

Inventário: `_deploy/player-credit-page-manifest.json`. Backup privado: `/opt/private-core-update/player-credit-page-20261031-sU54lK`, com `code-before.tar.gz`, inventário dos arquivos novos e `sabia-fc-before.sql.gz`.
