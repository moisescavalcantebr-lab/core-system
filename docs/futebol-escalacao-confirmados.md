# Escalação por confirmação da partida

Estado: publicado em 03/11/2026.

O filtro Jogadores para escalar fica salvo por partida: Somente quem confirmou Vai ou Todo o elenco ativo. Enquanto não houver escolha explícita, usa confirmados quando existe configuração de respostas ou alguma resposta registrada; sem esse fluxo, preserva todo o elenco. Fechar as respostas não desativa o filtro. Trocar o filtro não altera a escalação salva.

Com o filtro ativo, disponíveis são apenas jogadores ativos cuja resposta atual em match_availability_responses é confirmed e que ainda não estão em campo ou no banco de qualquer time. Sem resposta e Não vai ficam em grupos próprios. Os já escalados têm prioridade de agrupamento e permanecem no campo/banco; quem não confirmou recebe aviso de revisão. Ações de resposta na preparação encaminham ao painel existente, evitando confundir a confirmação antiga de convocação com a resposta atual para o jogo.

Autoescalação usa o mesmo conjunto e preserva escolhas existentes; sem o filtro, respeita respostas Não vai e usa a convocação antiga como alternativa quando não existe resposta nova. Atualizar pelo Meu Time mantém a operação explícita de substituir a escalação desta partida, com confirmação, importando apenas os confirmados quando o filtro estiver ativo e deixando posições dos demais vagas. Inclusão manual de novos jogadores exige Vai com o filtro ativo; reorganizar alguém já escalado continua permitido. O administrador pode registrar Vai pelo painel ou escolher todo o elenco para uma inclusão excepcional. Isso não altera a resposta do jogador automaticamente.

Pagamento não é critério de elegibilidade. Meu Time, cadastros, respostas e referências financeiras não são alterados pelo filtro. Atualizar a escalação continua preservando cobranças e pagamentos existentes. A regra atende amistoso, campeonato e treino, respeitando posições e limites já existentes de cada time.

Persistência: nova coluna nullable matches.lineup_confirmed_only TINYINT UNSIGNED NULL DEFAULT NULL, criada de forma idempotente pelo helper de schema e presente no schema do módulo. NULL representa a escolha automática contextual, 0/1 representam escolha explícita. Nenhuma atualização retroativa dos valores de partidas é necessária. Em publicação, comparar os dados de negócio com a projeção das colunas anteriores; a nova coluna altera a estrutura/checksum bruto da tabela. Um rollback de código não deve remover a coluna nem restaurar o banco automaticamente.

Arquivos de módulo, base Futebol e Sabiá FC sincronizados. Manifesto: `_deploy/lineup-confirmed-pool-manifest.json`.

Validação aprovada: casos dedicados de filtro no banco descartável de ciclo de agenda (default contextual, fechamento de respostas, amistoso/treino, importação/refresh, auto, POST manual e legado, não confirmados, pagamento pendente, preservação de pagamento e Meu Time, aviso sem remoção, CSRF, permissão, repetição de schema e partida finalizada); suíte completa de tracking/auto/eventos; suíte de dashboard/jogador/presença/crédito/financeiro/cancelamento/exclusão resolvida. A suíte antiga de tracking passou a usar datas relativas; o teste antigo de refresh pago foi alinhado ao comportamento já existente de preservar pagamento sem bloquear a escalação. Testes visuais dos grupos e aviso em 320, 390 e 1280 px e das ações compactas em cinco larguras aprovados, sem overflow. Captura de aviso em 390 px revisada.

O desenvolvimento local não alterou dados de produção.

## Destaque das respostas

Melhoria publicada: na página de confirmação, cada resposta tem etiqueta textual e borda lateral por situação (Vai verde, Não vai vermelho, Pendente amarelo), com fundo discreto. Quem respondeu e a data ficam em linha própria. Nenhuma alteração na resposta ou no financeiro. Manifesto adicional: `_deploy/presence-response-badges-manifest.json`. Teste integrado de presença e conferência visual em 1280, 390 e 320 px aprovados; captura de 390 px revisada. Publicado junto ao filtro de escalação.

Publicação: `/opt/private-core-update/lineup-confirmed-pool-20261103-ibbn2P`. Backup de código e banco antes da ativação; nova coluna nullable criada sem alterar valores anteriores. Conferência de dados compara os campos anteriores e as escolhas do filtro (NULL quando ausente) para evitar falso positivo de checksum por mudança de estrutura. Validações reais de conjunto de disponíveis, tela de escalação, respostas com etiquetas, CSRF e proteção HTTP aprovadas. Filtro contextual confirmado como ativo na partida de conferência. Escalações, respostas, cadastros, pagamentos, dados do Core e configurações privadas preservados. Os 68 arquivos conferem no host e Docker; serviços saudáveis. Não foi executada autoescalação, importação ou alteração de filtro na partida de produção durante a conferência.
