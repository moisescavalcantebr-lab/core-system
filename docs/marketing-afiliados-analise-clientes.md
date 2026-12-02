# Análise para clientes — preparação após validação local

Data: 29/10/2026. Existe uma implementação pessoal testada no Docker, em modo de prévia. Esta análise prepara a evolução; a liberação comercial depende do uso pessoal continuado e de nova homologação. Nenhuma base, plano, preço ou catálogo comercial foi publicado.

Atualização de 01/11/2026: o piloto foi instalado no projeto pessoal de produção s-afiliados, mantendo somente prévias. A autenticação vinculada foi consolidada nas rotas desse projeto e testada em fixtures; os demais projetos/bases não receberam essa alteração. O requisito de revisão do scaffold geral continua válido. Evidências e limites em [publicação do piloto](marketing-afiliados-publicacao-2026-11-01.md).

## O que deve permanecer no Core e no projeto

| Capacidade | Responsável |
| --- | --- |
| Provisionamento, instalação, dependências, versão e atualização dos pacotes | Core |
| Autenticação comum vinculada ao projeto, permissões e isolamento | Scaffold/infraestrutura mantidos pelo Core |
| Planejamento editorial, ideias e calendário do proprietário | Content Studio do Core |
| Código reutilizável, modelos e manifestos de Blog/Afiliados/Funil/Relacionamento | Repositório de módulos mantido pelo Core |
| Artigos, capas, páginas e identidade da operação | Banco e armazenamento do projeto |
| Ofertas, links, atribuição, contatos e consentimento | Banco do projeto |
| Comissões, gastos e relatórios por moeda | Banco do projeto; não carteira financeira do Core |
| Conta e segredos do futuro provedor de marketing | Configuração privada vinculada ao projeto; sem tokens pessoais do Core |
| Atendimento e caixa de e-mail profissional do proprietário | Central/caixa pessoal, separada da automação |
| Resumo eventualmente exibido no Core | Consulta autorizada ao projeto, sem duplicar cadastro de leads ou finanças |

## Pacotes candidatos

- Blog funciona como módulo principal usando os modelos já existentes; categorias, artigos e capas são do projeto.
- Afiliados é módulo principal e funciona com destino externo mesmo sem Blog/Landing Pages.
- Funil Afiliados é addon de Afiliados/Landing Pages, com integração opcional ao Blog.
- Relacionamento é módulo principal com captura nas Landing Pages e página própria de inscrição; Funil é opcional. No produto atual só gera prévias.
- Tráfego e Content Studio mantêm as funções já existentes; não prometer execução automática de anúncios nem publicação automática do Studio.

Manter os módulos draft até cumprir os critérios abaixo. Não distribuir o piloto pessoal como template: exportar somente código, esquema e textos neutros. Excluir registros, capas pessoais, configurações privadas, recibos, logs e artefatos de QA.

## Requisitos antes de clientes

1. **Identidade e autenticação compartilhada.** Consolidar o contrato project_login_context na camada comum, em todas as rotas administrativas/legadas e fluxos de login/reset, sem depender de cada módulo. As novas telas validam contexto, papel e estado; o scaffold atual ainda consulta project_user_id no banco corrente. Em navegação de fixture para outra com ID de usuário coincidente, o login antigo chegou ao dashboard sem novo login. Isso exige correção e teste geral antes de múltiplos proprietários; o isolamento testado dos módulos novos não certifica todas as rotas legadas. Revisar login e bootstrap para sessões antigas e confirmar logout/entrada sem confundir usuário.
2. **Empacotamento e migração.** Unificar os instaladores experimentais em mecanismo de migração versionada, verificação de dependências e recuperação. Sincronizar os hooks canônicos para uma versão candidata da base, preservando compatibilidade de captura. Aplicar em clone, com backup e teste de restauração de banco, uploads e configuração privada.
3. **Capacidade por projeto.** Permissões de editor/operador além de administrador, limites de contatos/eventos/arquivos e autorização do Core para consultar resumos. Testar dois proprietários reais, IDs coincidentes, requisições cruzadas e administração central.
4. **E-mail real, se contratado.** Adaptador específico de provedor compatível, credenciais segregadas, remetente/domínio verificados, testes autorizados, supressão de bounce/reclamação, webhooks autenticados, conciliação de resultados incertos e idempotência. A interface de envio e testes falsos atuais não são uma integração homologada.
5. **Operação pública.** Limites de abuso do servidor/provedor além do limite por sessão, observabilidade, rotinas controladas de retenção e exportação/remoção de dados conforme o procedimento definido para o produto. Nada disso está sendo agendado automaticamente nesta entrega.
6. **Experiência do cliente.** Identidade pública configurável, textos de autorização/privacidade e aviso de afiliado por operação, idioma completo de páginas e mensagens. Paginação/busca/exportação para volumes maiores: o painel pessoal mostra somente os 50 contatos e 30 mensagens/eventos mais recentes.
7. **Suporte e planos.** Definir responsabilidades por conteúdo, aprovação dos parceiros, custos do provedor, suporte, backups e limites. Medir custo e uso antes de fixar preço. Não prometer faturamento, entregabilidade ou aprovação em programa de afiliados.
8. **Evidência pessoal.** Usar uma oferta conferida e conteúdo real; registrar o que facilitou/dificultou a operação, sem confundir dados simulados com vendas. Só então revisar o pacote comercial e decidir promoção de draft.

## Zoho e escolha futura

O proprietário confirmou Zoho e depois escolheu manter apenas prévias locais. Zoho não foi conectado.

As políticas consultadas em 29/10/2026 restringem campanhas no [Zoho Mail](https://www.zoho.com/mail/help/usage-policy.html) e proíbem marketing de afiliados no [Zoho Campaigns](https://www.zoho.com/campaigns/prohibited-content.html). A caixa profissional pode continuar para correspondência comum. A [página oficial do AWeber](https://www.aweber.com/email-automation.htm) apresenta automação voltada também a afiliados; é somente um candidato para avaliação futura, sem conta, contratação ou integração realizada. Reconfirmar regras e condições da oferta antes de selecionar e ativar qualquer provedor.

## Decisão atual

Finalizar o escopo pessoal local e recolher experiência de uso. A análise de arquitetura/pacotes está registrada; comercialização, autenticação comum completa, migração geral e e-mail real permanecem trabalhos futuros explícitos. Não ativar novos planos/clientes por efeito desta análise.
