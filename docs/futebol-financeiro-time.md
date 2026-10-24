# Financeiro do Time

Primeira etapa implementada localmente em 20/10/2026, com addon `financeiro_futebol` (`kind=addon`, vinculos Financeiro/Jogadores), instalado na base Futebol. Especificacao e limites em `modules/financeiro_futebol/README.md`.

Segunda etapa local, versao 0.2.0: cobrancas individuais, recebimentos parciais, pagador separado do beneficiario e cancelamento de recebimento reabrindo a obrigacao. Somente os recebimentos entram no caixa. Registros e configuracoes reais nao foram migrados.

Terceira etapa local, versao 0.3.0: criacao atomica de cobrancas em grupo, valor por pessoa ou rateio de total em centavos, com selecao explicita de ate trinta jogadores e previa obrigatoria. Confirmacao vinculada a sessao e idempotencia impedem adulteracao da distribuicao e duplicacao em reenvios. Cada jogador recebe uma obrigacao individual no banco, sem envio de mensagens ou entrada de dinheiro.

## Integracao

O Financeiro geral expoe hooks opcionais de validacao e historico, ativados somente pela presenca do manifesto instalado e das rotas do addon. As copias do Financeiro nas bases Futebol e Financeiro ficam alinhadas ao catalogo; somente Futebol recebe o addon. Configuracoes de planos, cadastros existentes e valores financeiros nao sao alterados.

A preparacao de categorias usa cache por conexao na requisicao e ocorre antes da transacao. Isso impede que `CREATE TABLE IF NOT EXISTS` em chamadas repetidas de tags provoque commit implicito no MySQL. Teste com falha induzida no historico confirma rollback de criacao e confirmacao.

Dados antigos nao sao marcados retroativamente como identificados. Telas gerais preservam o acesso ao legado; a nova visao usa somente entradas com trilha no addon. Formulario novo permite jogador cadastrado ou pessoa/empresa identificada, sem escolher patrocinio/doacao automaticamente. O historico e administrativo nesta etapa.

`time_cobrancas.php` e `time_charge_action.php` oferecem o fluxo individual. `time_charge_helpers.php` trata centavos inteiros, validacao, transacoes, limites e chaves idempotentes. `time_cancel.php` usa a mesma ordem de bloqueio (cobranca antes do movimento) e atualiza ambos os historicos. Cobranças antigas/manuais nao sao convertidas automaticamente. Os schemas sao aditivos e as copias da base seguem o catalogo.

## Validacao

- `scripts/tests/football_finance_test.php`: banco descartavel; origem/destino ausente, jogador inexistente, jogador sem login/inativo, datas, responsavel, CSRF e perfil, snapshots de nomes, pendente/confirmado, cancelamento idempotente com motivo, bloqueio de exclusao/reescrita, legado, credito identificado, series e rollback atomico; projeto sem addon mantem o fluxo geral.
- `scripts/tests/football_finance_ui.cjs`: formulario em 1280 e 390 pixels, opcoes sem selecao implicita, grupos obrigatorios, datas, escape de nomes e ausencia de rolagem horizontal.
- `scripts/tests/football_modules_test.php`: pais do addon instalados, copia catalogo/base/rotas consistente, schema idempotente e dados anteriores preservados.

Na segunda etapa, os testes cobrem cobranca de R$ 100 recebida em R$ 30 e R$ 70, pagador externo ou outro jogador, reenvios identicos/alterados, cancelamento reabrindo saldo, limites, somas exatas de centavos e falha induzida no historico sem gravacao parcial. Duas requisicoes concorrentes de R$ 70 para uma cobranca de R$ 100 resultam em apenas um recebimento. Os totais visiveis do caixa e dashboard sao conferidos para impedir duplicar cobranca como receita. A interface de criacao e recebimento e conferida em 1280 e 390 pixels, com selecoes explicitas e limite do restante.

Na terceira etapa, a suite cobre R$ 100/3 distribuido como 33,34 + 33,33 + 33,33; valor por pessoa; selecao vazia, duplicada, inexistente ou acima do limite; alteracao de valores, jogadores e cadastro entre previa e confirmacao; reenvio e duas confirmacoes simultaneas; falha no segundo item sem grupo parcial; trinta cobrancas de um centavo; caixa inalterado na criacao e recebimento posterior vinculado ao grupo. A interface confere os trinta checkboxes, selecao opcional de ativos, limpeza, modos de calculo, confirmacao e resultado em 1280 e 390 pixels.

Previews sinteticos em `_deploy/football-finance-*.html` e `_deploy/football-finance-*.png`. Nenhuma sincronizacao ou publicacao de producao executada nesta etapa.

## Navegacao unificada — 23/10/2026

Financeiro 0.2.0 e addon Futebol 0.5.0: um unico acesso administrativo Financeiro, secoes internas fornecidas pelo addon, contexto do time e categorias esportivas para novos projetos. Consulte `modules/financeiro_futebol/README.md` para as responsabilidades, preservacao de dados, validacao local e limites da atualizacao. A instalacao pessoal antiga meu-financeiro-01 foi apenas auditada e permanece preservada.

Direcao explicita do caixa (0.2.1 / addon 0.5.1): operacao Receber/Pagar escolhida antes da categoria, sem inversao automatica no fluxo do time; pagador/destinatario separado do usuario responsavel; pendente fora do saldo e pago dentro do saldo. Modelo esportivo recebe Contribuicao para partida como entrada. O teste confirmado anterior foi preservado. Detalhes em modules/financeiro_futebol/README.md.


Edicao com justificativa (0.6.0 / Financeiro 0.2.2): movimentos manuais pendentes e pagos admitem correcao com motivo, antes/depois e responsavel. Pago preserva estado/conta; cancelados e registros vinculados a cobrancas/creditos mantem os fluxos especificos. Nenhum registro real foi alterado automaticamente. Consulte modules/financeiro_futebol/README.md para validacao e limites.

Credito administrativo (addon 0.7.0 / Financeiro 0.2.3): Novo lancamento permite adicionar credito ao jogador com comprovante obrigatorio. Caixa total, reserva dos jogadores e saldo livre sao exibidos separadamente, sem somar credito ao dinheiro. Usar credito quita cobranca sem novo comprovante nem outra entrada/saida no caixa. Mantidos os dados e os fluxos legados; implementacao somente local.

Uso no lancamento (addon 0.8.0 / Financeiro 0.2.4): Adicionar credito concentrado na pagina Creditos; Novo lancamento oferece Credito do jogador para pagamento simples ao time, com jogador identificado e saldo suficiente. Cria e quita a cobranca atomicamente, sem outra entrada no caixa; comprovante e conta sao dispensados no uso. O resultado e consultado na cobranca e no historico de creditos. Implementacao local, sem alterar os lancamentos anteriores.

Devolucoes (addon 0.9.0 / Financeiro 0.2.5): categorias de saida para devolver credito (caixa e saldo do jogador) ou devolver pagamento recebido (somente caixa, com vinculo e limite liquido do recebimento). Justificativa, jogador, conta, data e estado pago obrigatorios; devolucoes parciais e reenvios controlados. Consulta de creditos simplificada e cancelamentos centralizados no detalhe do historico. Schema aditivo, sem regravar pagamentos anteriores. Apenas local.

Categoria de recebimento de credito (addon 0.9.1 / Financeiro 0.2.6): Creditos dos jogadores aplicada automaticamente aos novos depositos e aprovacoes, distinta da finalidade de uso e das devolucoes. Retroativo local somente para depositos sem categoria com vinculo comprovado; sistema registra Categoria definida, motivo e antes/depois. Valores, datas, autoria original, caixa e credito de cada jogador preservados. Nao executar a classificacao retroativa automaticamente no servidor.

Transferencias entre jogadores (addon 0.10.0): time_caixas.php simplificada para redistribuir credito disponivel entre dois jogadores, sem movimentacao no caixa. Exige saldo, data, motivo e responsavel, com idempotencia e antes/depois. Cancelamento no historico depende de disponibilidade no destino. Contas e movimentos antigos preservados, sem conversao automatica. Duas tabelas aditivas; somente local.
