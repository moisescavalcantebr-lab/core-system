# Páginas do Sistema — publicação em 30/10/2026

Perfil, Configurações, Upgrade e confirmação de upgrade receberam o padrão visual compartilhado: seções de formulário, prévias de imagens, ações, cartões, seleção de ciclo e adaptação ao celular. Temas e dados configurados foram preservados.

## Validação local

- Sete bases e quatro projetos locais atualizados; os projetos de teste locais não foram enviados ao servidor.
- Bootstrap, autorização, consultas anteriores à renderização, handlers de salvamento, helpers de pagamento e configurações de projeto preservados por conferência de hashes.
- 165 prévias com dados fictícios, abrangendo os 11 destinos locais.
- 90 combinações visuais em desktop/celular, temas claro, escuro e Sunset, com os estados de saldo suficiente/insuficiente. Sem envio de formulário, compra ou acesso a dados reais.
- Capturas de Perfil, Configurações e Upgrade revisadas. Conferências dos dois sincronizadores sem pendências.
- Manifesto gerado pelos arquivos do host e conferido dentro do container: 83 arquivos idênticos byte a byte, comprovando o alinhamento do código local em disco com o Docker.

## Publicação

Pacote restrito a CSS, dois corpos de apresentação e dois sincronizadores. SHA-256: `ea36dea97e147c3f47ad54bc477cfe00b0f7eef8e29adfa848e9e0ea1f4b87c2`.

Backup privado dos arquivos alterados e plano de reversão: `/opt/private-core-update/system-pages-20261031T000440Z-46W1bB8k` (identificador em UTC; publicação em 30/10 no horário de São Paulo).

Sete bases e três projetos existentes atualizados no servidor. Os corpos foram aplicados sobre cada arquivo existente para preservar a autorização e as consultas específicas de cada destino. Campos personalizados diferentes bloqueiam a aplicação antes da substituição. Não foram executados schemas, migrações, sincronização de módulos ou alterações em contas, carteiras e dados dos projetos.

CSS compartilhado e importações versionadas conferidos em todos os destinos. Os layouts das bases/projetos recebem versão de arquivo no link principal do CSS. Arquivos PHP e hashes das rotinas de negócio foram conferidos. O Apache recebeu somente um reload; o container e o contador de reinicializações do MySQL permaneceram iguais.

Relatórios e manifesto local em `_deploy/system-pages-session/` e `_deploy/system-pages-host-manifest.json`. A conferência pública posterior verifica CSS versionado e redirecionamento de autenticação das quatro páginas nos três projetos.

## Conferência final

O CSS público atualizado foi confirmado nos projetos Marketing, Meu Trabalho e Sabiá FC, versão `343a6a2647d9`. As 12 rotas protegidas (quatro por projeto) redirecionaram corretamente o visitante anônimo. Resultado em `_deploy/system-pages-public-check.json`. Os sincronizadores locais terminaram novamente sem arquivos pendentes.

Durante a primeira conferência pública houve timeouts HTTP e, depois, timeout no banner SSH. As sessões de manutenção foram encerradas com erro. Uma consulta posterior retornou HTTP 200, e o usuário confirmou que o servidor estava atualizado e funcionando. As verificações públicas foram então concluídas pelo cliente externo. Não houve reinício manual, troca de plano ou alteração adicional de serviços pelo agente nessa recuperação. A causa transitória não foi confirmada e não deve ser atribuída à RAM sem novo diagnóstico.
