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
