# Área do jogador: revisão após as atualizações

> A primeira etapa foi implementada posteriormente nesta mesma data. Consulte `futebol-acesso-jogador-etapa1.md` para o estado atual. A análise abaixo registra o diagnóstico anterior à implementação.

Análise estática do catálogo e do projeto local em 27/10/2026. Este documento distingue o comportamento existente da proposta para a próxima etapa. As permissões e telas ainda não foram alteradas nesta revisão.

## Base existente

- O acesso individual e o cadastro público são oferecidos a partir do Start por `playerAccessFeatureEnabled`. No Grátis, o administrador continua gerenciando o jogador sem exigir uma conta.
- Existem rotas próprias para partidas, escalação, resultados, competições, regras e financeiro, mas o menu atual do jogador oferece somente Meu Financeiro e Perfil.
- O login exige uma conta ativa e redireciona o não administrador para Perfil. A troca obrigatória de senha já existe.
- O jogador é identificado pelo vínculo `players.user_id`. O financeiro exige um único jogador vinculado e consulta cobranças, créditos, transferências e solicitações do usuário autenticado.
- O pagamento por partida já foi desativado: o endpoint antigo apenas informa que os pagamentos são tratados no Financeiro.
- A conta FINANCE tem permissões adicionais em determinados controladores, como gestão de saques, apesar de compartilhar parte do menu do jogador.

## Divergências encontradas

| Área | Comportamento existente | Adequação necessária |
| --- | --- | --- |
| Entrada | Jogador vai para Perfil | Início próprio, com próxima partida, convocação e situação financeira pessoal |
| Menu | Apenas Meu Financeiro e Perfil | Expor as páginas do jogador que forem aprovadas, usando o padrão visual atual |
| Presença | A página oferece Confirmar/Não vou; o servidor bloqueia isso nos tipos atuais de competição | Retirar a ação antiga; eventual disponibilidade exige fluxo separado da escalação administrativa |
| Agenda | Lista scheduled/live, até 20 jogos, sem representar adequadamente revisão e preparo | Usar os estados atuais, separar jogos do time e convocações pessoais e não apresentar pendências como partidas disponíveis para confirmação |
| Escalação | Consulta usa configuração atual de Meu Time e chama a cópia automática de treino em certas condições | Consulta deve usar a escalação/snapshot salvo; rascunho não deve ser publicado automaticamente |
| Histórico | Detalhe pode gravar snapshot ausente durante a consulta | Consulta do jogador deve preservar os registros; tratamento de legado deve ser explícito na administração |
| Campeonato | Resumo próprio calcula pontos começando em zero | Reutilizar o cálculo atual, incluindo pontos iniciais, sem posição oficial |
| Treino | Detalhe usa campos genéricos e aciona reconstrução de classificação | Usar as regras atuais e os arquivos encerrados, evitando efeitos de gravação ao consultar |
| Resultados | Filtro de 7/15/30 dias mistura competições abertas e encerradas | Resultados correntes nas competições abertas; encerradas acessíveis pelo histórico |
| Perfil | Nome/foto da conta são editados em fluxo separado do cadastro esportivo | Definir quais dados o jogador pode editar e garantir consistência dos vínculos |
| Conta bloqueada | Login bloqueia conta inativa, mas a autenticação comum não revalida esse estado como bloqueio da sessão existente | Bloquear em cada requisição; exigir vínculo único, ativo e plano autorizado |
| Plano | Criação de acesso é controlada; as rotas antigas não têm uma verificação comum de acesso do jogador por plano | Aplicar a regra também em URLs diretas e em contas existentes após mudança de plano |

As chamadas antigas de cópia de treino possuem proteções contra sobrescrever escalação existente, competição encerrada e partida sem preparo. Mesmo assim, não devem compor o novo caminho de leitura do jogador. Esta análise não demonstra uma exploração de acesso; identifica verificações e fluxos a unificar antes de liberar a nova área.

## Proposta de navegação

1. **Início:** próxima partida, condição de convocado/titular/banco quando publicada, avisos e resumo financeiro pessoal.
2. **Partidas:** agenda do time, com destaque para as minhas convocações; acompanhar placar e escalação publicada em leitura.
3. **Competições:** Amistoso, Treino e Campeonato; desempenho do time, classificação do treino e histórico encerrado conforme o plano e a publicação.
4. **Meu Financeiro:** somente as próprias cobranças, crédito disponível/reservado, movimentos e pedidos. Comprovantes e saques seguem aprovação administrativa existente.
5. **Meu Perfil:** senha e foto; demais dados pessoais dependem da política de edição a definir. Posição, camisa, situação do elenco e papel da conta continuam administrativos.

O jogador comum não cria/encerra competições, agenda partidas, escala jogadores, altera placar/eventos, confirma a conferência final, aprova pagamentos ou consulta saldos individuais de outras pessoas. O papel FINANCE deve ter uma matriz própria e não herdar essas decisões implicitamente do papel PLAYER.

## Decisões a fechar antes da implementação

- **Visibilidade:** recomendação de agenda e resultados do time para todos os jogadores ativos, com destaque para as próprias convocações. Dados financeiros permanecem individuais.
- **Publicação:** recomendação de mostrar a escalação somente após confirmação administrativa. Rascunhos ficam com o administrador.
- **Disponibilidade:** recomendação de começar com consulta. Se o jogador puder informar disponibilidade, isso deve ser um registro independente, com prazo e sem alterar `match_lineup`, presença real ou a confirmação administrativa.
- **Cadastro público:** recomendação de atualizar primeiro o acesso liberado pelo administrador. A política de ativação do cadastro público precisa ser revista: atualmente ele cria conta e jogador ativos quando a opção está habilitada.
- **Plano:** manter inicialmente a regra comercial existente, com acesso individual a partir do Start; não liberar no Grátis como efeito de uma mudança visual.
- **Perfil FINANCE:** definir as operações de gestão permitidas separadamente das operações sobre o próprio saldo.

## Ordem sugerida

1. Unificar autenticação, situação da conta, plano e vínculo do jogador; testar sessão já aberta após bloqueio e tentativa de consultar dados de outro jogador.
2. Implementar Início e menu com o mesmo padrão visual dos dashboards atuais.
3. Adaptar partidas, escalação publicada, competições e histórico aos cálculos e estados atuais.
4. Revisar Meu Financeiro e Perfil, mantendo aprovação, propriedade dos dados e trilha das operações existentes.
5. Tratar disponibilidade e cadastro público conforme as decisões de produto, sem reaproveitar o fluxo antigo de autoescalação.

Validar com contas de jogador ativo/inativo, sem vínculo, vínculo duplicado, administrador e responsável financeiro, nos planos Grátis/Start. Testar leitura sem alteração de dados, acesso direto às rotas, isolamento financeiro, snapshots de competições encerradas e apresentação em celular.
