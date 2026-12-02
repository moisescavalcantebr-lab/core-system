# Banco lateral no celular

Em telas de até 900 px, o campo aparece à esquerda e o banco à direita. O banco usa duas colunas, com limite existente de oito reservas (quatro linhas). O dimensionamento do campo não depende da quantidade de reservas. A altura mínima móvel comporta o banco completo; o computador preserva as regras anteriores.

O ajuste fica em `modules/meu_time/web/admin/meu_time/appearance.php`, sincronizado com as duas cópias da base Futebol e as duas do projeto Sabiá FC. Não altera a escalação, os limites, as posições salvas ou o financeiro.

Validação local: teste integrado de formações e bancos; teste visual em 320, 360, 390, 768, 901, 1024, 1183, 1194, 1280 e 1440 px; oito reservas, bancos assimétricos e vazios, ausência de sobreposição entre campo e banco, nomes dentro do banco, ações acessíveis e ausência de rolagem interna no banco ou horizontal na página. Capturas móveis de 320 e 390 px revisadas.

Publicação: `/opt/private-core-update/short-links-mobile-20261103-YXyP6P`. Backup do código e banco antes da ativação; 22 arquivos verificados no host e Docker. Testes reais de lista, destinos HTTPS, solicitação, revisão, confirmação rápida e escalação aprovados. Dados de negócio do Core e projeto, configurações privadas e metadados preservados. Apenas o Sabiá FC existe no servidor entre os projetos locais deste pacote; as bases receberam o helper compartilhado.

## Dois times no computador

Publicado em 03/11/2026: campos e bancos agrupados à esquerda, disponibilizando a largura restante para os jogadores disponíveis. Em telas menores, preserva a largura necessária para os nomes em campo. A grade da lista usa o espaço disponível; o teste com trinta jogadores exibiu vinte e cinco na primeira página em 1183 × 553 px. A paginação permanece como alternativa quando o elenco excede o espaço da tela. Visualização com um time e layout móvel preservados. Testes de formações e bancos aprovados em todas as dimensões já cobertas.

Release: `/opt/private-core-update/team-desktop-left-20261103-EemviD`. Cinco arquivos iguais no host e Docker; backup de código e banco, renderização autenticada da página e proteção HTTP aprovados. Dados de negócio, Core e configurações privadas preservados.
