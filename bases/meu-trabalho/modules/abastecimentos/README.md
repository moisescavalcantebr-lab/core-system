# Abastecimentos

Módulo principal independente para um veículo por administrador. Uma tela registra data (preenchida com hoje), km do painel, litros, valor gasto e se completou o tanque. Permite editar e excluir com confirmação. Dados isolados por usuário; escritas com CSRF, revisão de edição e proteção contra reenvio duplicado.

A listagem mostra o valor de cada abastecimento e o total gasto no rodapé. O resumo da tela e o painel da dashboard mostram gasto no mês calendário atual, total gasto, último consumo calculado e consumo médio ponderado pelos litros dos intervalos completos.

## Cálculo

O primeiro tanque cheio inicia a referência, sem calcular consumo. O próximo tanque cheio calcula distância desde essa referência dividida pela soma dos litros abastecidos depois dela, incluindo abastecimentos parciais. O volume do tanque de partida não entra no denominador. Registros anteriores ao primeiro tanque cheio entram nos gastos, mas não no consumo. Edições e exclusões recalculam o histórico. A média usa apenas intervalos completos; não é média simples das médias.

Informe km do painel sem separador de milhar. Litros aceitam até três casas decimais e valor até duas, com vírgula ou ponto decimal. Datas futuras, valores não positivos e sequência de quilometragem incompatível com as datas são rejeitados. Dois abastecimentos no mesmo dia são permitidos com quilometragens diferentes.

## Instalação

Disponível no Laboratório para as bases Financeiro e Meu Trabalho. Na tela de módulos da base, use **Ver disponíveis**, abra Abastecimentos e selecione **Instalar**. Depois sincronize os módulos no projeto existente quando definido. Manifesto inclui menu, cópia da tela e esquema idempotente. Tabela própria: fuel_fillings. Nenhuma base ou projeto existente foi alterado. Atualizações e desinstalação devem preservar os registros.

Pode ser utilizado em um projeto financeiro, mas esta versão guarda somente os abastecimentos: não gera despesas no Financeiro. A integração poderá ser adicionada depois sem exigir Financeiro para funcionar.

## Validação

php modules/abastecimentos/tests/check.php

Docker com banco temporário exclusivo: docker exec -e FUEL_MYSQL_TEST=1 app_php php /var/www/html/modules/abastecimentos/tests/check.php
