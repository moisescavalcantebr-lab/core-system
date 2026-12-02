# Área do jogador — primeira etapa

> Atualização posterior: o cadastro público e os convites foram adaptados em Jogadores 0.5.0. Consulte `futebol-cadastro-solicitacoes.md`; as observações de escopo desta primeira etapa permanecem como registro histórico.

Implementação local em 27/10/2026, preparada para avaliação antes de definir disponibilidade e outras operações do jogador.

## Navegação e acesso

- PLAYER tem Início, Partidas, Competições, Meu Financeiro e Meu Perfil. O endereço antigo de Perfil conduz ao novo início após o login. A troca obrigatória de senha continua no fluxo existente.
- A política está centralizada em `meu_time/player_access.php`, utilizada somente nas rotas específicas do jogador. Não houve alteração na autenticação central do projeto.
- Cada consulta do portal exige conta ativa, plano Start ou superior e exatamente um jogador ativo vinculado ao usuário da sessão. Identificadores enviados na URL não escolhem o jogador autenticado. Contas bloqueadas e sessões antigas após mudança de plano são recusadas nessas rotas.
- Os controles pessoais de comprovantes e saques também verificam a política quando o papel é PLAYER. As permissões de administração e o papel FINANCE existente foram preservados.

## Consultas

- Início destaca a partida ao vivo ou a próxima agendada e mostra participação conferida e resumo financeiro do próprio jogador.
- Partidas apresenta a agenda das competições ativas. O filtro de convocações mostra somente escalações publicadas. Resultados das competições encerradas ficam no histórico correspondente.
- Escalação é apresentada a partir dos registros salvos e somente após confirmação administrativa ou início/finalização do jogo. Rascunhos não revelam os jogadores selecionados. Consultar não escala, copia Meu Time, confirma presença ou preenche snapshots históricos.
- Placar em revisão não aparece como resultado final. Eventos e placar não têm botões de alteração na área do jogador.
- Campeonato reutiliza os cálculos de pontos iniciais e evolução das partidas conferidas, sem posição oficial.
- Treino consulta a classificação salva/arquivada sem reconstruir a tabela ao abrir. Tabela ativa é necessária para publicar a classificação corrente.
- Competições em rascunho não são divulgadas. Histórico usa as competições finalizadas e preserva os arquivos existentes.

## Perfil e financeiro

- Meu Perfil permite foto JPG/PNG/WebP de até 2 MB, sincronizada com a conta e o cadastro do jogador, e alteração de senha, com confirmação da senha atual. Nome, papel, vínculo, camisa e posição não são campos editáveis pelo jogador. A rota antiga de gravação de Perfil é redirecionada para o novo perfil para PLAYER, sem realizar a alteração antiga.
- Meu Financeiro mantém cobranças, crédito disponível/reservado, comprovantes, transferências consultivas e solicitações pessoais já existentes. Aprovação e movimentação administrativa permanecem com os responsáveis atuais.
- O cadastro público e as regras de criação/liberação de conta não foram ampliados nesta etapa.

## Limpeza e compatibilidade

Retirados das telas do jogador os botões antigos Confirmar/Não vou e o acoplamento entre disponibilidade e escalação. O endereço `partidas_confirm.php` permanece como resposta de compatibilidade sem gravar dados. O pagamento por partida continua desativado.

`partidas_lineup.php` passou a utilizar a mesma consulta de detalhe, e `resultados.php` encaminha para a lista atual de finalizadas. A lógica compartilhada de acesso e apresentação fica em Meu Time, evitando cópias independentes em Partidas e Competições.

As menções antigas a posição oficial e cópia automática na criação foram corrigidas na documentação atual. Documentos de entregas antigas ficam identificados como históricos.

Não foram removidas tabelas, partidas, cobranças, vínculos financeiros ou backups. A pasta aninhada `bases/futebol/modules/partidas/partidas` contém 26 arquivos de uma cópia antiga e é candidata a uma auditoria específica do empacotamento: não há referência literal nos instaladores/scripts consultados, mas isso não comprova que toda integração externa deixou de utilizá-la. Não foi apagada nesta etapa.

Os scripts descartáveis de transformação criados durante esta sessão foram removidos após aplicação (nove scripts da sessão); o resultado mantido é o código do catálogo/base, a documentação e os testes reproduzíveis em `scripts/tests`.

## Validação

- `football_start_dashboard_test.php` + `football_player_area_cases.php`: conta revogada com sessão aberta, plano Grátis, jogador inativo, vínculo ausente/duplicado, conta inexistente, rascunho privado, convocação publicada, revisão, arquivo de treino, pontos iniciais, consultas sem alterações no banco, isolamento financeiro e perfil com CSRF/senha atual.
- `football_player_area_ui.cjs`: oito telas em 1280/768/390/360, sem ações administrativas, sem exposição do rascunho e sem rolagem horizontal.
- Regressões `football_tracking_test.php` e `football_championship_test.php`: fluxos administrativos e endpoints antigos sem alterações de escala ou financeiro.

Para atualizar outro projeto, sincronizar Meu Time, Partidas, Competições e Financeiro/Financeiro do Time, além dos arquivos de menu e das pontes de Perfil da base Futebol. Nenhuma publicação em produção foi feita nesta etapa.

## Próxima análise

Definir disponibilidade independente da escalação, cadastro público com aprovação, dados pessoais adicionais editáveis e uma matriz específica para FINANCE. Não reativar o endpoint antigo para implementar disponibilidade.
