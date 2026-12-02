# Padrão visual administrativo

O Core e as sete bases utilizam a mesma camada de componentes, derivada do visual aprovado do Futebol. A origem é web/assets/css/admin/system.css. Cada base e projeto recebe uma cópia independente para funcionar também fora do Core.

## Manutenção

Altere a origem e execute:

    php scripts/sync-admin-design.php --projects
    php scripts/sync-admin-design.php --projects --check

Sem --projects são atualizados somente o Core e as bases. A opção --check não escreve e retorna erro se houver cópias desatualizadas. O sincronizador modifica apenas system.css e sua importação versionada em core_admin.css. Preserva estilos particulares, temas, menus, configurações, módulos e dados. Novos projetos herdam o padrão da base. Projetos existentes recebem o padrão pelo sincronizador; não é necessário reinstalar módulos ou executar schemas.

## Páginas do menu Sistema

Perfil, Configurações, Upgrade e confirmação de upgrade foram alinhados ao padrão em 30/10/2026. Perfil e Configurações utilizam corpos de apresentação canônicos em `app/services/projects/templates/system/`; cada base/projeto mantém seu próprio bootstrap, autorização, consultas e rotinas de salvamento. Upgrade mantém os cálculos e os seletores de ciclo existentes; seus estilos ficam na camada compartilhada.

Para atualizar as cópias de apresentação e conferir o alinhamento:

    php scripts/sync-system-pages.php --projects
    php scripts/sync-admin-design.php --projects
    php scripts/sync-system-pages.php --projects --check
    php scripts/sync-admin-design.php --projects --check

O sincronizador de páginas preserva os campos e recusa formulários com campos personalizados diferentes. Ele também versiona o link de `core_admin.css` pelo arquivo modificado; a importação de `system.css` continua versionada por hash. Isso evita manter o visual anterior em cache. Os dois modos de conferência devem terminar sem arquivos pendentes.

Prévia com dados fictícios, sem banco nem pagamento:

    php scripts/tests/system_pages_preview.php
    node scripts/tests/system_pages_ui.cjs

## Componentes

- Estrutura: c-page, c-page-header, c-page-title, c-page-subtitle, c-page-actions, c-page-content.
- Painéis: c-card, c-dashboard-card, c-dashboard-grid, c-metric.
- Formulários: c-form, c-form-section, c-form-section-title, c-form-grid, c-form-group, c-form-wide, c-form-actions e c-form-save.
- Controles: c-input, c-check-label, c-btn-secondary, c-btn-primary e c-btn-danger.
- Listagens: c-table-wrapper e c-table. Tabelas largas devem ficar dentro do wrapper para rolar sem ampliar a página.
- Situações: c-badge e variantes success, warning, danger, info e neutral.

Use as variáveis do tema: bg-card, bg-input, text-primary, text-secondary, border-color, primary-color e cores de situação. A camada fornece compatibilidade com os temas antigos que utilizam color-primary. Evite cores fixas em telas novas.

Os nomes football-form continuam funcionando para preservar formulários instalados; as regras comuns foram retiradas da folha exclusiva do Futebol e centralizadas. Regras de negócio e layouts especializados (campo, escalação, calendário, gráficos, editor e cliente de e-mail) permanecem em seus módulos.

## Dimensões

Títulos de página 22px (20px no celular), seções 16px, corpo dos campos 13px, rótulos 12px. Cards com raio de 10px e espaçamento interno de 20px (16px no celular). Campos de pelo menos 42px; ações de 40px no desktop e 42px no celular. Espaçamento comum de 16px. Ações e grades quebram de linha; formulários comuns usam uma coluna abaixo de 700px. Respeita movimento reduzido e foco por teclado.

## Conferência local

    node scripts/tests/admin_design_preview.cjs --serve

Abre uma prévia somente local em http://127.0.0.1:8765/core-dark.html, com dados fictícios e os estilos reais de cada base. Permite alternar entre as bases e temas claro/escuro. A prévia não autentica usuários nem consulta registros reais. Para validar telas específicas, utilize também os testes do módulo correspondente.
