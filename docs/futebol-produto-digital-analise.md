# Futebol como produto digital de nicho

Data: 01/11/2026. Análise de produto solicitada pelo proprietário. O percentual aproximado de 80% foi informado por ele; não foi medido por esta revisão. Leitura estática de manifestos, documentação e pontos de autenticação/planos, sem executar nova homologação funcional ou alterar código, preços, cobrança ou produção.

## Parecer

O projeto é um candidato viável tecnicamente a produto digital por assinatura: um software de gestão para times de futebol amador e grupos recorrentes de futebol. A viabilidade comercial ainda depende de uso por equipes reais, disposição para pagar, retenção e custo de suporte.

### Modelo esclarecido pelo proprietário

É **um único aplicativo para vários administradores independentes**. Cada administrador gerencia apenas o próprio time e seus dados: jogadores, amistosos, participação em campeonatos, treinos, partidas, financeiro e acompanhamento em tempo real do próprio time. Não é um aplicativo vinculado a um clube fixo.

Administrador A → time e dados de A; administrador B → time e dados de B. O adversário é uma referência necessária à partida, não um segundo elenco administrado por aquela conta. O acompanhamento em tempo real se refere aos jogos e informações do próprio time, não a uma central de resultados de terceiros.

As contas de jogadores e eventuais responsáveis autorizados pertencem ao ambiente do respectivo administrador, conforme as permissões do produto. Cadastro na plataforma não concede consulta aos times e registros financeiros de outros administradores. Formações/lados internos usados em treinos não devem ser confundidos com times de outros clientes.

Esse é o modelo de produto definido pelo proprietário. Esta análise não certifica que o acesso agregado em um aplicativo único e o isolamento de todas as rotas já estejam concluídos; continuam sujeitos à validação técnica indicada adiante.

A primeira oferta deve resolver a organização de um time. Pela regra atual em futebol-competicoes-partidas.md, o Campeonato acompanha o desempenho do próprio time contra adversários; não organiza a tabela completa de uma liga com vários clubes. Não anunciar gestão completa de campeonatos, federações ou escolinhas sem desenvolver e validar esses escopos.

Proposta de posicionamento para testar: **organize os jogadores, os jogos e o dinheiro do seu time em um só lugar**. É uma hipótese de mensagem, não uma promessa de resultado nem demanda de mercado já comprovada.

## O que já sustenta a proposta

| Capacidade | Evidência consultada | Aplicação ao produto |
| --- | --- | --- |
| Identidade do time, elenco e formações | Meu Time, manifesto e regras de preparação de partidas | Organizador mantém a base esportiva do grupo |
| Cadastro e acesso do jogador | Jogadores 0.5.0 e futebol-acesso-jogador-etapa1.md | Jogador consulta partidas, convocações publicadas e seus dados autorizados |
| Agenda, partidas e resultados | Agenda Futebol, Partidas e futebol-competicoes-partidas.md | Rotina dos jogos do próprio time e preservação do histórico |
| Competições e classificação | Competições e Classificação | Amistosos, acompanhamento do time em campeonato e classificação individual de treino, conforme os planos/regras atuais |
| Financeiro do grupo | Financeiro e Financeiro do Time; manifesto 0.13.0 | Cobranças, recebimentos, rateios, créditos e histórico |
| Planos e configuração da instância | ProjectInstaller e regras Grátis/Start | Base para níveis de acesso e comercialização por equipe |

As evidências mostram estrutura e funcionalidades documentadas. Não comprovam que todos os fluxos estejam finalizados, sincronizados com produção ou homologados como produto comercial. A base está marcada published, mas módulos consultados permanecem draft; esses rótulos não substituem validação.

Cobrança registrada no financeiro do time não equivale a transação bancária executada. Não anunciar cobrança Pix, recebimento ou estorno bancário automáticos sem integração comprovada. A mensalidade que o time paga pelo software deve ficar separada do caixa e dos créditos dos jogadores.

## Público e modelo sugeridos

Começar com responsáveis por um time amador ou grupo organizado que joga regularmente. O comprador proposto é o organizador/responsável financeiro; jogadores são usuários autorizados. Testar esse pressuposto em entrevistas e uso real.

Modelo inicial recomendado: assinatura mensal por time/projeto, com jogadores incluídos conforme limites definidos. Avaliar anual depois da experiência inicial e da capacidade de manter suporte. Os planos Grátis/Start existentes são referência técnica; nenhuma vantagem, limite ou preço foi reformulado nesta análise.

Não vender o Core inteiro nem exigir que o cliente saiba o que é base, módulo ou banco de dados. O cliente recebe acesso à operação do próprio time. O Core mantém provisionamento, planos e infraestrutura; o projeto guarda jogadores, jogos, registros financeiros e preferências do time.

## Plataformas e canais

É possível combinar nosso software e nosso site com checkout e afiliados de uma plataforma externa. O produto continua hospedado por nós; a plataforma precisa aceitar expressamente esse formato e suas condições de entrega/recorrência.

- **Hotmart:** candidata a avaliar para início em português. A documentação oficial apresenta formatos como assinatura, aplicativo e programa para baixar. Isso não é confirmação automática de aceitação de qualquer SaaS hospedado externamente. Apresentar o funcionamento real do sistema e confirmar o enquadramento antes de integrar. Fonte: https://hotmart.com/pt-br/blog/cadastrar-seu-produto-na-hotmart
- **ClickBank:** oferece produtos recorrentes e configuração de comissão para venda inicial/renovações; depende de aprovação da oferta. Eu a analisaria especialmente se houver um projeto de atender mercado internacional, idioma, suporte e conteúdo adequados. Fonte: https://support.clickbank.com/en/articles/10535175-selling-recurring-products
- **Kiwify:** não presumir adequação ao software isolado. A política de conteúdo publicada em 10/08/2026 proíbe conteúdo sem caráter educacional. Confirmar expressamente o enquadramento com a plataforma; acrescentar aulas simbólicas não é solução para contornar a regra. Fonte: https://kiwify.com.br/politica-de-conteudo/

A avaliação anterior das plataformas para cursos/arquivos digitais não confirma a elegibilidade deste software de gestão. Plataforma capaz de cobrar assinatura não implica aceitação de qualquer produto ou automação de acesso ao nosso sistema.

Afiliados fazem sentido como canal de parceiros do nicho: criadores de conteúdo sobre futebol amador, organizadores, professores e gestores de espaços esportivos interessados em indicar uma solução. São perfis a prospectar, sem contato ou parceria já estabelecidos. Listar um produto no marketplace não garante divulgação ou vendas.

Antes de fixar comissão, calcular a margem depois de taxa da plataforma, comissão, hospedagem, suporte, anúncios e reserva para reembolsos. Não definir comissão recorrente vitalícia ou preço promocional longo sem estimar esses custos e a retenção. Nenhuma projeção de faturamento foi realizada.

## O que falta para vender a assinatura

1. **Versão inicial estável:** delimitar os fluxos que serão vendidos, fechar falhas e publicar uma versão candidata, sem depender de todos os recursos futuros.
2. **Isolamento e permissões:** auditar autenticação compartilhada, planos, administrador, jogador e financeiro, além dos comprovantes e dados privados. A revisão encontrou project_user_id sem project_login_context no helper/login consultados da base Futebol. A correção feita no piloto de Afiliados não foi aplicada automaticamente ao Futebol. Isso precisa de implementação e teste antes de novos clientes independentes.
3. **Venda → acesso:** mapear produto/oferta da plataforma ao plano no Core, identificar o comprador, criar ou atualizar o projeto certo e liberar acesso sem duplicação. Não foi identificada integração de Hotmart, Kiwify ou ClickBank nos diretórios app/web consultados.
4. **Ciclo da assinatura:** receber eventos autenticados e idempotentes de aprovação, renovação, falha, cancelamento e reembolso; reconciliar com o provedor. Página de obrigado ou clique não comprovam pagamento.
5. **Fim do acesso:** definir vigência, cancelamento, período de tolerância, consulta/exportação e preservação de dados. Cancelar renovação não deve ser confundido automaticamente com apagar registros do time.
6. **Operação:** teste de restauração de banco/arquivos, atualização preservando histórico, monitoramento, suporte e capacidade para múltiplos times. O servidor compartilhado de 1 GB não foi submetido a teste de carga nesta análise.
7. **Experiência de compra:** página de vendas, demonstração com dados fictícios, primeiro acesso guiado, descrição clara dos planos, cobrança e atendimento.

Na primeira experiência pode haver onboarding assistido, com conferência real do pagamento e ativação controlada. Isso deve ser apresentado como piloto assistido, não como venda e entrega automáticas já disponíveis.

## Ordem de validação proposta

1. Definir o primeiro público: gestor de time amador/grupo recorrente, e uma lista curta de funções incluídas.
2. Fazer uma auditoria do fluxo completo da versão atual e uma lista de critérios de lançamento, em vez de usar somente o percentual de desenvolvimento.
3. Convidar três a cinco times para piloto acompanhado, após corrigir os requisitos de isolamento; registrar dificuldades e tempo de suporte. Quantidade proposta para aprendizado, não evidência estatística de mercado.
4. Validar disposição para pagar e uma oferta mensal com custos sustentáveis.
5. Confirmar a aceitação do software na plataforma escolhida e integrar pagamento/acesso, cancelamento e testes.
6. Preparar demonstração, página de vendas/captura e materiais de parceiros.
7. Abrir um programa de parceiros pequeno e medir ativação, uso recorrente, cancelamentos e margem antes de ampliar anúncios/afiliados.

## Separação das iniciativas

Sistema de Afiliados pode ser a operação de marketing e medição da divulgação. O produto Futebol continua como projeto/base própria. Não copiar cadastros de jogadores, caixa ou comprovantes para o banco de marketing; manter referências autorizadas somente quando necessárias.

O Core administra assinatura e provisionamento do cliente, enquanto o financeiro do Futebol administra as obrigações do elenco e o caixa do time. As comissões que recebemos como afiliados de terceiros também não são os pagamentos que faremos a parceiros do produto Futebol.

Conclusão: priorizar uma oferta de gestão de time amador por assinatura é coerente com a estrutura existente. Ainda não há aprovação de marketplace, preço definido, demanda paga comprovada ou liberação comercial decorrente desta análise.
