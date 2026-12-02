# Modulo Classificacao

No Futebol, o módulo continua instalado como motor de cálculo e armazenamento das competições. O acesso independente é redundante: campeonato apresenta Desempenho do Meu Time, treino apresenta a classificação individual e encerramentos usam os dados no histórico. O manifesto específico do Futebol não oferece menu próprio; a navegação permanece dentro da competição. O manifesto genérico do catálogo conserva seu menu para outras bases. Não desinstalar o módulo nem excluir suas tabelas para limpar o sidebar.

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

Antes de haver partidas conferidas, os indicadores ficam sem valor (traço), exceto posição/pontos iniciais já informados para campeonato em andamento. Depois da primeira partida, zero é um valor válido. O resumo fica no topo, acima da próxima partida; a ação Classificação abre a página completa e a configuração das colunas.

Remover uma coluna preenchida exige confirmação no navegador e no servidor. A configuração altera apenas active_fields: os registros das partidas e os valores antigos de classification_rows são preservados. Reativar uma coluna recupera o valor calculado. Colunas sem dados podem sair sem confirmação. O campo Time permanece obrigatório.

Tabelas antigas e suas linhas são preservadas, mas o campeonato passa a exibir apenas o Meu Time. O vínculo com a competição permanece fixo. O menu independente é ocultado somente no Futebol. O cálculo individual de treinos e a estrutura compartilhada de outras bases continuam disponíveis; reorganizar o treino será uma etapa separada.

## Cartões do Meu Time

Campeonatos com cartões habilitados oferecem Amarelos e Vermelhos como colunas da classificação. A soma usa yellow_cards_a e red_cards_a das partidas finalizadas e conferidas, uma vez por partida, sem somar novamente os eventos por jogador nem os cartões do adversário. Antes das primeiras partidas, os valores são ausentes; após partidas, zero é válido. Eventos identificam os jogadores no histórico, sem criar uma área individual nova nesta etapa. Totais e configuração são preservados no arquivo de encerramento. Treinos permanecem fora desta adaptação.

## Catálogo individual do Treino

Treino usa catálogo próprio: Classificação (colocação), Jogador, Posição do jogador (sigla atual sem sufixo), Jogos disputados, Pontos por resultado (3/1/0), V/E/D, Aproveitamento por resultado, Gols registrados, cartões individuais, participações, frequência e última participação. Indicadores coletivos opcionais mantêm os cálculos anteriores, com rótulos explícitos de gols/saldo da equipe nas participações. Os gols individuais e cartões somam eventos ativos de partidas finalizadas, vinculados ao jogador presente; não atribuem ajustes agregados do placar a um autor.

Configurações antigas com campos genéricos passam a incluir Gols registrados como ponto de partida, ainda configurável. Na exibição e edição de treinos abertos, Grupo/Categoria são unificados em Posição do jogador, Score em Pontos por resultado e Pontos Presença em Participações confirmadas. Os registros numéricos anteriores permanecem nos dados calculados; não há migração destrutiva de partidas, eventos ou arquivos encerrados. O catálogo completo continua configurável e a prévia do painel usa no máximo sete colunas selecionadas, priorizando identidade, jogos, pontos e gols. A colocação é recalculada segundo a ordenação configurada, com pontos, frequência, nome e ID como desempates; ordenar por Classificação mantém o critério principal de pontos.

O encerramento recalcula a classificação enquanto o treino está aberto e arquiva também catálogo, configuração normalizada e linhas. Arquivos antigos preservam os campos originais; os novos preservam os rótulos individuais. O Campeonato conserva catálogo coletivo, posição oficial manual, totais e evolução existentes. Testes: football_classification_training_cases.php dentro de football_tracking_test.php e football_training_classification_ui.cjs.

## Resumo e evolução do campeonato

O resumo ocupa a largura do painel, acima da agenda e dos resultados, e usa as colunas escolhidas na configuração. A página completa apresenta o geral atual na primeira linha e a evolução acumulada após cada partida conferida, da mais recente para a mais antiga. Data, adversário, placar e rodada identificam cada jogo. No celular, cada atualização vira um bloco com rótulos dos indicadores. Pontuação inicial entra nos pontos acumulados; aproveitamento considera apenas os jogos acompanhados. Não são criadas colunas predefinidas novas.

A posição oficial continua manual e aparece apenas no geral: não existe histórico de posição por partida. A evolução segue data do jogo e ID como desempate, exclui revisão/agendamentos/cancelamentos e é recalculada após correções. Novos encerramentos preservam também a evolução no snapshot (versão 2). Arquivos antigos sem evolução são reconstruídos dos resultados preservados e identificados na tela.


## Desempenho do Meu Time no Campeonato

Campeonato acompanha apenas o desempenho do próprio time. Não solicita nem exibe posição oficial; a classificação individual do Treino permanece disponível. O cadastro desde o início começa com zero pontos; em andamento exige somente a pontuação inicial. Totais e evolução somam três pontos por vitória e um por empate apenas após conferência. A tabela passa a se chamar Desempenho do Meu Time. Colunas e posições antigas permanecem armazenadas, inclusive nos arquivos encerrados, mas a posição não é oferecida ou apresentada nas telas de Campeonato.
