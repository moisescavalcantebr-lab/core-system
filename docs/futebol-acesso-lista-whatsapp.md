# Dois links por jogador na lista do WhatsApp

Preparado e publicado em 03/11/2026, após o usuário aumentar a RAM do Droplet para 2 GB e ligá-lo novamente.

## Fluxo aprovado

A lista contém apenas jogadores ativos do elenco, independentemente de já possuírem login. Cada nome tem **Confirmar presença** e **Solicitar acesso**. O primeiro mantém a tela rápida somente de presença. O segundo pede apenas nome, usuário e senha e cria uma solicitação pendente para o cadastro existente indicado pelo link.

O administrador confere a identidade e aprova ou recusa. Nenhuma conta ou novo jogador é criado no envio. O vínculo só é efetivado pela aprovação administrativa já existente e é restrito ao jogador indicado. O contato mostrado na conferência vem do elenco, e a interface explica que deve ser confirmado com a pessoa. Se os dados não corresponderem, o administrador recusa a solicitação.

Não há operação de reativação neste recurso. Se já existe conta ou vínculo anterior, o formulário não cria outra conta; orienta entrar quando o acesso é válido ou tratar o acesso diretamente com o administrador. Reativação continua fora deste fluxo.

Não há alterações no login nem nas regras de pagamento. Não foram adicionadas tabelas ou colunas. As solicitações usam `player_registration_requests`, com `invited_player_id` obrigatório neste fluxo e `invitation_id` vazio, preservando o fluxo geral de cadastro/convites. O contrato de cópia de Jogadores inclui a nova página pública.

## Validação

- Teste HTTP com banco temporário: somente elenco ativo na lista, dois links por nome, formulário de três campos, CSRF e nonce, reenvio sem duplicidade, senha protegida, destino fixo ignorando ID forjado, pendência sem liberar acesso, bloqueio de nova conta para quem já possui conta, confirmação obrigatória do admin, bloqueio de alvo diferente e de criação de novo jogador, aprovação mantendo cadastro esportivo, login do aprovado e links anteriores ao reset recusados.
- Regressão do cadastro geral passou: limites/concorrência, convite, recusa e rollback.
- Layout e cópia conferidos em 320/360/390/1280px. Sem campos extras de contato/esporte ou opção de reativação no pedido público.

Manifesto: `_deploy/player-access-links-manifest.json` (28 arquivos locais). Testes: `football_presence_links_test.php`, `football_presence_links_ui.cjs`, `player_access_request_ui.cjs`, `player_registration_test.php`.

## Publicação concluída

Release privada: `/opt/private-core-update/player-access-links-20261103-EhTyPa`. 28 arquivos: 18 existentes atualizados e 10 novos. Código e banco do projeto copiados antes da ativação, com integridade gzip verificada. Schema de solicitações existente compatível; nenhuma tabela ou coluna criada.

Conferência em produção como www-data: lista com dois links, formulário público com somente nome/usuário/senha, painel de conferência e presença rápida sem opções de pagamento. Nenhuma solicitação, aprovação ou conta real foi criada nos testes. Contagens e checksums dos dados de negócio e Core permaneceram iguais; configurações privadas e chaves existentes preservadas. Todos os arquivos publicados conferidos por hash.

Na verificação inicial após o upgrade, o host reconheceu 1,9 GiB de RAM, com 1,2 GiB disponíveis; Apache/PHP e phpMyAdmin ativos e MySQL saudável. A indisponibilidade anterior bloqueou apenas a publicação, sem envio parcial do pacote. O login não foi alterado nesta atualização. É necessário gerar/copiar novamente a lista para os dois links aparecerem no WhatsApp.
