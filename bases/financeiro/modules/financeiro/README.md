# Modulo Financeiro

Modulo financeiro geral para bases e projetos.

## Primeira versao

- Categorias financeiras.
- Lancamentos de entrada e saida.
- Identificacao de quem pagou ou recebeu.
- Integracao opcional com outros modulos, como jogadores.
- Status pendente, pago e cancelado.
- Resumo de entradas, saidas e saldo.

## Ideia futura

Este modulo pode evoluir para mensalidades, assinaturas, doacoes, caixa, contas a pagar, contas a receber e relatorios por plano.

## Integracao atual — 0.2.0

O modulo mantem o registro unico de movimentos em finance_entries e as categorias em finance_categories. A navegacao interna compartilhada fica em web/admin/financeiro/navigation.php. Projetos sem addon preservam o modo configurado e nao recebem campos, regras ou secoes esportivas.

O addon financeiro_futebol acrescenta o contexto efetivo team, identificacao por jogador/pessoa/empresa, categorias recomendadas e secoes internas por meio de financeTeamNavigationItems e financeTeamCategoryTemplate. Seu manifesto nao cria outro menu financeiro. A visao geral inclui todos os movimentos, inclusive legados; consultas por jogador sao filtros e historicos do mesmo financeiro.

Contas, transferencias e creditos especificos do elenco ainda sao fornecidos pelo addon por compatibilidade. Nao houve extracao de tabelas nem migracao de valores para o modulo geral nesta versao. As categorias pessoais permanecem como padrao da base Financeiro; a base Futebol fornece seus proprios padroes esportivos.

## Padrão visual do Financeiro no Futebol

A navegação compartilhada carrega workspace_appearance.php quando o addon financeiro_futebol está ativo. As onze seções administrativas usam os mesmos cards de 10 px, botões, campos, tabelas e espaçamentos. O destaque da seção atual e os formulários acompanham o padrão recente do Futebol. As regras ficam limitadas à página marcada pela navegação do addon; o Financeiro pessoal e as telas próprias dos jogadores mantêm sua apresentação.

Em celular, a navegação se organiza em duas colunas, os campos e cards se adaptam e as tabelas extensas mantêm rolagem dentro do próprio bloco. Os filtros de cobranças e histórico por jogador compartilham o mesmo alinhamento. O formulário de categorias adapta a quantidade de colunas à largura disponível, inclusive em tablets. A alteração é de apresentação, sem mudar saldos, operações, permissões ou schema.


## Visual do resumo financeiro do futebol

No contexto Financeiro do Time, o resumo do dashboard usa o mesmo cabeçalho Caixa do time, cards arredondados, tipografia, botões e espaçamento nos planos Grátis e Start. A apresentação mantém gráficos e períodos disponíveis em cada plano e preserva o resumo de créditos exclusivo do Start, sem repetir cabeçalho ou saldo. O estilo é restrito ao financeiro do futebol; cálculos e lançamentos permanecem os mesmos.
