# Central de Email: leitura e sincronização automática

## Visual

Não lidas mantêm o ponto azul e o texto em negrito. A linha completa, incluindo a área dos botões e a data, recebe fundo azul mais evidente. Lidas usam o fundo neutro e assunto em cor secundária. A sinalização personalizada e a seleção da mensagem continuam com seus próprios destaques.

## Atualização ao abrir

As páginas de lista unificada e de conta iniciam um POST protegido por proprietário e CSRF ao abrir/recarregar. A unificada percorre as caixas conectadas; a individual atualiza somente a conta selecionada. O retorno pelo histórico do navegador também inicia uma atualização quando a página é restaurada do cache.

São reutilizados os lotes, bloqueios por proprietário/conta, intervalo mínimo e espera do provedor. Há um lote por caixa, sem tentativas automáticas repetidas ou carregamento ilimitado de mensagens antigas. O botão manual continua disponível para continuar lotes ou tentar novamente após falhas.

A sessão PHP é liberada antes das chamadas de rede. Ao concluir, a Central consulta novamente a lista pela mesma URL e preserva pasta, filtro, página, busca armazenada, posição da lista e leitor aberto. Atualizar a lista não recarrega a página nem executa o JavaScript recebido no HTML, evitando ciclos de sincronização.

Ações de leitor e marcações usam delegação para continuar funcionando nas novas linhas. A leitura automática espera a sincronização terminar antes de tentar marcar a mensagem como lida. Uma gravação local concorrente impede substituir a lista por um retrato potencialmente antigo; o status orienta recarregar nesses casos. Falhas preservam a lista e os controles manuais.

## Arquivos de produção

- `app/services/mail/MailSyncAllService.php`
- `app/actions/central_contas/auto_sync.php`
- `web/admin/central_contas/_inbox.php`
- `web/assets/js/central_contas.js`
- `web/assets/css/admin/central_contas.css`

Não há alteração de schema, credenciais, contas ou permissões de provedor.

## Verificação local

- Piloto PHP: 524 verificações sintéticas, incluindo intervalo, espera, conexão, proprietário, OAuth e estado de leitura.
- UI de sincronização/cores: 9 cenários em claro/escuro e desktop/celular, recarga sem ciclos, contexto da lista, leitor preservado, ações nas novas linhas e erros controlados.
- Regressão: leitura automática (9), leitor (12), leitura/Lixeira (8), marcações (4) e ações remotas (6).
- Todos os testes usam provedores simulados e mensagens sintéticas; não acessam caixas reais nem enviam mensagens.

Publicado em 31/10/2026 junto ao fluxo de contribuição e crédito. CSS/JavaScript públicos conferidos por SHA-256; Core e Sabiá FC responderam HTTP 200 no login. Backup privado: `/opt/private-core-update/credit-mail-20261031-zBVggs38`.