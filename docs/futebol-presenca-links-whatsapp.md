# Confirmação pelo link da lista do WhatsApp

Implementado localmente em 02/11/2026 e publicado no servidor em 03/11/2026.

## Uso

Em Partidas → Confirmação para o jogo, o administrador usa **Gerar lista com links individuais** e **Copiar lista**. A lista contém os dados da partida, nomes do elenco ativo e um link para cada nome, inclusive jogadores sem conta. O administrador cola o texto no WhatsApp. Não há integração nem envio automático pelo WhatsApp.

- Conta ativa e sessão válida: o link abre uma tela rápida com os dados da partida e Vou/Não vou.
- Sessão ausente: abre o login e retorna ao link após autenticar, inclusive se for necessário alterar a senha temporária.
- Conta ausente, inativa, sem vínculo válido ou área não liberada: mostra orientação para solicitar acesso ao administrador; o admin continua podendo responder pelo painel.
- Conta diferente: não pode responder pelo outro nome; orienta usar o link próprio ou trocar de conta.
- A tela do link é exclusiva de presença. Após responder, permanece nela e mostra a resposta registrada, sem valores, Pix, crédito ou botões de pagamento. As regras existentes de cobrança por confirmação continuam no servidor; os pagamentos são resolvidos no financeiro. Escalação, prazo e bloqueio de alteração após vínculo financeiro são preservados.

Abrir o link nunca registra presença nem movimenta dinheiro. A lista enviada é uma cópia e não se atualiza dentro do WhatsApp; o painel acompanha as respostas atuais.

## Implementação

`presence_links.php` gera links assinados, vinculados ao projeto, à partida, ao cadastro e à geração de dados. A assinatura valida a navegação e não substitui o login. A chave é criada apenas no POST administrativo com CSRF, em configuração de Sistema fora dos dados exportados dos módulos. Links anteriores ao reset deixam de ser aceitos. Nenhuma tabela ou coluna nova.

`web/presenca.php` não expõe o cadastro antes da autenticação, aceita gravação somente por POST autenticado, com identidade conferida e CSRF; GET nunca confirma. Envia no-store/no-referrer. O retorno de login é interno e restrito ao próprio projeto, com prazo de 30 minutos, sem aceitar URL arbitrária. O arquivo público foi incluído no contrato de cópia do módulo Partidas para novas instalações.

Base Futebol, pacote e páginas do Sabiá FC sincronizados. Manifesto da publicação: `_deploy/football-presence-links-manifest.json`.

## Validação

`football_presence_links_test.php`: HTTP com cookies e banco descartável; assinatura, alteração de token, criação de lista com CSRF, GET sem resposta, falta de conta, conta inativa, nome diferente, erro de senha e retorno após login, troca obrigatória de senha, confirmação própria, resposta pelo admin sem criar conta, prazo fechado, geração após reset e bloqueio de redirecionamentos externos. Chave do Sistema fora do backup de módulos.

`football_presence_links_ui.cjs`: lista, cópia automática e seleção manual, telas de login e sem acesso em 320/360/390/1280px, sem overflow nem erros JavaScript. Prévias usam os estilos reais da aplicação.

`football_start_dashboard_test.php`: regressão aprovada de presença, cobrança por confirmação, crédito/pagamento parcial, pendências, cancelamento, exclusão e escalação.

## Publicação de 03/11/2026

Release privada: `/opt/private-core-update/presence-links-20261103-nR8gnq`. 24 arquivos: 14 atualizados e 10 novos, na base Futebol, módulo e projeto Sabiá FC. Backups prévios do código e do banco do projeto, com integridade gzip conferida. Nenhuma migração de tabelas ou colunas.

Renderização real da lista administrativa, login com contexto de retorno e tela rápida do jogador como www-data, com sessões temporárias. Gerar a lista inicializa apenas a chave de navegação em configuração de Sistema; nenhuma resposta foi gravada e nenhum pagamento foi executado durante a verificação. Contagens e checksums dos dados de negócio e Core preservados, configurações e arquivos privados intactos, hashes de todos os arquivos publicados conferidos. Acesso administrativo anônimo exige login e link inválido retorna 404.
