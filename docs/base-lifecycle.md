# Preparação, publicação e retirada de bases

Preparação local (Em teste / Pronta) e publicação são controles independentes.
Abrir laboratório preserva a publicação e não libera a exclusão da origem.
O botão de publicação local registra a intenção e protege a base; o envio ao
servidor continua pelo processo de deploy. Atualizações exigem a base Pronta.

## Servidor

Somente SUPER_ADMIN ativo pode descontinuar, reativar, despublicar ou solicitar
exclusão. Descontinuar bloqueia novos projetos e sincronizações de código;
projetos existentes continuam funcionando. Reativar não religa a vitrine.

Despublicar e excluir exigem ausência de TODOS os projetos vinculados,
independentemente do status, bases derivadas e demais dependências de banco.
Associações de configuração de planos e preços são arquivadas com a base.
Nenhum projeto ou banco de cliente é removido por esse fluxo.

Após despublicar, copie o comprovante na tela Preparação e publicação. Ele
identifica a mesma base nos dois ambientes, mas não é uma autenticação remota.
No laboratório, o SUPER_ADMIN confirma manualmente servidor, comprovante,
identificador e ausência de vínculos locais. A comunicação não é automática.

## Exclusão e recuperação

A solicitação no servidor é uma fila. O worker CLI de manutenção executado por
root verifica novamente permissões e vínculos, move a pasta para uma área
oculta `.retired-<uid>-<nonce>` no mesmo diretório de bases e retira o cadastro.
A cópia contém `.retirement.json` com os dados e associações anteriores.
O registro em `core_base_publications` e os eventos permanecem no banco.
Não há expurgo automático da recuperação. Restauração exige manutenção e
revisão explícita dos vínculos; copiar a pasta de volta não reativa a base.

Instalação inicial do agendamento no host (não dentro da interface web):

```cron
* * * * * root umask 077; /usr/bin/docker exec app_php php /var/www/html/app/console/process_base_retirements.php --apply >> /opt/private-core-update/base-retirements-worker.log 2>&1
```

O arquivo `/etc/cron.d/core-base-retirements` deve ser root:root 0644 e o
diretório de logs root:root 0700. Não conceder escrita geral em bases ao PHP.
Sem `--apply`, o worker não processa exclusões. Falhas deixam a solicitação
pendente e exigem revisar vínculos ou permissões. Consultar o histórico mesmo
depois que o cadastro da base for retirado.

O deploy consulta `base_release_policy.php` antes de substituir cada base.
Bases descontinuadas, despublicadas ou removidas são ignoradas. Falha ao
consultar a política interrompe a publicação. O identificador de uma base
retirada não pode ser reutilizado para criar outra base automaticamente.

Migração de instalação: `php app/console/migrate_core.php --apply` (manutenção).
Validação isolada: `php app/tests/base_lifecycle.php`.
