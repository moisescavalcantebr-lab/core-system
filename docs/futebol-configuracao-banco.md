# Ajuste de titulares e reservas

Estado: publicado em 03/11/2026.

Ao salvar uma configuração que reduz o campo ou o banco, o administrador recebe uma lista dos jogadores que voltarão aos Disponíveis e confirma antes de qualquer mudança. Voltar às configurações não modifica dados. O salvamento confirmado ajusta o perfil e o Meu Time na mesma transação, mantendo os titulares nas posições selecionadas e os primeiros reservas adicionados até o limite escolhido, de zero a oito por time. Posições mantidas são remapeadas pelo código para preservar os jogadores mesmo quando os índices internos mudam.

A confirmação é vinculada à nova composição e à escalação atual por assinatura usando o token de sessão; se a escalação mudar, é necessário conferir novamente. Reenvio é idempotente. Registros de partidas, financeiro, contas e cadastros dos jogadores não são modificados. Nenhuma redução foi aplicada no servidor durante o desenvolvimento.

Implementação no módulo Meu Time: `configuration_helpers.php`, `configuration_confirmation.php`, `save.php` e `config.php`, sincronizados com as bases Futebol e o projeto Sabiá FC. O manifesto de publicação está em `_deploy/team-config-reconcile-manifest.json`.

Testes em banco descartável aprovados: configuração 9/1, confirmação antes de gravar, token inválido e desatualizado, ajuste dos dois campos e bancos, ordem dos reservas, reenvio e remapeamento das posições mantidas; testes existentes de formações e autoescalação continuam aprovados. Tela de confirmação e envio conferidos em 1280, 390 e 320 px, sem transbordamento horizontal.

Publicação conjunta: `/opt/private-core-update/team-config-presence-20261103-bKHUgB`. Backup do código e do banco, lint, renderização autenticada de lista/configuração/time/confirmação, botão sem acesso e formulário de solicitação, destinos HTTPS e prévia pura de reconciliação aprovados. Os 35 arquivos foram verificados no host e Docker. Dados de negócio, Core e configurações privadas preservados. A escalação atual não foi ajustada pela publicação.
