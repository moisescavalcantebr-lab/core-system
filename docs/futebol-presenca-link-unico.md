# Presença: link único por partida

Estado: publicado em 03/11/2026.

Gerar uma nova mensagem no painel de presença agora produz somente os dados da partida, um endereço curto `/p/<codigo>` e uma orientação breve. A mensagem não lista nomes e não cresce com o elenco. Mensagens antigas com links individuais continuam compatíveis.

Ao abrir o novo link, uma conta de jogador ativa já autenticada e vinculada a um único jogador segue diretamente para a própria confirmação. Sem essa sessão, o visitante busca pelo nome ou apelido, com pelo menos duas letras, entre os jogadores ativos. Até oito resultados mostram somente identificador, nome e apelido; consultas usam parâmetros SQL e escapam curingas. A seleção é validada novamente no servidor. A conta vinculada precisa estar ativa e ser PLAYER ou FINANCE para autenticar. Não há entrada automática pelo nome. A senha correta regenera a sessão e abre a confirmação individual existente, com Vou ou Não vou. Senha temporária exige a troca pelo fluxo existente. Há limite de oito falhas por sessão e projeto em cinco minutos; não é um bloqueio global de conta ou IP.

Sem conta utilizável, a seleção oferece Solicitar acesso, vinculada por token individual ao cadastro selecionado. O formulário e a aprovação continuam existentes. Conta inativa não ganha reativação pública: a página de solicitação orienta contato com o administrador. Escolher, buscar ou autenticar não confirma presença, não escala e não paga. Respostas ainda passam pelas regras existentes de prazo, vínculo financeiro e situação da partida.

O token compartilhado usa assinatura e finalidade distintas do individual, vinculadas ao projeto, identificador e criação da partida e geração de dados. É apenas navegação e acesso à busca. Reset, alteração do token e plano sem acesso são recusados; partidas canceladas e competições fechadas não oferecem busca. Nenhuma tabela ou migração nova. O helper de aliases e o endpoint raiz permanecem os mesmos.

Arquivos: `presence_links.php`, `presence_entry.php`, `availability.php` e `presenca.php` do módulo Partidas; cópias na base Futebol e no Sabiá FC sincronizadas. O módulo já copia todo o diretório administrativo, incluindo o novo helper. Manifesto: `_deploy/presence-match-entry-manifest.json`.

Validação em banco descartável: mensagem com um link e mais de trinta ativos; nomes e apelidos; homônimos por identificadores; exclusão de inativos; consultas curtas e curingas; dados mínimos; seleção e autenticação com CSRF; senha de outra conta recusada; sessão existente e identidade protegidas; troca de senha temporária; limite de tentativas; pedido de acesso vinculado; partida cancelada, plano grátis, token alterado e reset; todos os testes anteriores de aprovação, presença e links legados aprovados. Testes visuais com busca, resultado vazio, texto escapado, seleção por teclado, senha posterior e pedido de acesso em 320, 360, 390 e 1280 px sem transbordamento ou erros JavaScript. Capturas da busca e senha revisadas.

Não houve alteração dos dados de negócio de produção ou da política de cookies/Safari.

Publicação: `/opt/private-core-update/presence-match-entry-20261103-dcYlc8`. Backup de código e banco antes da ativação; lint dos arquivos preparados e hashes publicados aprovados. Testes reais de geração de mensagem, entrada anônima, busca, seleção com conta/senha, seleção sem acesso, sessão conectada por HTTPS e presença individual legada aprovados. Vinte arquivos idênticos no host e Docker; serviços saudáveis; Core, cadastros, respostas, partidas, financeiro, metadados e configurações privadas preservados. Gere uma nova mensagem para compartilhar o link da partida; links individuais antigos continuam válidos segundo as regras anteriores.
