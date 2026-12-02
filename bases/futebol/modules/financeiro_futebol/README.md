# Financeiro do Time — identificacao, recebimentos e rateios

Addon vinculado ao Financeiro e Jogadores, instalado inicialmente na base Futebol. Mantem um unico conjunto de movimentos de caixa em `finance_entries`; `finance_team_history` registra snapshots, responsavel, data e motivo de cancelamento. Cobrancas do elenco sao obrigacoes separadas do dinheiro recebido.

## Regras implementadas

- Novos lancamentos manuais exigem entrada/saida, finalidade, valor positivo e identificacao. Nao ha selecao implicita de jogador ou identidade externa.
- O administrador/financeiro seleciona jogador do proprio banco do projeto, mesmo sem login ou inativo, ou informa o nome de pessoa/empresa. O addon nao cria um catalogo padrao de patrocinadores, instituicoes ou doadores.
- Jogador e vinculado por `party_module=jogadores`, `party_id` e `party_type=member`, mantendo o enum geral compativel. `party_name` guarda o nome do momento do registro. Nome digitado e vinculo sao sempre escapados na apresentacao; a selecao e revalidada no servidor.
- Pendente exige data prevista. Confirmado exige data de recebimento/pagamento. Comprovante continua opcional. Registro e historico sao gravados na mesma transacao.
- Lancamentos manuais pendentes ou pagos podem ser editados com justificativa obrigatoria e historico de antes/depois. Pagos permanecem pagos e preservam a conta; correcao de valor/operacao ajusta o caixa sem duplicar o registro. Cancelados nao sao editaveis. Recebimentos vinculados a cobrancas ou creditos seguem seu fluxo de cancelamento e novo registro. Exclusao fisica permanece bloqueada. Cancelamento exige motivo e nao executa devolucao bancaria.
- Confirmacao rapida de registro acompanhado abre a edicao para informar a data efetiva. O usuario CLIENT nao recebe acesso as telas administrativas ou actions.
- O historico por jogador inclui inativos e distingue registros acompanhados de lancamentos anteriores, que continuam nas telas gerais sem preenchimento retroativo ou migracao de valores.
- Parcelas e recorrencias ja existentes no Financeiro recebem a mesma identificacao e trilha, de forma atomica; series sao criadas pendentes, e parcelas de valor zero sao rejeitadas.
- Aprovacao de solicitacao de credito exige um unico jogador vinculado ao solicitante e registra identificacao/historico. Novos creditos seguem a conciliacao descrita abaixo. Creditos antigos nao sao convertidos automaticamente.
- O Financeiro continua com o comportamento geral em projetos sem este addon. Nenhum novo projeto, patrocinador ou jogador real e criado por esta etapa.

## Cobrancas e recebimentos parciais (0.2.0)

- A tela Cobrancas do elenco cria obrigacao individual com jogador beneficiario, finalidade, valor total e data prevista. Criar uma cobranca nao cria entrada no caixa.
- Cada recebimento exige pagador identificado (jogador ou pessoa/empresa), valor efetivamente recebido e data. O pagador pode ser diferente do beneficiario. Um unico movimento `source=team_payment` e gravado no Financeiro para cada recebimento, ligado a cobranca.
- O restante e calculado em centavos, somando somente recebimentos confirmados. A cobranca aparece Em aberto, Parcial, Quitada ou Cancelada. Valor excedente e rejeitado, inclusive com pedidos simultaneos, usando bloqueio de linha na cobranca.
- Chaves unicas e fingerprints tornam criacao e recebimento idempotentes. Reenvio identico nao duplica registro; o mesmo envio com valores alterados e rejeitado. Um recebimento cancelado nao e reativado por repeticao do formulario antigo.
- Cancelar um recebimento com motivo ajusta o caixa e reabre o restante da cobranca na mesma transacao, com historico em ambos. Nao realiza devolucao bancaria. A cobranca so pode ser cancelada quando nao possui recebimentos ativos; total e beneficiario nao sao reescritos depois da criacao.
- O resumo financeiro e o dashboard somam apenas o restante das cobrancas a receber. O total cobrado nao entra como dinheiro recebido. A visao por jogador mostra movimentos em que ele e pagador ou beneficiario, indicando de quem e a cobranca.
- `finance_team_charges` guarda a obrigacao e snapshots; `finance_team_charge_payments` liga os movimentos reais e suas chaves de reenvio; `finance_team_charge_history` guarda a trilha. Nao ha caixa paralelo. As FKs dos recebimentos impedem exclusao fisica dos movimentos vinculados; excluir uma categoria limpa o vinculo da cobranca sem apagar a obrigacao.
- Lancamentos manuais pendentes anteriores continuam com confirmacao integral. Nao sao convertidos em cobrancas automaticamente: para o novo fluxo parcial, usar Cobrancas do elenco. Nao criar uma segunda cobranca para representar uma pendencia ja existente sem regularizar o registro anterior.

## Grupos e rateios (0.3.0)

- Selecionar explicitamente de 1 a 30 jogadores, inclusive inativos identificados, para cobrar o mesmo valor por pessoa ou dividir um total. Nenhum jogador ou modo e preselecionado. Selecionar ativos e uma acao opcional do administrador.
- Previa obrigatoria no servidor mostra nomes, valores, vencimento e total antes da criacao. No rateio, o resto dos centavos e distribuido pela ordem crescente dos IDs, a mesma ordem mostrada na previa. Nao sao criadas cobrancas de valor zero.
- A confirmacao e assinada com chave da sessao, responsavel, chave de reenvio e distribuicao canonica. O servidor revalida e bloqueia os cadastros selecionados durante a gravacao. Mudar valor, jogadores ou dados cadastrais exige refazer a previa.
- O grupo inteiro, as cobrancas e os historicos sao gravados numa unica transacao. Falha em qualquer jogador desfaz tudo; confirmacoes repetidas ou simultaneas nao criam um segundo grupo.
- `finance_team_charge_batches` guarda os parametros e snapshots da previa; `finance_team_charge_batch_items` vincula cada jogador a uma cobranca individual. O mesmo gravador interno e usado na criacao individual e em grupo.
- Criar o grupo nao registra recebimentos e nao envia mensagens aos jogadores. Cada cobranca usa o fluxo de recebimentos parciais ja existente. A visao do grupo acompanha recebido, em aberto e valores cancelados, mantendo o total originalmente gerado.
- Categorias apenas classificam estas cobrancas; nao geram meses ou parcelas adicionais no grupo. Esta etapa nao implementa recorrencia automatica, disparos de cobranca, rateio ponderado ou cancelamento coletivo.

## Caixas e creditos (0.4.0)

- Caixa geral preserva o historico sem conta; novas contas sao cadastradas pelo responsavel. Saldo inicial tem data, motivo e historico proprio, sem criar receita. Movimentos anteriores a sua data sao rejeitados.
- Transferencias exigem origem/destino diferentes, saldo disponivel, data e motivo. Reenvio nao duplica a transferencia. Cancelamento exige motivo e disponibilidade no destino. Transferencias nao entram na arrecadacao nem na despesa.
- Novos recebimentos e pagamentos permitem selecionar a conta. O saldo total inclui saldos iniciais; os graficos de entradas e saidas continuam mostrando apenas movimentos reais.
- Credito pertence a um jogador cadastrado; o pagador pode ser outra pessoa identificada. Deposito cria uma entrada real, devolucao realizada cria uma saida. Uso quita cobranca sem outro lancamento no caixa. Recebimentos em dinheiro e em credito compartilham o limite restante da cobranca.
- Cancelar uso devolve credito e reabre cobranca, com motivo e trilha. Cancelar deposito so e permitido se o credito estiver disponivel. Nao executa operacao bancaria. Creditos legados nao sao reinterpretados nem migrados automaticamente.
- Mutacoes novas usam bloqueio por projeto, transacao, centavos inteiros e chaves de reenvio. Origem, responsavel, datas e snapshots ficam registrados.
- Solicitacao aprovada registra credito do jogador com data efetiva e conta. Pix vem das configuracoes do proprio projeto. Consulta do jogador exige vinculo unico ao login e nunca aceita outro jogador pela URL.
- Categorias e finalidade permitem identificar mensalidade, jogo ou outra atividade manualmente. Recorrencia esportiva automatica, vinculo automatico com partida/treino, consumo de credito no pagamento automatico de partidas, cadastro de patrocinadores/instituicoes e mudancas comerciais por plano seguem para evolucao separada. Nenhuma dessas automacoes e ativada por esta entrega.

## Publicacao

Publicacao adiada a pedido do usuario ate o upgrade da VPS para 2 GB de RAM. Continuar desenvolvimento e testes locais. O publicador verifica a memoria total do servidor e encerra antes de criar backups ou instalar arquivos se o upgrade ainda nao foi feito. Para retomar: confirmar memoria, recuperar o acesso SSH valido, conferir residuos da tentativa interrompida (container temporario e eventual bloqueio de acesso), conferir o backup atual e executar as validacoes do pacote. O backup automatico anterior nao substitui o backup atual de prepublicacao. Nao houve confirmacao de publicacao financeira na tentativa anterior.

Usar `scripts/futebol-financeiro-publicar.ps1`; `-PackageOnly` prepara sem conectar ao servidor. O pacote inclui o addon, hooks e copias das bases. O instalador encontra apenas projetos Futebol com Financeiro e Jogadores, confere hashes da versao anterior e interrompe em divergencias.

Antes de instalar: bloqueio temporario das rotas financeiras e backup privado de codigo e banco. A copia do backup e transmitida pela conexao SSH ao computador local, em pasta com acesso restrito fora do repositorio (`private-futebol/restore-*`). Restauracao integral acontece somente no Docker local, sem rede, com limites de recursos, usando a mesma imagem oficial do MySQL e conferindo contagens. O servidor aguarda a confirmacao do hash desse backup; sem validacao local, encerra sem migrar nem instalar. Nenhum segundo MySQL e iniciado na VPS. Aplicar apenas o SQL aditivo do addon; nunca importar o schema completo da base em projeto existente. Comparar o digest dos dados financeiros anteriores antes/depois. Ativar o manifest somente depois de instalar dependencias. Verificar hashes, autenticacao e saude do Core. A copia local e removida apos sucesso; em falha fica protegida para diagnostico.

Em falha, reverter apenas os arquivos exatos e restaurar o acesso. Tabelas aditivas permanecem, sem apagar dados ou restaurar automaticamente um banco em uso. Backups e relatorios privados ficam em `/opt/private-futebol/finance-*`; o relatorio local fica em `_deploy/futebol-financeiro-publication.txt`. Este documento nao confirma uma publicacao: exigir `finance_published=yes` no relatorio final.

## Financeiro unico — 23/10/2026

O addon 0.5.0 nao expoe menu independente (`menu: null`). O modulo Financeiro 0.2.0 e o unico acesso administrativo, com navegacao interna compartilhada para visao geral, lancamentos, categorias, configuracoes e as secoes fornecidas pelo addon: cobrancas, rateios, creditos, contas e historico por jogador.

A visao geral continua incluindo todos os movimentos do mesmo caixa, inclusive legados. `time_elenco.php` passa a ser uma consulta de identificacoes e historico, sem outro resumo global. Totais por jogador ou registro sao explicitamente filtrados. Links antigos de historico continuam funcionando.

O addon fornece o contexto efetivo `team`, rotulos de jogador e a recomendacao de categorias `financeiro_time`, sem sobrescrever finance_settings. Projetos sem addon continuam usando o modo configurado (pessoal, participantes ou outro contexto). A navegacao administrativa nao e apresentada a jogadores/clientes.

Novos projetos Futebol recebem categorias principais esportivas no schema da base. No Sabia FC local, categorias pessoais padrao sem uso foram desativadas, nunca excluidas; categorias com vinculos financeiros e seus ancestrais foram preservados. Foram criadas onze categorias esportivas e reaproveitada Transporte. Lancamentos, cobrancas, creditos, configuracoes e os trinta jogadores foram conferidos por contagem/digest e preservados. Backup privado do codigo e das categorias em `private-futebol/financeiro-unificado-*`, fora da pasta publica.

O catalogo e as copias do modulo geral nas bases Financeiro e Futebol foram conferidos e sincronizados. A instalacao antiga `meu-financeiro-01` possui diferencas anteriores em rotas e dashboard; ela nao foi atualizada nem migrada nesta etapa. Atualizar o catalogo/base nao atualiza automaticamente projetos instalados.

Esta etapa unifica o uso e os contratos de extensao, sem mover tabelas ou regravar valores. Contas e transferencias continuam implementadas no addon por compatibilidade; a extracao futura dessas funcoes para o modulo geral exige uma migracao propria. Nenhuma mudanca em producao foi executada. Projetos existentes no servidor precisam de revisao especifica das categorias antes de qualquer adaptacao; nao aplicar o schema completo da base sobre seus bancos.

Os testes de Financeiro incluem menu unico por leitura do sidebar, modo esportivo com addon, modo pessoal sem addon, dados legados, caixa unico e previsoes de tela em 1280/390 pixels reais. As suites de modulos verificam tambem a sincronizacao do catalogo, schemas idempotentes e preservacao dos dados anteriores.

## Direcao explicita do caixa — 23/10/2026

Financeiro 0.2.1 / addon 0.5.1: no formulario do time, a operacao vem antes da categoria e permanece visivel. Receber no caixa grava income; Pagar pelo caixa grava expense. A categoria apenas classifica a finalidade, e a lista mostra categorias compativeis com a operacao (incluindo as de ambos os tipos). Mudar a operacao limpa uma categoria que deixou de ser compativel. O servidor recusa categoria inexistente, inativa ou incompativel, sem inverter o movimento, tanto na criacao quanto na edicao de registros acompanhados pelo addon.

O status mostra claramente Pendente (nao movimenta o caixa) e Pago (movimenta o caixa). O resumo continua somando apenas registros paid. O responsavel exibido vem do usuario autenticado e continua sendo gravado pelo servidor; o jogador/pessoa selecionado identifica o pagador ou destinatario. Isso nao representa confirmacao feita pelo proprio jogador.

A categoria de entrada Contribuicao para partida foi acrescentada ao modelo esportivo e ao Sabia FC local, separada de Campo e Quadra (saida). O lancamento de teste existente nao foi reclassificado nem cancelado. Codigo e categorias anteriores estao em backup privado financeiro-direcao-*; os digests das demais tabelas financeiras e a contagem de jogadores foram preservados.

Testes cobrem categoria tentando inverter entrada/saida, criacao pendente sem efeito no caixa, alteracao rejeitada sem escrita parcial, recebimento pago identificado como jogador com responsavel ADMIN, cancelamento ajustando o saldo e formulario responsivo com a operacao sempre visivel. Projetos sem o addon preservam o comportamento anterior; nao houve publicacao em producao.


## Edicao com justificativa (0.6.0)

A edicao fica disponivel somente no detalhe do historico, pelo botao Editar ao lado de Cancelar, para movimentos manuais, parcelados ou recorrentes acompanhados pelo addon, pendentes ou pagos, sem vinculo de cobranca/credito. O formulario exige motivo de ate 500 caracteres. Somente ADMIN/FINANCE autenticado pode gravar, com CSRF.

A correcao de um pago mantem id, criado por, estado pago e conta original. Pode corrigir finalidade, descricao, valor, operacao, categoria compativel, identificacao e datas. Valores antigos ficam no snapshot anterior; saldo e consultas passam a refletir o registro corrigido. Para desfazer o pagamento, continua necessario Cancelar com motivo. Trocar conta exige o fluxo de transferencias.

A revisao do historico impede sobrescrever uma correcao mais recente e bloqueia reenvio de formulario antigo. Mutex por projeto e transacao mantem registro, marcadores, conta e auditoria consistentes; falha no historico desfaz a edicao. O evento corrected identifica as correcoes pagas; updated e confirmed tambem passam a guardar a justificativa. O historico apresenta responsavel, data, motivo e campos alterados antes/depois, incluindo marcadores e conta quando ha snapshot conhecido.

Vinculos em finance_team_charge_payments ou finance_team_credit_movements impedem a edicao livre, mesmo se a origem do registro estiver incorreta. Pagamentos de cobrancas, depositos/devolucoes de credito e fontes especiais usam o fluxo de origem. Cancelados permanecem fechados. Nenhum lancamento real foi corrigido automaticamente nesta atualizacao; foram atualizados apenas arquivos, com backup privado financeiro-edicao-* e verificacao dos digests financeiros anteriores/posteriores.

Suite financeira cobre motivo ausente, revisao antiga, tentativa de desfazer pago ou trocar conta, saida de 9 corrigida para entrada de 12 (diferenca de 21 no saldo, mesmo id), snapshot com motivo, reenvio, falha induzida na auditoria e bloqueio de cancelados. A interface foi conferida em 1280/390 pixels. O modulo geral sem addon preserva seu comportamento anterior. Sem mudanca de schema ou publicacao em producao.

## Credito administrativo e saldo livre (0.7.0)

Em Novo lancamento, Adicionar credito ao jogador abre o recebimento antecipado: jogador cadastrado, valor, data efetiva, conta do caixa, forma de recebimento e observacao opcional. Nesse atalho, o jogador selecionado e o pagador. A secao Creditos preserva a possibilidade de um terceiro identificado pagar por ele.

Deposito administrativo exige comprovante JPG, PNG, WebP ou PDF de ate 2 MB, validado pelo conteudo e extensao. O arquivo fica associado ao unico lancamento de entrada, com acesso pelo historico. Falha de registro desfaz caixa, credito, trilha e o novo arquivo. Reenvio da mesma operacao nao cria outra entrada ou outro anexo. Solicitacoes antigas do jogador mantem o fluxo de revisao existente.

Visao geral e Contas mostram saldo do caixa, creditos reservados dos jogadores e saldo livre do time (caixa menos reservas). A reserva e global: transferir entre contas nao muda o credito nem o saldo livre. Valores negativos sao exibidos sem ocultar eventual insuficiencia. Creditos antigos fora do controle conciliado permanecem sem conversao automatica.

Usar credito quita uma cobranca identificada sem exigir comprovante e sem nova movimentacao de dinheiro. O saldo do jogador diminui e o saldo livre aumenta pelo mesmo valor. Devolucao realizada reduz caixa e reserva; cancelamentos preservam as regras e o motivo existentes. Esta etapa e administrativa, sem automatizar o pagamento pelo jogador, executar transferencias bancarias ou modificar lancamentos reais.

## Usar credito no novo lancamento (0.8.0 / Financeiro 0.2.4)

Adicionar credito fica no topo de Creditos dos jogadores, abrindo o recebimento administrativo com comprovante. O formulario comum de Novo lancamento deixa de exibir esse atalho e permite a forma de pagamento Credito do jogador quando a operacao e recebimento pelo time, a identificacao e um jogador selecionado e o modelo e simples. Mostra o saldo do jogador. Trocar jogador, identificacao, categoria ou operacao revalida a disponibilidade e o valor.

Pagar com credito exige valor positivo, saldo suficiente e data efetiva; o estado fica Pago com credito. Conta, comprovante, vencimento e marcadores do lancamento em dinheiro deixam de ser solicitados. Finalidade, categoria e jogador identificam uma cobranca criada e quitada no mesmo envio; a descricao fica na trilha do credito. O resultado abre a cobranca quitada, com acesso ao historico de credito. Para quitar uma cobranca que ja existe, use o fluxo de creditos dessa cobranca em vez de criar outro novo lancamento.

A cobranca e a utilizacao compartilham uma unica transacao e trava financeira. Falha de saldo/auditoria desfaz tudo; chave de formulario impede duplicacao em reenvio. Nenhuma nova linha de caixa e criada. Caixa total permanece igual; credito reservado diminui e saldo livre aumenta. Uso cancelado no fluxo existente exige motivo, devolve credito e reabre a cobranca. Parcelas, recorrencia, pagamentos mistos e execucao pelo proprio jogador nao sao adicionados por esta etapa. Projetos sem addon preservam as formas de pagamento existentes.

## Devolucoes e consulta de creditos (0.9.0 / Financeiro 0.2.5)

Creditos dos jogadores e uma consulta de saldos, movimentos e auditoria, com Adicionar credito e Ver registro. O formulario generico e os cancelamentos foram retirados dessa pagina. Uso de credito tem detalhe em Historico por jogador via credit_id; cancelamento exige motivo, devolve credito e reabre a cobranca no mesmo fluxo existente. Depositos e devolucoes com dinheiro abrem o detalhe do lancamento.

Novo lancamento oferece duas categorias de saida, identificadas por template_key (renomear nao muda a regra): Devolucao de credito e Devolucao de pagamento. Ambas exigem jogador cadastrado, estado pago, data, motivo de ate 500 caracteres, caixa valido com saldo suficiente e chave de formulario. Comprovante e opcional, limitado a 2 MB com validacao de extensao/conteudo. Nao executa operacao bancaria.

Devolucao de credito reduz caixa e saldo disponivel do jogador pelo mesmo valor; nao aumenta nem reduz o saldo livre. Reutiliza o livro de creditos e registra categoria, responsavel e motivo. Devolucao de pagamento vincula uma saida ao recebimento pago e identificado do mesmo jogador, sem ser deposito de credito, sem modificar seu credito nem reescrever o pagamento original. Aceita devolucoes parciais, descontando todas as devolucoes ainda pagas; nao admite data anterior ao recebimento. No caso de recebimento de cobranca, a devolucao e registrada separadamente: nao cancela automaticamente a cobranca ou altera a finalidade original.

finance_team_payment_refunds guarda o vinculo e a chave idempotente; status deriva do lancamento da devolucao. Recebimento com devolucoes ativas nao admite edicao/cancelamento ate a correcao dessas devolucoes. Cancelar uma devolucao exige motivo, ajusta caixa e libera seu limite; cancelar devolucao de credito tambem restaura o saldo do jogador. Históricos preservam o recebimento, os valores devolvidos e os cancelamentos.

Schema aditivo: uma tabela e duas categorias novas, sem alterar lancamentos existentes, configuracoes ou credenciais. Codigos e schema devem ser atualizados juntos. Categorias preexistentes com o mesmo nome e outro template_key nao sao convertidas automaticamente. Rollback de codigo preserva as tabelas e categorias adicionais; nao excluir dados nem reaplicar o instalador. Retorno a versao anterior so e seguro antes de registrar novas devolucoes, desativando as duas categorias novas antes de reabrir a administracao. Se ja houver devolucoes registradas, manter a logica de vinculos e limites e preparar uma correcao compativel, em vez de voltar ao cancelamento antigo. Antes de publicar, seguir o backup/migracao/rollback do deploy financeiro. Nenhuma publicacao em producao nesta etapa.

## Categoria dos creditos (0.9.1 / Financeiro 0.2.6)

Recebimentos de credito usam automaticamente a categoria de entrada Creditos dos jogadores (template_key team_credit_deposit). O formulario exibe a categoria aplicada; ela nao aparece como finalidade de um lancamento comum ou uso de credito. Os controladores recusam usar essa categoria fora de Adicionar credito/aprovacao de solicitacao. Renomear a categoria nao muda sua identificacao; se estiver inativa ou incompativel, o recebimento para com mensagem em vez de gravar sem categoria.

A classificacao retroativa e explicita, transacional e idempotente por financeTeamCategorizeCreditDeposits. Seleciona somente entradas sem categoria, source team_credit_deposit, com movimento deposit vinculado, valor correspondente, estado consistente e historico do addon. Preserva categoria ja preenchida e nao interpreta saldos legados ou origens sem vinculo. Altera apenas category_id, preservando datas, criador e ultima autoria; adiciona evento Categoria definida, identificado como Sistema (actor_user_id 0), com justificativa e antes/depois. Nao cria outro recebimento, nao altera saldo e nao executa automaticamente em cada acesso.

No Sabia FC local, classificacao realizada com backup privado completo e verificacao de caixa, saldo de cada jogador, demais campos e tabelas financeiras. Em producao, executar somente apos aprovacao e backup, com a mesma verificacao; a atualizacao do codigo so categoriza os novos depositos. O uso continua na categoria da finalidade; devolucoes conservam suas categorias proprias.

## Transferencias entre jogadores (0.10.0)

A pagina time_caixas.php passa a servir somente para transferencia de credito entre dois jogadores cadastrados, com origem, destino, saldo disponivel, valor, data e motivo. A navegacao passa a chamar Transferencias entre jogadores. Cadastro de contas, saldo inicial e transferencias entre contas do caixa nao aparecem nessa pagina; os dados anteriores e os controles internos permanecem preservados, sem converter contas em jogadores.

finance_team_credit_transfers guarda a transferencia com os nomes originais e chave idempotente; finance_team_credit_transfer_history registra responsavel, justificativa e saldos antes/depois. Criacao e cancelamento compartilham a trava financeira do projeto. Origem precisa ter saldo e os jogadores precisam ser diferentes. Transferencias entram no calculo do saldo individual por debito/credito, com soma global zero: nao criam finance_entries, deposito, despesa ou arrecadacao e nao alteram caixa, reserva total ou saldo livre.

O credito recebido pode ser utilizado ou devolvido pelos fluxos existentes. O cancelamento fica em Ver registro, no historico, exige motivo e saldo disponivel no destino; se o destino ja utilizou o valor, nao pode ser desfeito antes da regularizacao. Reenvio nao duplica e falha na auditoria desfaz toda a acao. Meu financeiro mostra somente as transferencias em que o jogador autenticado e origem ou destino, mantendo o vinculo unico ao login.

Migracao local apenas aditiva: duas tabelas vazias, com backup privado e verificacao de preservacao de todos os dados e saldos anteriores. Nao importar nem converter registros antigos de caixa. Atualizar codigo e schema juntos. Apos haver transferencias reais, nao reverter para calculo de saldo que ignore essas tabelas; manter a compatibilidade ao corrigir ou restaurar uma versao. Nenhuma publicacao no servidor nesta etapa.


## Saques de credito por Pix (0.11.0 / Financeiro 0.2.7)

Saques permite ao jogador vinculado ao acesso solicitar retirada do proprio saldo. Administracao/financeiro pode registrar o pedido em nome de um jogador sem acesso. Exige jogador, valor, chave Pix, titular e motivo. O pedido reserva imediatamente o valor, sem movimentar caixa: credito total = disponivel + reservado para saques. Pagamentos, transferencias, devolucoes e cancelamentos de depositos nao podem consumir a reserva. O total reservado no caixa continua incluindo esse credito.

Estados: Em analise, Aprovado (aguardando pagamento), Pago, Recusado ou Cancelado. Aprovar nao paga. Recusar/cancelar antes do pagamento libera a reserva e exige justificativa; jogador pode cancelar somente seu pedido em analise. Administracao realiza o Pix fora do sistema e confirma a data efetiva, caixa e comprovante bancario obrigatorio. Confirmacao gera uma unica saida categoria Saque de credito, origem team_credit_withdrawal, forma Pix, e uma unica baixa do credito. Reduz caixa e credito total igualmente, preservando saldo livre. O sistema registra quem solicitou, analisou e pagou, com historico imutavel. Nao executa Pix e nao verifica autenticidade bancaria do comprovante.

Pedidos concorrentes usam a mesma trava dos demais movimentos; chave de envio impede duplicacao. Pagamento repetido retorna o pedido ja pago. Falha de auditoria reverte os movimentos e remove o comprovante recem enviado. Saque pago nao admite cancelamento generico; exige conferencia administrativa antes de eventual correcao. Comprovantes JPG/PNG/WebP/PDF ate 2 MB, com extensao e MIME conferidos, ficam em storage/private/finance_withdrawals protegido por .htaccess (Apache AllowOverride All). Download somente pela rota autenticada time_saque_receipt.php: administracao/financeiro ou o proprio jogador. Nunca publicar esse diretorio em servidor que ignore essa protecao.

Migracao aditiva: finance_team_withdrawals, finance_team_withdrawal_history e categoria team_credit_withdrawal. Preserva lancamentos, contas, creditos, configuracoes e credenciais anteriores. Aplicar codigo/schema juntos, com backup privado e conferencia de todos os saldos antes/depois. Nao voltar a codigo que ignore reservas se ja houver pedidos pendentes/aprovados ou saques pagos: corrigir mantendo a compatibilidade. Produzir backup do banco e dos comprovantes antes de qualquer futura publicacao; nao apagar tabelas no rollback. Esta etapa e local, sem deploy no servidor. Devolucao de compra para credito permanece fora desta implementacao.


## Listas de rateio para WhatsApp (0.12.0)

Rateios conserva as duas modalidades: valor por jogador ou divisao do total com centavos exatos. A previa e o grupo confirmado oferecem Lista para WhatsApp, com finalidade, prazo, jogadores e valores. A previa sinaliza expressamente que as cobrancas ainda nao foram registradas. No grupo confirmado a lista desconta recebimentos parciais, identifica quitados e omite cancelados; total em aberto soma somente o restante. Reabrir o grupo atualiza os dados de pagamento.

Chave e titular partem do Pix do time nas configuracoes. Podem ser ajustados no texto junto das instrucoes, sem salvar configuracoes ou modificar cobrancas. Sem chave, informa que e necessario consultar o responsavel. Copiar usa a area de transferencia; se indisponivel, seleciona o texto para copia manual. Nao envia WhatsApp nem executa pagamento. A lista nao inclui comprovantes ou contatos dos jogadores. Nenhuma migracao de banco nesta etapa; nao cria area individual nova. Categoria de deposito de credito nao pode ser usada como finalidade de rateio.

## Partidas agendadas, comprovantes e WhatsApp (0.13.0)

Contribuicao para partida exige selecionar um jogo agendado do proprio projeto nas novas cobrancas individuais, grupos/rateios e lancamentos manuais. O addon guarda o ID e a descricao da partida em finance_team_activity_links, junto do WhatsApp para comprovantes das cobrancas/grupos. Rateio propaga o mesmo contexto para todas as cobrancas. O vinculo nao escala jogadores, nao confirma presenca e nao muda o ranking. Registros anteriores permanecem sem vinculo retroativo. Credito vinculado a partida fica para etapa posterior; o fluxo de credito anterior permanece disponivel nas outras finalidades.

Criar cobranca ou registrar comprovante recebido nao movimenta caixa. Comprovantes ficam aguardando conferencia; o administrador pode manter aguardando, recusar com motivo (a cobranca permanece aberta) ou selecionar o comprovante ao registrar o deposito identificado na conta. Essa ultima acao exige confirmacao explicita da conferencia. Recebimentos parciais usam o saldo restante existente. Confirmacao, comprovante, vinculo, movimento de caixa e auditoria sao atomicos. Recusa e pagamento usam a trava financeira existente; reenvios nao duplicam o recebimento. Comprovante recusado nao pode ser aprovado; novo envio cria outro registro. Cancelamento posterior do recebimento permanece no historico financeiro, sem apagar a conferencia anterior.

O texto para copiar e colar, individual ou em grupo, inclui partida, Pix, valores pendentes e WhatsApp de destino. Recusa fornece resposta copiavel com motivo. Nao ha API, envio de WhatsApp ou notificacao automatica. O numero e informado pelo administrador; os ajustes do gerador de texto sao locais a pagina, como as instrucoes e a chave Pix. Nenhum comprovante recebido fora do sistema e importado automaticamente: o administrador registra o recebimento do comprovante na cobranca, com anexo opcional.

Lancamento manual pago de um jogador para uma partida abate a unica cobranca existente quando houver saldo, em vez de gerar outra obrigacao. Duplicidade de cobranca/partida/jogador ou recebimento direto ativo impede nova cobranca; saldo insuficiente, varias cobrancas ambiguas e tentativas de duplicar pendentes sao recusados. Novos lancamentos vinculados usam modelo simples. Um pendente direto pode ser confirmado com motivo mantendo jogador, categoria e partida; correcoes de vinculo exigem cancelamento e novo registro. Partida com contexto financeiro nao pode ser excluida fisicamente.

Anexos dessa conferencia aceitam JPG, PNG, WebP e PDF, com MIME validado e limite de 2 MB. Armazenamento privado protegido por .htaccess; download apenas por ADMIN/FINANCE autenticado, sem cache. Migracao somente aditiva, com duas tabelas novas, backup local privado e comparacao de todos os dados anteriores. Sem publicacao no servidor.

## Apresentação administrativa padronizada

As seções do addon usam o padrão visual compartilhado carregado pela navegação do Financeiro: cards, botões, campos, espaçamentos e tabelas consistentes com o Futebol. Créditos, cobranças, rateios, saques, transferências, histórico, solicitações e configurações seguem o mesmo padrão em desktop e celular. Os filtros por jogador têm alinhamento comum. A verificação visual cobre as onze seções em 1440, 1280, 768, 390 e 360 pixels; a suíte financeira usa banco temporário e preserva as regras existentes.


## Contribuição por partida e crédito do jogador

A partida permite configurar Sem contribuição ou Valor fixo por jogador, usando o Pix do time salvo como referência daquela partida. Ao responder Vou, o jogador recebe uma cobrança vinculada à partida; reconfirmações reaproveitam o vínculo. Configurar uma contribuição para jogadores já confirmados gera somente os recebíveis faltantes, sem alterar caixa ou escalação.

O jogador pode usar explicitamente crédito confirmado, complementar o restante por Pix e enviar comprovante privado pela própria partida. A conferência administrativa registra o depósito uma única vez como crédito recebido e aplica até o restante da cobrança; o excedente permanece disponível. Comprovantes não liberam crédito antes da conferência. Valores reservados para saque não podem ser usados. Consultas mostram depósito aplicado, crédito usado, restante e histórico, inclusive depois de uma desistência.

Consulte `docs/futebol-contribuicao-credito-jogador.md` para os controles, migração e testes.
