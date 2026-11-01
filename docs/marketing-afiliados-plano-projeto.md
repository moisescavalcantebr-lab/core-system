# Projeto de afiliados: análise e adaptação ao Core

Data: 29/10/2026. Documento de análise e proposta; nenhuma funcionalidade, integração, projeto, migração ou publicação foi executada por este plano.

Execução posterior autorizada: acompanhamento em [etapas de execução](marketing-afiliados-etapas.md). As Etapas 1 a 5 criaram o projeto pessoal, adaptaram o Blog, acrescentaram ofertas/comissões/custos, funil e relacionamento em prévia. A validação técnica local e a análise preparatória para clientes estão registradas nas etapas 6 e 7. O proprietário escolheu somente prévias locais; envio real e comercialização não foram ativados. Os limites de análise acima descrevem a preparação original deste documento.

## Origem e objetivo

Conversa analisada: https://chatgpt.com/share/6ae385c1-f214-83e8-8a54-f7c5ac2043bb — “Estratégia marketing dólar”.

A proposta combina conteúdo, landing pages, ofertas de afiliados internacionais, captura de contatos, acompanhamento por e-mail e painel de resultados. A conversa apresenta um teste de 30 dias e alternativas de orçamento/mercado. Valores de comissão citados nela não foram verificados nesta análise e não devem ser usados como premissa financeira. Receber comissão em dólar não exige necessariamente audiência estrangeira: público, idioma, elegibilidade e condições dependem da oferta escolhida.

Objetivo recomendado: validar uma oferta para um público definido e medir o caminho entre visita, clique, lead e comissão confirmada. Automatizar e ampliar somente após validar esse caminho. Não há prazo garantido para vendas.

## Decisão de arquitetura

Direção definida pelo proprietário: primeiro desenvolver para seu uso pessoal, concluir e testar; somente depois analisar adaptação para clientes. Para manter clara a separação solicitada, a recomendação é uma operação própria em projeto da base Marketing, com banco, conteúdo e resultados próprios. Nome sugerido: Laboratório de Afiliados; slug sugerido: laboratorio-afiliados. Ambos ainda não foram cadastrados. Não criar nova base nesta fase nem alterar preços/planos para vender o recurso.

Revisão após a observação do proprietário: o Core possui tanto Page/landing quanto Page Blog. `web/p.php` seleciona o layout pelo tipo `page` ou `blog`; `web/blog.php` lista artigos publicados, com filtro por categoria. Existem editor, modelos e blocos de conteúdo. O blog não é uma funcionalidade ausente no sistema. Entretanto, os artigos atuais pertencem ao Core: usar essa estrutura como referência/código reaproveitável não torna os registros globais automaticamente pertencentes ao projeto.

A base Marketing já reúne `landing_page` e `trafego`. O manifesto está marcado como publicado; os manifestos desses módulos ainda têm `status: draft`. Essa diferença deve ser conferida no processo de validação antes de tratar o pacote como pronto para uma nova entrega; não se conclui apenas por esses campos que a instalação falha.

O Core continua responsável por plataforma, provisionamento, planos e operação editorial. O projeto mantém ofertas, leads e resultados próprios. Mudanças genéricas de Landing Pages devem nascer no módulo canônico e ser adaptadas/sincronizadas para a base, sem editar somente a cópia de um projeto gerado.

### Fronteira para a primeira versão pessoal

| Responsabilidade | Core | Projeto pessoal |
| --- | --- | --- |
| Plataforma | Cadastro/provisionamento, vínculo com base, atualização, identidade do proprietário e administração geral. | Login administrativo já fornecido pela base, preferências e identidade pública da operação. |
| Código reutilizável | Repositório dos módulos, manifestos, esquemas, modelos e componentes visuais; código original não é dado de cliente. | Executa a cópia/adaptação instalada e mantém os próprios registros e arquivos. |
| Page e Blog | Páginas institucionais, catálogo e artigos do MeuProjetoWeb; modelos existentes como referência para adaptação. | Artigos/comparativos da operação pessoal e páginas das ofertas, com uploads próprios. |
| Landing pages | Mantém o pacote original e fornece sincronização controlada. | Usa `landing_page` existente; páginas, captura e leads no banco do projeto. |
| Campanhas | Content Studio existente para seu planejamento, ideias, roteiros, canais e calendário. | Identificador/referência de campanha, origem, oferta, destino e eventos efetivamente observados. Não duplicar o Studio. |
| Afiliados | Mantém o código do módulo; pode mostrar resumo referenciado ao projeto. | Cadastro das suas ofertas, links, contas/referências de programas, cliques, comissões, custos e dashboard. |
| Relacionamento | Central pessoal para suas caixas e atendimento manual. | Contatos inscritos, consentimento, descadastro e futuramente sequências/envios de marketing. |
| Credenciais | Segredos próprios do Core e das suas caixas, em configuração privada. | Segredos da integração de marketing/parceiro em configuração privada vinculada ao projeto; nunca no manifesto público. |
| Dinheiro | Planos e carteira da plataforma mantêm sua finalidade atual. | Comissão pendente/aprovada/recebida/estornada e gastos da operação, separados por moeda. |

Regra de propriedade: cada dado tem um único responsável. Lead da operação fica no projeto; lead interessado em contratar MeuProjetoWeb continua no Core. O Studio pode apontar para uma página do projeto sem passar a ser dono dos leads dela. Resumos exibidos no Core devem ser calculados/consultados a partir do projeto, sem segundo cadastro financeiro.

### Como reaproveitar Page Blog no projeto

Aproveitar modelos, blocos e comportamento editorial existentes. Adaptar armazenamento, caminhos de uploads, consultas e rotas ao contexto do projeto, sem apontar o projeto para `core_page_contents` ou para arquivos globais do Core.

Na primeira versão, manter Landing Pages para ofertas e adaptar apenas o necessário do Blog para artigos, categorias e CTA. Não portar todo o administrador do Core nem criar dois editores de landing concorrentes. A extração deve permitir testar artigo → landing do mesmo projeto. O empacotamento final como módulo `blog` é proposto, ainda não existente no catálogo inspecionado; pode ser validado primeiro em ambiente de laboratório, sem liberar instalação para clientes.

O módulo `afiliados` será o responsável pelas ofertas, links e resultados. Uma associação opcional liga oferta, landing e artigo. O Content Studio mantém o planejamento editorial no Core; publicação no projeto é manual na primeira entrega. Não presumir que o Studio já publica remotamente.

### O que fica para depois dos testes pessoais

Catálogo comercial de addons, novos planos/preços, onboarding de clientes, múltiplos proprietários, integrações para contas de terceiros e publicação da base com essas capacidades. A arquitetura já deve respeitar o projeto e suas permissões, mas isso não exige construir agora todo o produto comercial. Simular outro projeto nos testes é uma verificação de isolamento, não uma liberação para clientes.

## O que já existe e seus limites

| Necessidade | Evidência local | Aproveitamento e limite |
| --- | --- | --- |
| Criar projeto isolado | `app/services/projects/ProjectProvisioner.php` | Provisionamento por base e banco próprio; validar o fluxo completo no Docker antes do piloto. |
| Landing pages | `bases/marketing/modules/landing_page/module.json` e `database/schema.sql` | Título, conteúdo, imagem, banners, CTA, captura e destino externo. |
| Captura de leads | `landing_page-lead.php` | Valida página publicada e campos, grava no banco do projeto e então redireciona conforme a ação. Não é um cadastro de assinatura de marketing. |
| Idioma | `form_language` e `landing_page.php` | Há seleção dos textos de formulário; o documento HTML ainda usa `lang="pt-BR"`. Isso não equivale a internacionalização completa. |
| Campanhas e conteúdo | `app/services/ContentStudioService.php`, `docs/content-studio-manual.md` | Campanhas, ideias, roteiros, prompts, calendário e mídia no Core. Não há geração nem publicação automática de conteúdo nessa documentação. |
| Origem dos leads do Core | Content Studio e campos `content_campaign_key`/`content_source` | Links com `cs_campaign`/`cs_source`. O endpoint inspecionado de captura do projeto não grava esses parâmetros; não presumir rastreamento entre os dois bancos. |
| Operação de divulgação | `docs/marketing-trafego.md`, `TrafficOperationsService.php` | Solicitações, planejamento, operação e relatórios manuais. Não é um executor automático de anúncios nem prova de vendas. |
| Pages/landing do Core | `storage/paginas/models/model_page.json`, `web/p.php`, `app/views/layout_page.php` | Páginas editáveis por blocos, hero, conteúdo, CTA e formulários. Podem ser usadas diretamente na campanha própria. |
| Blog | `web/blog.php`, `storage/paginas/models/model_blog.json`, `app/views/layout_blog.php` | Artigos, categorias/subcategorias, imagens, vídeos, citações, CTA e conteúdo relacionado. Já existe; não desenvolver outro blog para o piloto. Não presumir cópia automática para projetos. |
| Captura com destino externo no Core | `storage/paginas/blocks/lead_form.php`, `web/lead_submit.php` | Sem base válida e com URL externa válida, registra/atualiza lead central e redireciona. O fluxo com base válida continua voltado à criação de projeto; separar essas finalidades na configuração. |
| E-mail pessoal | `app/services/mail/`, documentação da Central | Leitura, organização e envio de caixas do proprietário. Não distribuir tokens ou caixas pessoais para projetos. |
| E-mail transacional | `app/services/projects/MailService.php` | Serviço de acesso/provisionamento, separado das caixas pessoais; não equivale a automação de marketing. |
| Comercial da plataforma | Schema do Core | Planos/carteira do MeuProjetoWeb não representam comissões de afiliados. Manter os dois fluxos separados. |

Os banners existentes são links diretos e a documentação declara que não contam acessos/cliques. O status `convertido` de um lead é operacional; não comprova uma compra no parceiro.

## Funcionalidades propostas

### Capacidade de afiliados e eventual módulo principal `afiliados`

Para seu uso pessoal, implementar a capacidade no projeto, começando com registro manual de resultados e integração opcional com referências de campanha do Core. O código nasce no laboratório e os registros reais ficam no banco do projeto. Validar antes de promover o pacote para a base publicada; manter um único cadastro de ofertas/comissões.

Manter catálogo de ofertas e resultados, podendo funcionar com link externo mesmo sem Landing Pages. Integração com `landing_page` deve ser opcional e explícita.

- Ofertas: nome, programa, destino validado, mercado, idioma, moeda, tipo de comissão, estado, condições e data de conferência.
- Links por oferta/campanha/canal, com identificador público opaco e destino resolvido pelo servidor. Não aceitar URL arbitrária de redirecionamento.
- Cliques de saída e vínculo opcional com página/campanha. Identificador de referência do parceiro somente quando o programa suportar e permitir.
- Comissões registradas manualmente na primeira versão: referência externa, oferta, data, moeda, valor e estado pendente/aprovada/paga/estornada.
- Custos de campanha e dashboard por período. Separar comissão aprovada de recebida e mostrar cada moeda separadamente.
- Histórico de alterações financeiras. Usar DECIMAL ou unidades monetárias inteiras; não usar ponto flutuante para dinheiro.

Tabelas conceituais, ainda sem SQL: `affiliate_offers`, `affiliate_links`, `affiliate_events`, `affiliate_commissions`, `affiliate_costs`. O módulo é responsável por elas. Evitar replicar o calendário e a produção editorial do Content Studio.

### Evolução do módulo Landing Pages

- Consentimento de marketing separado da solicitação de contato, quando houver inscrição; registrar finalidade, versão do texto, origem, data e revogação.
- Referências de campanha/origem/UTM validadas e limitadas, preservadas no envio do formulário.
- Eventos de visualização e cadastro para o funil. Definir filtragem de bots, repetição e acessos do administrador; sem isso, não chamar contagens brutas de pessoas únicas.
- CTA direto para a oferta como alternativa ao formulário. O visitante deve poder consultar a oferta sem obrigatoriamente fornecer contato.
- Idioma da página, metadados, aviso de vínculo de afiliado e política de privacidade adequados ao conteúdo.
- Proteção contra captura automatizada, limites de tamanho e abuso, além do CSRF já existente.

O lead continua pertencendo a `landing_page_leads`. Contatos inscritos, caso implementados, devem referenciar a origem e manter estado próprio; um lead não vira assinante automaticamente.

### Automação de relacionamento posterior

Para o piloto, começar com operação manual e implementar/exportar somente contatos inscritos se necessário. Escolher provedor de marketing após comparar condições atuais e confirmar uso de afiliados permitido. Não reutilizar a Central pessoal como ferramenta de campanhas.

Uma futura integração precisa de segmentação, fila, agenda, limites, cancelamento, lista de supressão e processamento de descadastros/bounces. Cancelamento deve bloquear mensagens futuras, inclusive as já agendadas. Eventos de provedor precisam de autenticação e idempotência. Sincronização e exportação não podem misturar contatos de projetos diferentes.

WhatsApp Business API fica para uma fase posterior. Um link `wa.me` para atendimento não constitui integração de API nem sequência automática.

## Dados e atribuição

Fluxo proposto: conteúdo → página → clique na oferta ou captura opcional → parceiro → comissão informada pelo parceiro.

- Lead e clique são eventos distintos. Venda, aprovação e recebimento são estados distintos.
- Um redirecionamento confirma apenas saída para o parceiro. Não confirma compra.
- O identificador de clique deve chegar ao parceiro apenas por parâmetro suportado, sem dados pessoais na URL.
- Iniciar com relatório manual do parceiro. Importação CSV pode vir depois com prévia, deduplicação e preservação da referência original.
- API/postback é específico de cada programa. Não prometer integração universal; validar assinatura, origem, repetição e alterações de estado quando for implementada.
- Dados do projeto são a fonte de verdade operacional. O Core recebe somente o resumo necessário e autorizado; não copiar indiscriminadamente leads para tabelas centrais.
- Usar referências explícitas para integrar campanhas do Core a páginas do projeto. O bridge atual de Tráfego é um precedente local, não uma API pronta para hospedagem separada.
- Reter somente metadados necessários. Consentimento, identidade de visitante e política de cookies exigem desenho apropriado ao mercado escolhido; este plano não é uma validação jurídica.

## Primeira versão e ordem de execução

1. Escolher um público, um problema e uma oferta; conferir termos oficiais, aprovação no programa, moeda de pagamento e restrições de canais. Não contratar ferramentas por padrão.
2. Criar projeto pessoal de laboratório a partir da base Marketing, sem promover capacidades experimentais para a base publicada. Validar login, captura, destino externo e banco próprio.
3. Implementar no projeto a capacidade `afiliados`: oferta, link rastreável, eventos e registro manual de comissões/custos.
4. Evoluir a captura usada pelo piloto com origem do cadastro, visualizações e consentimento quando houver inscrição de marketing. Validar o visitante que apenas quer consultar a oferta.
5. Adaptar o Page Blog existente ao armazenamento/rotas do projeto e preparar dois artigos, por exemplo demonstração e comparação, apontando para uma landing do próprio projeto. Planejar esses conteúdos no Content Studio do Core. Reaproveitar o motor existente.
6. Rodar campanha piloto com distribuição manual. Começar com um idioma; traduzir e ampliar por evidência de procura, mesmo que o produto aceite Brasil e exterior.
7. Após evidência de interesse, acrescentar relacionamento por e-mail e integração específica do programa. WhatsApp, múltiplos nichos e anúncios automáticos ficam fora da primeira versão.

Trinta dias podem ser uma janela de observação de campanha, não uma estimativa garantida de implementação nem de retorno. Um teto de R$ 300, se confirmado, deve ser tratado como limite do experimento completo, incluindo ferramentas e aquisição; não como verba obrigatória de anúncios.

## Métricas para decidir os próximos passos

| Indicador | Cálculo/critério |
| --- | --- |
| Conversão de captura | Cadastros válidos / visualizações elegíveis, com definição consistente de período e duplicidade. |
| Taxa de saída para oferta | Cliques elegíveis / visualizações elegíveis. |
| Comissão aprovada | Soma aprovada por moeda, descontando reversões conforme regra explícita. |
| Comissão recebida | Soma efetivamente paga pelo parceiro; não confundir com valor pendente. |
| Resultado após aquisição | Comissão aprovada menos custos atribuídos na mesma moeda; informar despesas não incluídas. |
| Receita por clique | Comissão aprovada atribuível / cliques elegíveis; sem atribuição confiável, exibir como estimativa. |

Não estabelecer meta de lucro antes de observar dados. Se houver cliques sem aprovação de comissão, investigar oferta, prazo do parceiro e atribuição antes de aumentar orçamento.

## Validação exigida para implementação

- Projeto criado a partir da base, módulo instalado e atualização idempotente sem perder leads existentes.
- Isolamento entre dois projetos e acesso negado a recursos de outro projeto.
- Link permitido redireciona corretamente; destino arbitrário e identificador inválido são recusados.
- Visualização, clique e cadastro aparecem separadamente; atribuição sobrevive ao formulário.
- Duplicação de relatório/evento não duplica comissão; estorno atualiza o resultado de forma auditável.
- Consentimento ausente não agenda marketing; revogação bloqueia envios pendentes.
- Página e formulário verificados no celular e no idioma escolhido.
- Dados demonstrativos identificados e separados dos resultados reais.

### Conferências específicas do fluxo Page/Blog antes do piloto

- `blog_cta` já aponta para uma página ou destino configurado. Reutilizar o bloco para ligar artigo e oferta.
- `lead_submit.php` aceita campos de campanha, mas o formulário `lead_form` inspecionado posta para URL fixa e não envia `content_campaign_key`; `cs_campaign` presente apenas na URL da página não é automaticamente enviado ao endpoint. Conferir e corrigir a propagação completa antes de declarar atribuição funcional.
- `form_lead_simple` não envia `external_url` na versão inspecionada. Para a captura central com destino externo, usar/configurar o bloco adequado; não confundir existência do endpoint com funcionamento de todos os modelos de formulário.
- O bloco `blog_list` inspecionado contém link de imagem com `/public/p.php`, enquanto o fluxo atual usa `/web/p.php`. Validar os links renderizados se esse bloco for utilizado.
- Conferir separadamente o preview público: `web/p.php` seleciona rascunho pela presença de `preview`; não foi vista autorização nessa rota. Revisar esse comportamento antes de tratar rascunhos de campanha como privados.

Esta análise leu código e documentação locais e a conversa compartilhada. Não executou testes funcionais, não verificou a instalação atual de produção e não confirmou termos de programas externos. Conforme a direção mais recente do proprietário, a proposta separa plataforma/planejamento no Core e operação pessoal no projeto, reaproveitando Page Blog por adaptação. A expansão comercial será analisada somente após a versão pessoal estar pronta e testada. Isso substitui a sugestão anterior de concentrar toda a operação de afiliados nas páginas globais do Core.
