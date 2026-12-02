# Backup do projeto — Sistema

Publicado no servidor em 02/11/2026, nas sete bases e nos projetos Meu Trabalho, Afiliados e Sabiá FC.

O item **Sistema → Backup do projeto** é exclusivo de ADMIN. A página identifica o projeto e sua base e lista os módulos efetivamente instalados, quantidades e resumos fornecidos pelos módulos. Não depende de Meu Time e não oferece seleção parcial.

O código comum está em `app/services/projects/system`. Cada `module.json` declara a política de dados, versão, configuração e, quando necessário, provedor de resumo. As tabelas vêm dos contratos e schemas instalados. Tabelas desconhecidas bloqueiam a operação com orientação para alinhar o módulo; elas nunca são ignoradas silenciosamente. Alterações de módulo ou schema exigem compatibilidade antes de restaurar.

## Operações

- Backup completo dos dados do banco, criptografado no formato `.projeto`, vinculado ao responsável confirmado no Core. Exige a senha atual do admin.
- Reset completo de cadastros, contas não administrativas, dados de uso, financeiro e históricos dos módulos. Recria os padrões declarados pelos módulos.
- Restauração substitui os dados de uso; não mescla bases. Confere responsável, base, módulos, estrutura e integridade antes de executar.
- Reset/restauração exigem senha, três avisos aceitos, frase e revisão recente. A transação faz rollback integral em falhas. Sessões antigas são invalidadas.

Todos os ADMINs, identidade/aparência, configuração de modo financeiro, vínculo com Core, plano e carteira admin/Core são preservados. As operações não movimentam dinheiro real nem serviços externos. Anexos binários armazenados no banco são codificados de forma reversível e fazem parte do backup. Fotos e comprovantes em pastas não são exportados; os arquivos existentes permanecem durante o reset.

## Distribuição

`ProjectSystemInstaller` copia helpers e página, integra bootstrap/controle de manutenção e adiciona o item ADMIN em Sistema sem substituir as demais rotas ou customizações do projeto. Novos projetos recebem o Sistema no provisionamento; sincronização de módulos mantém o recurso. Links antigos de Meu Time redirecionam à página nova, sem motor duplicado.

```sh
php scripts/sync-project-system.php --projects --check
php scripts/sync-project-system.php --projects
```

O script não abre bancos nem executa reset. A chave e os vínculos de proteção anteriores são migrados; o usuário informou que ainda não gerou backups, portanto não é mantido o formato antigo `.futebol`.

## Validação

`football_project_data_test.php`: proteção, isolamento de responsável, valores, reset, restauração entre projetos, colisões de IDs, revisão vencida, concorrência, rollback, autorização e controlador real em bancos descartáveis.

`project_system_data_test.php`: outras seis bases, incompatibilidade entre bases, tabela desconhecida, preservação de identidade e carteira Core, distribuição idempotente.

`football_project_data_ui.cjs`: prévias reais com tema e estilos da aplicação, formulários e telas 1280/768/390/360/320 sem overflow.

## Publicação de 02/11/2026

Release privada: `/opt/private-core-update/system-backup-20261102-6hX23c`. Backups prévios do código e dos quatro bancos (Core e três projetos), com integridade gzip verificada. 184 arquivos publicados com hashes finais conferidos. As contagens e checksums de todas as tabelas existentes permaneceram iguais; configurações protegidas, administradores e carteira Core preservados. Nenhum reset ou restauração foi executado no servidor.

A validação do banco usa o nome da configuração protegida do projeto, mantendo a conferência do responsável, ID, slug e caminho no Core; isso contempla projetos renomeados como Meu Trabalho, cujo banco existente mantém o nome anterior. O teste de dados inclui rejeição de banco diferente e restauração byte a byte de anexo PDF binário.

Páginas reais renderizadas como www-data com sessões temporárias restritas ao próprio projeto, incluindo o contexto de login de Afiliados. Logins HTTP200, backup exige autenticação HTTP302, chave privada HTTP403. PHP/Apache e phpMyAdmin permaneceram ativos; MySQL saudável.
