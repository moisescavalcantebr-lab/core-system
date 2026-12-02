# Central de E-mail — leitura automática e links

Atualização autorizada e publicada em 30/10/2026, horário de São Paulo.

## Comportamento

Ao abrir uma mensagem na prévia ou na página completa, o navegador solicita a marcação como lida por POST com CSRF, reutilizando o endpoint e as permissões já existentes. A lista e seu rótulo acessível só são atualizados após confirmação do servidor. Contas Gmail/Zoho com organização remota autorizada recebem o comportamento; não foram adicionados escopos, alteradas conexões ou habilitada mutação no Outlook.

Falhas de carregamento não disparam marcação. Seleções canceladas antes da exibição não alteram leitura. Falhas ou respostas incertas não são repetidas automaticamente durante a sessão da página; o botão manual continua como alternativa. Uma mensagem sinalizada novamente como não lida pelo provedor pode ser marcada ao ser aberta posteriormente.

O HTML utiliza o conteúdo já recebido na abertura da mensagem, higienizado e colocado em `srcdoc`, sem uma segunda busca do corpo no provedor. Quando só há HTML, a marcação espera o carregamento do quadro. Na página completa, espera o carregamento da página.

URLs HTTP/HTTPS e endereços `www.` no texto simples tornam-se links. Âncoras HTML válidas abrem em nova aba com `noopener`, `noreferrer` e política sem referrer. Links relativos e protocolos ativos não são encaminhados para ações do Core. A Central permanece aberta.

O quadro mantém origem isolada, scripts, formulários e recursos externos bloqueados. A única liberação do sandbox é a navegação por links para abas externas. As abas de destino não herdam as restrições do leitor; o corpo do e-mail continua isolado. Referência: [documentação do iframe](https://developer.mozilla.org/en-US/docs/Web/HTML/Reference/Elements/iframe#sandbox).

## Validação

- 516 verificações existentes do piloto com provedores simulados.
- 17 verificações de renderização, URLs, protocolos, proteção contra conteúdo ativo e permissões.
- 9 cenários de interface: painel/página completa, texto/HTML, abertura em nova aba, isolamento de opener/referrer, carregamento com falha, gravação incerta sem retry automático, alternativa manual, troca rápida, fechamento durante carregamento e conta sem permissão de alteração.
- 6 cenários de ações remotas, 8 de leitura/lixeira e 12 de navegação do leitor.
- Testes de interface existentes ajustados para leitura automática e para resolver a versão de cache do CSS no carregador local de testes.
- Cinco arquivos da release conferidos no Docker pelos hashes do código local.

Os testes usam dados fictícios e interceptam as requisições; não alteram caixas reais nem abrem sites remetidos por mensagens reais.

## Publicação

Pacote restrito a `MailHtmlRenderer.php`, `_message_content.php`, `_message_organization.php`, `message_body.php` e `central_contas.js`. SHA-256 do pacote: `034b0feafebc27e0e19f55211701a2c86fcab06381f9234380b66f3162e65850`.

Backup e logs privados: `/opt/private-core-update/email-reading-20261031T005853Z-sQggcTZF` (identificador em UTC). Foram conferidas as versões anteriores, a sintaxe e os hashes após a instalação. A atualização respeitou a revalidação do OPcache e o JavaScript já possui versão de arquivo no layout.

Login do Core: HTTP 200. Mensagem e corpo HTML sem autenticação: HTTP 404. Configurações privadas preservadas por hash. Não houve migração, recriação de serviços, mudança de plano ou teste sobre mensagens reais. Relatórios em `_deploy/email-reading-session/`.

Para testar o comportamento novo em uma aba que já estava aberta, recarregar a Central.
