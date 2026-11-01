# Funil de afiliados — etapa 4 pessoal

Addon de Afiliados + Landing Pages; integração opcional com o Blog. Tabelas próprias no banco do projeto: `affiliate_links`, `affiliate_link_audit`, `affiliate_events`, `affiliate_capture_forms`. Não altera tabelas financeiras ou o schema das landing pages.

## Fluxo

- Link público `/affiliate-link.php?k=<chave>` resolve somente oferta/landing cadastradas e ativas. Com landing, encaminha para ela; sem landing, encaminha para a saída da oferta.
- Landing vinculada mostra botão direto da oferta, sem obrigar captura. Depois de captar, usa a opção explícita do link (permanecer na página ou abrir oferta). Landings sem vínculo preservam suas ações anteriores de redirecionamento/WhatsApp.
- `/affiliate-out.php` registra clique e encaminha somente para o destino salvo na oferta ativa. Nunca aceita destino vindo da query. Não acrescenta IDs de sessão, dados de contato ou parâmetros de parceiro ao destino.
- Artigo publicado usa origem da entrada e transmite contexto opaco à landing indicada no CTA. Tokens de contexto são vinculados à sessão/projeto/página, expiram em 30 minutos e não expõem os rótulos ou contatos. Token de outra sessão/página é ignorado para atribuição; a landing continua abrindo como acesso direto.
- Reconhece `utm_source`, `utm_campaign`, `utm_medium`, `utm_content` e aliases `cs_source`/`cs_campaign`; somente rótulos limitados de até 80 caracteres sem links, e-mails ou query bruta. O modelo é a última entrada identificada da sessão em até 30 minutos. Cada formulário preserva seu próprio snapshot, evitando que outra aba troque a origem do cadastro.
- Uma landing pode ter vários links/canais para a mesma oferta. Outra oferta ativa exige outra landing ou pausa dos links anteriores. Visita direta à landing usa o primeiro link ativo disponível como botão; não assume a origem de divulgação desse link se não houve entrada pelo link de campanha.

## Métricas e captura

- Eventos distintos: visita ao artigo, visita à landing, clique na oferta e cadastro aceito. Venda e comissão permanecem manuais e separadas.
- Visitas/cliques repetidos são deduplicados por sessão, origem, alvo e janela fixa de 30 minutos. Não representam pessoas únicas. Mais de um cadastro legítimo na mesma janela continua sendo mais de um registro.
- Exclui administrador autenticado do projeto, prévia, métodos diferentes de GET para visitas, robôs identificáveis pelo user-agent, prefetch e sinais DNT/GPC. Não promete identificar todos os robôs nem impedir fraude de métricas.
- Eventos não guardam IP, user-agent, referer/URL completa, nome, telefone ou e-mail. Contatos ficam em `landing_page_leads`; o evento referencia somente o ID. A captura integrada não copia IP/UA para o lead.
- Formulário usa CSRF existente e token de 2 horas vinculado à sessão/projeto/landing. Captura, vínculo do formulário e evento são atômicos. Reenvio idêntico não duplica lead/evento; token reutilizado com outros dados é recusado. Campo-armadilha e limite de 60 formulários por sessão/janela ajudam a conter abuso básico.
- Contextos de navegação são limitados a 50 por sessão. Forms expirados permanecem no banco nesta versão; retenção/limpeza operacional deve ser definida na validação da etapa 6. Não foi agendada rotina de manutenção.

## Instalação

```powershell
docker exec app_php php /var/www/html/app/console/install_personal_funnel.php --owner-id=5 --apply
```

CLI exclusiva do laboratório e piloto pessoal, com os guardas da etapa 1. Instala o addon e os hooks opcionais canônicos de Blog/Landing Pages/Afiliados no projeto. As bases publicadas não são sincronizadas. Reaplicar preserva links, leads e eventos.

Cada arquivo é copiado primeiro para um temporário, conferido por SHA-256 e então substituído por rename. Isso reduz o risco de um arquivo ativo parcialmente gravado; a instalação inteira ainda envolve vários arquivos e DDL, devendo ser reexecutada e verificada após interrupção. `scripts/tests/funnel_recovery_check.php` verifica fonte/manifesto e tabelas do piloto e registra os hashes em `_deploy/funnel-recovery-check.json`.

Administração em Afiliados > Links de campanha e Afiliados > Funil. Relatório por período em America/Sao_Paulo, origem/campanha/canal/conteúdo e cadastros recentes com origem. Sem taxa de pessoas únicas ou venda automática.

Após sincronizar um módulo pai no piloto, reaplicar este instalador para garantir os hooks opcionais. Novos programas de afiliados, e-mail marketing, WhatsApp API, importação e postbacks não fazem parte desta etapa.
