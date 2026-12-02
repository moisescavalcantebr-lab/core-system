# Acompanhamento do meu time

## Campeonato

Competicoes acompanha os jogos do proprio time, nao organiza jogos entre terceiros nem a tabela de todos os clubes. A equipe do projeto ocupa o lado A; o lado B e o adversario. O nome do lado A fica salvo na partida e e preservado na edicao.

Resultados finalizados acumulam vitorias, empates, derrotas, gols, saldo e pontos (3/1/0). O acompanhamento se chama Desempenho do Meu Time e nao solicita ou apresenta posicao oficial, pois nao acompanha os outros clubes. Pontos iniciais permitem comecar o acompanhamento com um campeonato em andamento.

O campo legado `competitions.official_position` permanece armazenado por compatibilidade, sem edicao manual nas telas atuais. Com partidas cadastradas, a edicao preserva a estrutura da competicao e seus dados historicos.

## Treino em Partidas

Novos treinos dependem das duas formacoes ativas em Meu Time. A restricao e validada no servidor, nao somente na interface. A regra comercial de plano existente foi mantida.

Criar uma partida agenda o jogo; a copia de nomes, configuracao de campo, jogadores e lados de Meu Time para `matches` e `match_lineup` ocorre na preparacao explicita pelo administrador. Jogadores disponiveis nao sao automaticamente inscritos no treino. `matches.lineup_snapshot_at` impede recopia ate mesmo quando a escala original era vazia. Alterar nomes, posicoes ou elenco em Meu Time nao remonta uma partida existente.

Partidas antigas que ja possuem escala permanecem intactas. Nao e feito preenchimento com o elenco atual em jogos finalizados. A preparacao da escala usa transacao, com rollback se a copia falhar.

## Classificacao e participacao

Classificacao foi instalada na base Futebol. No treino, sua tabela individual continua vinculada a competicao/periodo e contabiliza o resultado do lado em que cada jogador estava na partida: vitoria 3, empate 1, derrota 0. O recalculo e repetivel.

Essa classificacao NAO e o ranking geral de participacao. O ranking de participacao contabiliza partidas finalizadas com presenca registrada; consultar ou estar escalado nao acrescenta participacao.

## Retirada do Treino antigo

O modulo `treino` esta aposentado: manifesto sem menu, sem schema de instalacao ativo e endpoints redirecionados para Meu Time. Nao existe mais uma segunda tela funcional para montar os mesmos times. A sincronizacao atualiza os endpoints antigos e remove seu item da navegacao sem precisar atualizar o layout do projeto.

Arquivos minimos de compatibilidade e tabelas legadas foram preservados deliberadamente. Nenhum dado de `training_roster` ou `training_settings` e apagado. Partidas nao le essas tabelas nem as cria no fluxo novo. A limpeza fisica do legado pode ocorrer em uma migracao futura; nao e necessaria para usar o fluxo novo.

## Atualizacao e testes

Depois do deploy, sincronizar TODOS os modulos do projeto para atualizar Meu Time, Competicoes, Partidas e o redirecionamento de Treino, alem de instalar Classificacao. Atualizar somente Partidas nao instala os arquivos novos de Classificacao.

Validacoes locais:

- `docker exec app_php php /var/www/html/scripts/tests/football_tracking_test.php`
- `docker exec app_php php /var/www/html/scripts/tests/football_modules_test.php`
- `docker exec app_php php /var/www/html/scripts/tests/team_formations_test.php`

O teste integrado usa um banco temporario e cobre campeonato do proprio time, pontos iniciais, preparacao explicita, independencia do historico, bloqueio com uma formacao, classificacao individual, rollback, CSRF, acesso e preservacao do legado.
