# Blog do projeto — piloto pessoal

Módulo principal, versão de laboratório. Artigos e categorias pertencem ao banco do projeto (`project_blog_posts` e `project_blog_categories`). Não consulta `core_page_contents`, não copia artigos do Core e não cria tabelas no banco do Core.

Reaproveita `model_blog.json` e seis blocos PHP/CSS do Page Blog. `upstream.json` registra origem e hashes; `scripts/prepare-project-blog-assets.php` prepara essas cópias. A renderização usa escopo isolado e texto escapado antes de chamar os blocos originais. Esta primeira versão oferece título, resumo, autor, categorias, capa, blocos de conteúdo/texto/citação, ordenação e CTA para landing publicada do mesmo projeto. HTML livre e vídeo não fazem parte desta entrega.

O módulo não foi adicionado à base Marketing publicada. Instalação pessoal no laboratório:

```powershell
docker exec app_php php /var/www/html/scripts/prepare-project-blog-assets.php
docker exec app_php php /var/www/html/app/console/install_personal_blog.php --owner-id=5 --apply
```

O ID 5 é do proprietário confirmado no Docker local. O instalador reutiliza as proteções do piloto e preserva registros em reexecução. Templates não recebem dados reais; `projects/` continua runtime ignorado pelo Git.

Rotas públicas: `blog.php`, `blog-post.php?slug=...` e `blog-image.php?id=...`. Administração: `/admin/blog/`. Rascunhos e imagens de rascunhos exigem administrador ativo do projeto e sem troca de senha pendente. Prévia usa `no-store` e `noindex`. Imagens ficam em `storage/blog/images/`, fora da pasta web, com bloqueio de acesso direto Apache; entrega por rota que verifica publicação/autorização. Remover ou substituir a capa não elimina arquivos antigos automaticamente.

Alterações exigem POST/CSRF; edição usa revisão para evitar sobrescrita por outra aba. Categorias são criadas no projeto; não há exclusão de artigos/categorias nesta entrega. Retirar artigo do ar usa status Rascunho. A data da primeira publicação é preservada ao editar e republicar.

A instalação atualiza o handler de login apenas do projeto instalado para vincular a sessão ao ID do projeto (`project_login_context`), além de conferir o administrador ativo no próprio banco. Sessões anteriores precisam entrar novamente pelo login normal. Isso evita aceitar no Blog uma sessão de outro projeto quando os IDs locais dos usuários coincidem; não muda a senha nem o login do Core ou de outras bases.

CTAs não aceitam URL arbitrária: selecionam uma landing deste projeto. Se ela deixar de estar publicada, o CTA deixa de aparecer. O Blog funciona sem o módulo Landing Pages, apenas sem esse CTA. Leads continuam no módulo responsável pela captura. Não conta cliques nem vendas nesta fase.
