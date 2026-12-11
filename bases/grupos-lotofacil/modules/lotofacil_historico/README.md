# Laboratório Lotofácil

O módulo acompanha a base Grupos Lotofácil. No projeto instalado, o menu administrativo **Laboratório Lotofácil** abre o painel com a sessão do próprio projeto. As estatísticas, backtests e cartelas virtuais usam tabelas próprias dentro do banco daquele projeto.

## Atualização de um projeto existente

1. Faça o backup do projeto e aplique o schema aditivo de `database/schema.sql` pelo mecanismo de atualização da instalação. Todas as tabelas novas usam `CREATE TABLE IF NOT EXISTS`.
2. Distribua os arquivos conforme `module.json`. O PHP de linha de comando fica em `app/lotofacil-lab` e usa `app/config/database.php` do projeto. Os arquivos de histórico devem ficar em armazenamento privado do servidor.
3. Com o histórico oficial extraído, execute `php app/lotofacil-lab/import.php --validate DIRETÓRIO/rows ÚLTIMO_CONCURSO` e depois `php app/lotofacil-lab/import.php --import DIRETÓRIO/rows ÚLTIMO_CONCURSO`. A importação já atualiza a análise e o preparo seguinte. Valide também a contagem das tabelas de concursos do grupo.
4. Execute `php app/lotofacil-lab/backtest.php` se o painel precisar exibir uma execução retrospectiva. O comando é idempotente para a mesma configuração e histórico.
5. Teste `php app/lotofacil-lab/sync.php` antes de cadastrar uma execução periódica a cada 15 minutos no ambiente do projeto. Use o PHP com PDO MySQL e cURL. Em ambientes permanentes, `sync.php --watch` é uma opção equivalente. Use apenas uma das formas.

Se a consulta direta à CAIXA estiver temporariamente indisponível, salve a resposta JSON oficial em armazenamento privado e execute `php app/lotofacil-lab/sync.php --official-file ARQUIVO_JSON_OFICIAL`. Para concursos consecutivos faltantes, importe um arquivo por vez em ordem. A importação aplica as mesmas validações e aciona o mesmo ciclo.

A coleta incremental lê a CAIXA e grava somente concursos faltantes. As tabelas de membros, cartelas do grupo, comprovantes e Financeiro ficam fora do laboratório.

Para gerar o próximo lote manualmente, confirme o horário oficial e execute `php app/lotofacil-lab/virtual.php generate CONCURSO CORTE_ISO8601`. O sincronizador também aceita `LOTO_SYNC_NEXT_CONTEST` e `LOTO_SYNC_NEXT_CUTOFF` quando o horário de um concurso específico foi verificado. Sem esses dados, registra o preparo após a importação. A conferência ocorre no ciclo.

## Cartelas virtuais 1.1

Instalações existentes devem conferir se há combinações legadas duplicadas e aplicar `database/upgrade-1.1.sql` uma vez antes de publicar o PHP novo. A migração habilita o modo manual e cria a chave única de dezenas por concurso. Em instalações novas, o schema já contém essas definições.

No painel, a aba **Cartelas virtuais** permite gerar pelo aleatório sem filtros, pelo aleatório com as faixas fixas ou informar uma cartela manual. A entrada manual mostra sua aderência sem bloquear combinações fora das faixas. Combinações duplicadas são recusadas em qualquer modo. Depois da primeira gravação, o sistema preserva o horário de corte do concurso.

## Ordens de cartelas 1.2

Aplique `database/orders.sql` nas instalações existentes antes de distribuir a atualização. Em **Financeiro → Ordens de cartelas**, defina o valor padrão. O primeiro vínculo bem-sucedido fixa esse preço no concurso. Em **Concursos**, crie o concurso. No Laboratório, revise e vincule uma cartela a um membro antes do corte. A ordem pendente reserva saldo enquanto está no prazo. Em **Financeiro → Ordens de cartelas**, confirme com comprovante para registrar a compra, debitar o saldo e adicionar a cartela ao concurso. Membros com saldo insuficiente recebem um aviso em **Meus concursos**.

## Grupos por cotas 1.3

Para atualizar uma instalação 1.2, aplique `database/quotas.sql` antes de publicar o PHP. Em instalações novas, as definições já estão nos schemas completos. Um concurso existente mantém o modelo por membro. Os novos concursos abrem no modelo por cotas.

Cada cota ocupa uma posição única de 1 a 50 no concurso. As posições 1 a 10 formam o primeiro grupo, as posições 11 a 20 formam o segundo, e assim por diante. Uma ordem pendente ocupa a posição. Ao cancelar, a posição volta a ficar disponível. Um membro pode ter mais de uma cota. Ele vê somente os grupos em que tem cartela confirmada.

Nos concursos por cotas, um lançamento de resgate deve reunir cartelas de um único grupo. A parcela integral do grupo é dividida entre suas cotas confirmadas. Se a divisão deixar centavos, as primeiras cotas confirmadas em ordem numérica recebem um centavo a mais até fechar o total. A regra anterior fica disponível para concursos já registrados.
