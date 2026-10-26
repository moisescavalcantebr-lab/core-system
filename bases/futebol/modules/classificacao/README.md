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

A criação de Campeonato oferece a opção de criar sua tabela e escolher colunas. Os dois registros são salvos na mesma transação; se a tabela falhar, o campeonato é revertido. Sem a opção, ainda é possível criar a tabela posteriormente dentro do campeonato.

A tabela acompanha somente o Meu Time. A linha é calculada a partir das partidas finalizadas e conferidas do campeonato, somando a pontuação inicial. Jogos em revisão não contam. Posição oficial vem da configuração do campeonato. Aproveitamento considera somente as partidas acompanhadas. Não são administrados adversários.

Antes de haver partidas conferidas, os indicadores ficam sem valor (traço), exceto posição/pontos iniciais já informados para campeonato em andamento. Depois da primeira partida, zero é um valor válido. O resumo fica abaixo da próxima partida; a ação Classificação abre a página completa e a configuração das colunas.

Remover uma coluna preenchida exige confirmação no navegador e no servidor. A configuração altera apenas active_fields: os registros das partidas e os valores antigos de classification_rows são preservados. Reativar uma coluna recupera o valor calculado. Colunas sem dados podem sair sem confirmação. O campo Time permanece obrigatório.

Tabelas antigas e suas linhas são preservadas, mas o campeonato passa a exibir apenas o Meu Time. O vínculo com a competição permanece fixo. O menu independente é ocultado somente no Futebol. O cálculo individual de treinos e a estrutura compartilhada de outras bases continuam disponíveis; reorganizar o treino será uma etapa separada.

## Cartões do Meu Time

Campeonatos com cartões habilitados oferecem Amarelos e Vermelhos como colunas da classificação. A soma usa yellow_cards_a e red_cards_a das partidas finalizadas e conferidas, uma vez por partida, sem somar novamente os eventos por jogador nem os cartões do adversário. Antes das primeiras partidas, os valores são ausentes; após partidas, zero é válido. Eventos identificam os jogadores no histórico, sem criar uma área individual nova nesta etapa. Totais e configuração são preservados no arquivo de encerramento. Treinos permanecem fora desta adaptação.
