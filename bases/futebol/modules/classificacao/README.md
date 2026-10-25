# Modulo Classificacao

Modulo geral para rankings e tabelas de classificacao.

Cada tabela define seus proprios campos ativos. Assim a mesma estrutura pode atender futebol, torneios, rankings, concursos, grupos e outros segmentos.

## Primeira versao

- Cria tabelas de classificacao.
- Permite escolher campos ativos.
- Permite cadastrar linhas manualmente.
- Ordena por posicao, pontos, score ou nome.

## Ideia futura

Depois este modulo pode receber calculo automatico vindo de partidas, inscricoes ou resultados, mas a versao inicial fica manual para ser facil de adaptar.

## Campeonato na base Futebol

A classificação do campeonato é acessada dentro de Competições, sem item independente na barra lateral do Futebol. O painel exibe as colunas configuradas e permite criar/configurar a tabela ou gerenciar seus times. O vínculo com a competição fica fixo após a criação.

As linhas do campeonato são informadas manualmente; os resultados do Meu Time e a posição oficial da competição permanecem separados. Consultar o painel não recalcula nem substitui as linhas. O nome do time é obrigatório, inclusive para tabelas antigas sem a coluna name selecionada. Editar uma linha preserva os valores dos campos ocultos. Excluir e editar validam o vínculo entre linha e tabela.

A estrutura compartilhada continua reutilizável por outras bases. O cálculo individual existente de treinos é preservado; sua reorganização será uma etapa separada. Não há migração ou alteração de dados na instalação desta adaptação.
