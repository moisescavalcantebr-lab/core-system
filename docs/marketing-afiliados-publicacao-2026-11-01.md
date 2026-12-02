# Afiliados pessoais — publicação em 01/11/2026

Atualização solicitada pelo proprietário antes de escolher um produto digital na ClickBank e montar as páginas de divulgação/captura. A campanha, seu conteúdo e o orçamento não foram definidos nesta publicação.

## Destino confirmado

- Servidor configurado: meuprojetoweb.com, workspace /opt/workspace.
- Projeto existente: **Sistema de Afiliados**, slug **s-afiliados**, ID de produção **14**, base Marketing.
- A identidade do proprietário foi comparada ao piloto local por SHA-256 do e-mail, sem reutilizar o ID local 23 nem copiar banco ou senha do laboratório.
- O projeto já tinha administrador. Nome, identidade, senha, configurações e dados existentes foram preservados.

## Entrega e validação

Instalados Blog, Afiliados, Funil e Relacionamento somente no projeto selecionado. O catálogo de código já continha grande parte dos arquivos desde a publicação anterior; a entrega acrescentou o publicador, o instalador conjunto e a autenticação vinculada ao projeto, e instalou os módulos na instância s-afiliados.

O banco passou de seis para 23 tabelas; CHECK TABLE QUICK aprovado. Os registros das tabelas anteriores e o fingerprint das credenciais foram comparados antes/depois. Nenhum contato, oferta, mensagem ou comissão fictícia foi transferido dos testes.

E-mail permanece exclusivamente em prévia: inscrições pausadas, zero inscritos e zero mensagens preparadas na conferência. Não foi conectado provedor de e-mail, WhatsApp automático, conta da ClickBank ou plataforma de anúncios. A captura de leads da landing continua separada do consentimento opcional de marketing.

O login e as rotas antigas deste projeto receberam verificação de project_login_context, usuário ativo e papel. A tela de login permite entrar quando há sessão de outro projeto. Os testes em duas fixtures verificaram recusa de sessão cruzada no dashboard, perfil e administração das landings, além de preservação da senha e reexecução do instalador. Essa correção foi aplicada apenas ao piloto; a consolidação do scaffold de todas as bases/projetos permanece requisito antes de liberação comercial geral.

Reexecutados e aprovados: project_blog_test.php, project_affiliates_test.php, project_funnel_test.php, project_relationship_test.php e landing_page_banners_test.php. O teste de relacionamento inclui o novo instalador conjunto, restauração em banco descartável, rollback, prévias e isolamento. As fixtures foram removidas. Conferidos 47 arquivos PHP e os hashes/JSON dos 75 arquivos exatos do pacote.

## Publicação e reversão

- Código enviado em branch própria: codex/afiliados-publicacao-20261101, commit de produto c119367d94f28c347aba41174e575c2ddd0ab610.
- Pacote restrito a 75 arquivos; SHA-256: 6792da9dd3952917be5204d2350d88e58bdcc8f68e4982b2633260ffe97e353d.
- Backup remoto privado: /opt/private-core-update/affiliate-release-20261101-c119367d.
- Backup de Core e banco do projeto: before.sql.gz; SHA-256 7c706e3b270620e5b21b60b67f70b490c51826a77d63c4ec9d09b162bbf3085e.
- Backup completo dos arquivos do projeto: project-before.tar.gz; SHA-256 2c623809d7e3048a035a6e400d307218c92a601515a2dc42586d2b015faea32d.
- Backup dos arquivos de código anteriores: code-before.tar.gz; SHA-256 729712f089b24d663e66325f60872c1793e3b2b9d47f8b0883519cb2b087c379.

A rotina confere identidade, hashes e caminhos antes de aplicar; mantém cópia de reversão de código. Em falha, restaura código e preserva o dump para análise. Não restaura bancos automaticamente, para não sobrescrever operações legítimas. Os backups reais permanecem privados, fora da raiz pública e do Git. A restauração do backup real desta publicação não foi ensaiada; o teste de restauração mencionado acima usou fixtures.

Não houve rebuild, alteração de Compose, troca de plano ou reinício de MySQL. Seu container permaneceu healthy, com contador 89 antes/depois. Apache recebeu reload graceful. Outros projetos, bases publicadas e alterações de Futebol no workspace não foram sincronizados por esta publicação. A branch de trabalho e o arquivo de outra tarefa que já estava no índice Git foram preservados.

## Conferência de produção

- Login do Core, login do projeto, Blog e inscrição: HTTP 200, sem avisos/erros PHP nos corpos recebidos.
- Dashboard e administração de Landing Pages anônimos: HTTP 302 para o login correto.
- Administração de Blog, Afiliados e Relacionamento anônima: HTTP 403.
- Configurações privadas e publicador pela web: HTTP 403.
- 66 arquivos instalados dos módulos comparados com as fontes por SHA-256; helper de autenticação comparado com o template.
- Configurações privadas e credenciais preservadas; MySQL sem reinício durante a aplicação.

Login real com a senha do proprietário não foi executado pelo agente. A validação autenticada ocorreu nas fixtures; no servidor foram conferidos identidade, hashes, banco, preservação e comportamento anônimo. Relatórios locais em _deploy/affiliate-publication-session.

## Próximo passo

O proprietário escolhe o produto digital da ClickBank e informa seu link/página de venda e a referência de afiliado. Depois serão preparados o conteúdo útil de divulgação, a landing de captura e o acesso à oferta após cadastro. Conferir as condições específicas do produtor/programa e o canal de anúncio escolhido antes de ativar tráfego pago. Ainda não existe uma campanha ClickBank publicada ou orçamento de anúncios autorizado.

Acesso: https://meuprojetoweb.com/projects/s-afiliados/web/admin/login.php
