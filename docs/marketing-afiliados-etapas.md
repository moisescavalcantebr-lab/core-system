# Afiliados pessoais — etapas de execução

Direção: primeiro uso pessoal de Moises; adaptação para clientes somente após conclusão e testes. Trabalho inicial exclusivamente no Docker local. Arquitetura: [plano](marketing-afiliados-plano-projeto.md).

| Ordem | Etapa | Entrega e critério de conclusão | Estado |
| --- | --- | --- | --- |
| 1 | Projeto pessoal e acesso | Projeto `laboratorio-afiliados` pela base Marketing, banco próprio, módulos atuais, primeiro acesso disponível e provisionamento Marketing testado. | Concluída — administrador pessoal confirmado na etapa 2 |
| 2 | Blog no projeto | Adaptar Page Blog existente para dados/uploads/rotas do projeto, categorias, artigos, rascunhos protegidos e CTA para landing. Testar edição e publicação no celular. | Concluída no Docker local |
| 3 | Ofertas e resultados | Ofertas, links de destino, comissões manuais e custos por moeda no projeto. Estados e histórico financeiro consistentes. | Concluída no Docker local |
| 4 | Rastreamento do funil | Artigo → landing → clique/cadastro; origem preservada e eventos separados. Nenhum clique contado como venda. | Concluída e revisada após queda de energia, no Docker local |
| 5 | Relacionamento | Inscrição, consentimento, confirmação, descadastro e sequência. Proprietário escolheu somente prévias locais; envio externo adiado. | Concluída no escopo local confirmado |
| 6 | Validação pessoal | Regressão, isolamento dos módulos novos, preservação, restauração e conferência no navegador. Uso pessoal continuado e publicação permanecem posteriores à entrega local. | Validação técnica local concluída; roteiro de uso entregue |
| 7 | Análise para clientes | Arquitetura, pacotes, permissões, onboarding e suporte avaliados com evidências locais. Revisão comercial depende do uso pessoal continuado. | Análise preparatória entregue; liberação comercial adiada |

Cada etapa deve registrar arquivos alterados, testes executados e limitações. Corrigir falhas antes de avançar. Não marcar receita real, envio real ou acesso definido sem evidência.

## Etapa 1 — preparação local

Criado `app/console/setup_affiliate_pilot.php`, exclusivo CLI e laboratório. A execução padrão inspeciona sem provisionar; `--apply` cria pelo `ProjectProvisioner` existente. Exige ID explícito do administrador proprietário, confere identidade em reexecução e recusa pasta/banco órfãos. Não modifica projetos já existentes, senhas, preços ou base publicada e não envia e-mail.

```powershell
docker exec app_php php /var/www/html/app/console/setup_affiliate_pilot.php --owner-id=5
docker exec app_php php /var/www/html/app/console/setup_affiliate_pilot.php --owner-id=5 --apply
```

O ID 5 foi confirmado no Docker local para o proprietário; não reutilizar no servidor. `--access-link` junto de `--apply` emite/reutiliza token inicial local de 24 horas somente enquanto não houver administrador no projeto. O link contém credencial temporária e não deve ser salvo nesta documentação. O proprietário define a senha na página existente.

O teste `scripts/tests/project_local_tokens_test.php` passa a incluir Marketing, além de Futebol, Financeiro e Cripto. Ele cria e remove somente fixtures `access-check-*`, verifica formulário, CSRF, confirmação, senha de teste, expiração, isolamento, rollback e uso único, sem e-mail e sem definir senha do projeto pessoal.

### Resultado

Concluído em 29/10/2026 no Docker local:

- Projeto `laboratorio-afiliados`, ID local 23, banco `project_laboratorio_afiliados`, proprietário confirmado pelo cadastro administrativo local.
- Landing Pages e Tráfego copiados da base Marketing pelo provisionador existente; base publicada preservada.
- Sintaxe PHP do preparador aprovada e simulação executada antes da criação.
- Reexecução de `--apply` confirmou o mesmo ID/banco, sem duplicar projeto ou criar administrador.
- Teste de primeiro acesso aprovado para Marketing, Futebol, Financeiro e Cripto; fixtures removidas pelo teste.
- Teste de ambiente aprovado: produção/hosts externos não usam a ponte local e configuração inválida falha fechada.
- Endpoint web do preparador bloqueado com HTTP 403 pelo servidor; o código também exige CLI.
- Tela real do piloto abriu no navegador com o nome do projeto, dois campos de senha e botão Criar senha. Não foi submetida.
- Nenhuma senha pessoal definida, mensagem enviada, integração externa conectada ou publicação realizada.

Próxima etapa: adaptar Blog ao projeto usando os modelos/blocos existentes. A definição da senha pessoal fica com o proprietário e não impede desenvolver a próxima etapa localmente. O teste de autenticação completo do piloto real será repetido após a definição da senha; a validação de senha desta etapa ocorreu apenas em fixtures descartáveis.

## Etapa 2 — Blog no projeto

Concluída em 29/10/2026, após o proprietário confirmar o primeiro acesso. O preparador confirmou um administrador no piloto sem ler ou alterar sua senha.

### Entrega

- Módulo `modules/blog`, ainda `draft`, instalado somente em `laboratorio-afiliados`. A base Marketing publicada não foi modificada.
- Reaproveitados o modelo Page Blog e seis blocos/estilos do Core. A origem e hashes estão em `modules/blog/upstream.json`.
- Editor de título, resumo, autor, categorias, capa e blocos de conteúdo/texto/citação, incluindo adicionar, remover e reordenar.
- Artigos e categorias no banco do projeto. Capa privada fora da pasta web, com entrega autorizada por rota própria.
- Índice público com filtro de categoria; publicação, retirada do ar e prévia administrativa. CTA opcional para landing publicada do mesmo projeto.
- Sessão do login vinculada ao ID do projeto para evitar acesso ao Blog com uma sessão de outro projeto e ID de usuário coincidente. Sessões antigas devem entrar novamente pelo login normal.
- Revisão de edição para impedir sobrescrita por outra aba, proteção CSRF, texto escapado e preservação da data de primeira publicação, apresentada em America/Sao_Paulo.

### Verificação

`docker exec app_php php /var/www/html/scripts/tests/project_blog_test.php --keep-ui` passou com duas fixtures isoladas: categorias, criação, upload, prévia/imagem privada, publicação, edição, conflito, slug duplicado, CTA, retirada/republicação, CSRF, conteúdo escapado, papel de leitor, administrador bloqueado, sessão de outro projeto e reinstalação sem perda de artigo/imagem.

No navegador, foram conferidos índice, artigo e editor. Em 390 × 844, artigo e editor não apresentaram rolagem horizontal. Adicionar/reordenar/remover blocos e salvar foi verificado na fixture; o botão do artigo abriu a landing correta. Evidência local em `output/blog-qa/editor-mobile.jpg`, identificada como conteúdo de teste. As duas fixtures e seus bancos foram removidos depois da conferência; nenhum artigo de demonstração foi colocado no projeto pessoal.

O Blog real abriu com a identidade Laboratório de Afiliados e estado vazio. O código passou por validação de sintaxe PHP. O primeiro ensaio identificou falta de permissão na pasta criada pelo CLI; o instalador foi corrigido para atribuir a pasta privada ao usuário PHP do Docker, e a suíte posterior passou.

### Acesso e limites

- Público local: `https://localhost:8443/projects/laboratorio-afiliados/web/blog.php`.
- Administração: `https://localhost:8443/projects/laboratorio-afiliados/web/admin/blog/index.php`.
- Instalação/atualização: `docker exec app_php php /var/www/html/app/console/install_personal_blog.php --owner-id=5 --apply`.
- Não houve publicação no servidor, envio de mensagem ou liberação comercial. Não foi usado conteúdo real do proprietário nos testes.
- HTML livre, vídeos, exclusão de artigos/categorias, métricas de cliques e publicação automática pelo Studio não fazem parte desta entrega. Novas categorias podem ser criadas; artigos podem ser retirados do ar pelo status Rascunho.

Próxima etapa: ofertas, comissões manuais e custos no projeto.

## Etapa 3 — ofertas, comissões e custos

Concluída em 29/10/2026 no Docker local. Módulo `modules/afiliados`, versão `draft`, instalado apenas no projeto pessoal. A base Marketing publicada, a carteira e os planos do Core não foram alterados.

### Entrega

- Ofertas com nome, programa, link de indicação, moeda, condições, link/data de conferência dos termos e estado ativa/pausada/arquivada.
- Comissões manuais com referência única por oferta, data de origem, moeda da oferta, valor e estado pendente/aprovada/recebida/estornada. Recebimento e estorno exigem datas coerentes. Estorno integral nesta versão.
- Custos por moeda, data do gasto, campanha, descrição e oferta opcional. Anulação preserva o registro e retira o valor dos custos ativos.
- Histórico de criação/alteração com responsável, motivo e antes/depois. Correções exigem motivo e revisão atual. Alteração e histórico são gravados na mesma transação.
- Reenvio do mesmo formulário é idempotente; referência duplicada de comissão é recusada. Alterar a moeda de oferta com comissões é bloqueado para preservar o histórico.
- Valores tratados como decimais exatos, sem ponto flutuante nem conversão cambial. USD em destaque, BRL/EUR/GBP em seções próprias quando houver dados.
- Resumo por período de origem da comissão/data do gasto: aprovadas + recebidas − custos ativos. Pendentes e estornadas ficam fora do resultado. Estorno não é descontado duas vezes. Trata-se de posição atual do período, não de fluxo de caixa por data de pagamento.
- Dados nas tabelas `affiliate_offers`, `affiliate_commissions`, `affiliate_costs` e `affiliate_audit`, no banco do projeto. Nenhuma oferta ou receita fictícia foi inserida no piloto pessoal.

### Verificação

`docker exec app_php php /var/www/html/scripts/tests/project_affiliates_test.php --keep-ui` passou com duas fixtures descartáveis. Cobertura: ofertas e links, referências únicas, datas, soma de 0,10 + 0,20 = 0,30, moedas separadas, custo sem comissão na mesma moeda, estorno, custo anulado, filtro por origem, motivo obrigatório, conflito de revisão, reenvio, CSRF, papéis/sessões de outros projetos, administrador bloqueado, rollback de falha de histórico, reinstalação sem perda e coexistência com Blog.

No navegador foram conferidos painel e formulário em desktop/celular (390 × 844), sem rolagem horizontal na página. Foi criada uma comissão fictícia somente na fixture, confirmados o valor de 12,34 e o histórico com o responsável. Evidências locais: `output/affiliate-qa/painel-desktop.jpg` e `output/affiliate-qa/formulario-mobile.jpg`; são dados de teste, não resultados reais. As fixtures foram removidas depois da conferência.

### Acesso e limites

- Painel local: `https://localhost:8443/projects/laboratorio-afiliados/web/admin/afiliados/index.php`.
- Instalação/atualização: `docker exec app_php php /var/www/html/app/console/install_personal_affiliates.php --owner-id=5 --apply`.
- O módulo funciona sem Blog/Landing Pages; não duplica o Content Studio. Campanha é identificação interna nesta etapa.
- O login utiliza o mesmo vínculo de sessão ao projeto introduzido na etapa 2. Senhas pessoais foram preservadas.
- Não houve pagamento, envio de mensagens, integração com parceiros, publicação no servidor ou liberação comercial.
- Rastreamento público de links, associação de ofertas às landing pages, visitas/cliques e atribuição de leads permanecem na etapa 4.

Próxima etapa: rastreamento do funil entre artigo, landing, clique na oferta e cadastro.

## Etapa 4 — funil e revisão após interrupção

Concluída em 29/10/2026 no Docker local, após solicitação de revisão por queda de energia. Na retomada, o addon ainda não estava instalado no projeto pessoal. A última correção de CSRF já estava gravada, mas o teste havia sido interrompido.

### Revisão de integridade

- Não foram encontrados arquivos vazios/truncados, bytes NUL, UTF-8 inválido ou erros de sintaxe PHP/JSON nos arquivos verificados da etapa. Manifesto e origens de cópia foram conferidos.
- Docker reiniciado e MySQL saudável. As 12 tabelas anteriores do piloto passaram por `CHECK TABLE QUICK`; após instalação, as 16 tabelas passaram novamente.
- `scripts/tests/funnel_recovery_check.php` registra hashes/tamanhos em `_deploy/funnel-recovery-check.json` e compara as cópias instaladas com as fontes. Essa verificação não constitui diagnóstico completo do disco ou de falhas elétricas.
- O instalador novo usa arquivo temporário, SHA-256 e rename para reduzir risco de substituição parcial de arquivos. A instalação inteira não é uma transação única: após interrupção, reexecutar e conferir.
- A revisão encontrou um ajuste de lógica de atribuição, sem evidência de relação com a queda de energia: nova origem explícita agora não herda campanha/canal de outra entrada. Teste específico adicionado.

### Entrega

- Addon `funil_afiliados`, dependente de Afiliados e Landing Pages, com integração opcional ao Blog. Instalado somente no piloto; bases publicadas preservadas.
- Links de campanha com chave pública opaca e destino resolvido por oferta ativa cadastrada, com landing opcional, origem/campanha/canal/conteúdo e opção após captura.
- Botão direto da oferta na landing, sem exigir cadastro. Captura e clique permanecem eventos diferentes. Links e ofertas pausados não redirecionam.
- Artigo transmite origem e referência do artigo à landing por contexto de sessão/projeto/página. O formulário guarda um snapshot para evitar troca de atribuição por outra aba.
- Reenvio idêntico não duplica lead/evento; expiração, token de outra sessão/página e dados alterados são recusados. Lead e evento são gravados atomicamente, com rollback testado.
- Visitas/cliques deduplicados por sessão, origem, alvo e janela fixa de 30 minutos; não são pessoas únicas. Exclui administração, prévias, robôs identificáveis, prefetch e sinais DNT/GPC.
- Eventos não guardam contatos, IP, user-agent nem URL/referer brutos. O contato fica no módulo de captura e o evento referencia seu ID.
- Relatório em Afiliados > Funil, separado por origem e período em America/Sao_Paulo. Não registra venda ou comissão automaticamente.

### Testes e limites

- Reexecutados e aprovados: `landing_page_banners_test.php`, `project_blog_test.php` e `project_affiliates_test.php`.
- `project_funnel_test.php` aprovado com dois projetos descartáveis: fluxo completo, origem entre abas, nova entrada sem herança indevida, deduplicação, CSRF, expiração, sessão/projeto/página, pausas, destino fixo, ação legada, falha de evento com rollback e reinstalação preservando dados.
- A simulação de falha do novo teste foi ajustada para uma restrição compatível com o MySQL e os registros já existentes; os erros dessa simulação ocorreram somente nas fixtures, sem alterar o piloto.
- Relatório e formulário de links conferidos no navegador em desktop/celular, com página sem rolagem horizontal; tabelas usam rolagem interna quando necessário. Botão Copiar link verificado. Evidência com dados fictícios: `output/funnel-qa/revisao-mobile.jpg`.
- Formulários expirados ainda precisam de política de retenção na etapa 6. Não foi agendada limpeza. E-mail marketing/descadastro permanecem na etapa 5.
- Não houve publicação em servidor, conexão com programa parceiro, envio de mensagens ou alteração de senha pessoal.

Instalação local: `docker exec app_php php /var/www/html/app/console/install_personal_funnel.php --owner-id=5 --apply`.

Revisão de integridade: `docker exec app_php php /var/www/html/scripts/tests/funnel_recovery_check.php`.

Próxima etapa: relacionamento por e-mail, começando por inscrição/consentimento e descadastro.

## Etapas 5 a 7 — encerramento do escopo local

Em 29/10/2026 o proprietário confirmou: **Manter somente prévias locais por enquanto**. Essa decisão adia envio real e contratação/configuração de provedor; a conclusão abaixo se refere ao desenvolvimento e aos testes locais.

### Etapa 5 — Relacionamento

Criado modules/relacionamento como draft e instalado apenas no piloto. Inscrições inicialmente pausadas, três mensagens de rascunho desativadas, escolha desmarcada nas landings com e-mail visível e página própria. Inscrição separada de lead: não importa nem inscreve contatos antigos.

Confirmação explícita por POST, tokens de formulário de duas horas e confirmação de 48 horas. Consentimento e versão preservados; reenvio idêntico não duplica. Nova inscrição após descadastro exige nova geração/confirmação. Contato bloqueado não é reativado pelo formulário. Link de descadastro cancela fila/prévias; abrir uma URL não altera inscrição.

Fila com conteúdo congelado, espera por etapa e único adaptador de prévia no produto. Estado de prévia não conta como envio. Interface para futura integração foi exercitada com classes falsas: aceite não duplica e timeout/interrupção ficam incertos sem reenvio automático. Nenhuma conexão com Zoho, Core MailService ou outro provedor.

Instalador: app/services/projects/ProjectRelationshipInstaller.php. CLI: app/console/install_personal_relationship.php --owner-id=5 --apply. Hooks opcionais nas fontes canônicas de Landing Pages/Funil, com compatibilidade testada quando Relacionamento não existe e quando Funil não existe. Base publicada preservada.

### Etapa 6 — validação e operação

Aprovadas as seis suítes: primeiro acesso, Landing Pages, Blog, Afiliados, Funil e Relacionamento. Relação detalhada, limites e roteiro de uso em [validação pessoal](marketing-afiliados-validacao-pessoal.md).

Teste de restauração de todas as tabelas em banco descartável, reinstalação preservando inscritos/mensagens/configuração, falha de histórico com rollback de lead/contato/fila, expiração, CSRF, sessões/projetos, espera, bloqueio e cancelamento aprovados. Formulário/painel conferidos em 390 × 844 sem rolagem horizontal da página; inscrição e confirmação fictícias conferidas no navegador. Evidências em output/relationship-qa, sem dados reais.

Piloto com 23 tabelas saudáveis; 13 fontes e 26 cópias verificadas em scripts/tests/relationship_recovery_check.php. Relatório em _deploy/relationship-recovery-check.json. Manutenção manual somente para recibos expirados há mais de dois dias: simulação com zero registros elegíveis no piloto. Sem agendamento nem aplicação de limpeza no piloto. Fixtures removidas após conferência.

A validação local não comprova desempenho de campanha, envio/entrega real, restauração completa de produção nem uso continuado pelo proprietário. O roteiro permite começar o uso pessoal agora; comercialização continua condicionada à experiência e aos requisitos abaixo.

### Etapa 7 — análise preparatória para clientes

Entregue [análise para clientes](marketing-afiliados-analise-clientes.md) com fronteira Core/projeto, pacotes candidatos, migração/versionamento, credenciais, suporte e limites. Identificado requisito de consolidar o contexto de autenticação no scaffold comum: proteções dos módulos novos não certificam todas as rotas legadas. Isso bloqueia promoção comercial até correção e homologação.

Nenhum plano, preço, catálogo, base para clientes ou publicação foi ativado. A análise final de venda/escala deve ser revisada com experiência pessoal real.

**Estado final desta entrega:** implementação e validação técnica do escopo pessoal local concluídas; apenas prévias conforme escolha do proprietário. Uso pessoal continuado, envio externo e liberação comercial ficam explicitamente para depois.
