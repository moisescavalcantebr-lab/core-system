# Modulo Jogadores

Modulo de teste para bases do segmento esportivo.

## O que ele entrega

- Tabela `players`.
- Listagem de jogadores.
- Cadastro, edicao e exclusao.
- Status ativo/inativo.

## Como deve ser usado

Este modulo fica na biblioteca raiz `modules/jogadores`.
Ao preparar uma base de segmento, o instalador deve copiar os arquivos definidos em `module.json` para a base e executar `database/schema.sql` no banco do projeto/base.

Por enquanto ele esta isolado para teste e nao altera a `bases/base`.

## Ranking de participacao no Gratis

Nos cards, cada presenca confirmada em amistoso externo finalizado conta uma participacao, com o mesmo peso para titulares e reservas. Jogos agendados, ao vivo, em conferencia ou cancelados nao contam. O ranking compara os jogadores ativos; empates compartilham a posicao (1, 1, 3), e quem nao tem participacoes fica sem posicao. A consulta nao altera dados e nao substitui a classificacao de competicoes. Start permanece com seu comportamento anterior ate a definicao de suas regras.
