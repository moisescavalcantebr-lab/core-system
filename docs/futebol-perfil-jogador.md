# Perfil do jogador — 23/10/2026

Jogadores 0.4.0: show.php passa a ser uma ficha administrativa com foto/iniciais, apelido, nome, estado, camisa, posicao e time resolvido pelo Meu Time. Dados pessoais e Elenco possuem edicao dentro da ficha, com Salvar e Cancelar. O menu Editar cadastro do card abre diretamente a secao pessoal nessa mesma pagina.

## Gravacao por secao

profile_helpers.php aceita apenas personal e roster, com listas explicitas de campos. A rota exige ADMIN e CSRF. O identificador do projeto continua vindo da configuracao do proprio projeto, nunca do formulario.

Dados pessoais atualizam nome, apelido, contato, nascimento e observacoes. Jogador e participante sao atualizados na mesma transacao. Se existir usuario PLAYER/FINANCE vinculado, somente seu nome e sincronizado. ID, login, email, senha, papel e estado do acesso nao sao alterados por essas edicoes. Contas ADMIN nao sao renomeadas.

Elenco atualiza posicao, camisa, pe dominante e situacao titular/reserva de jogadores ativos. Verifica posicao ativa, faixa e exclusividade da camisa e limite do elenco. Nao muda nome, contato, acesso, time/escalacao ou financeiro. Dados inativos continuam consultaveis; reativacao usa o fluxo existente.

Bloqueio por projeto e transacao protegem os salvamentos da ficha. Uma versao por secao impede sobrescrever silenciosamente uma edicao antiga da mesma secao; edicoes em secoes diferentes nao entram em conflito desnecessariamente. Uma falha no participante ou no nome vinculado desfaz toda a alteracao.

## Outros fluxos preservados

O cadastro inicial continua no formulario de criacao. Foto e outras opcoes apontam para o formulario completo existente, preservando a administracao de imagem, vinculo de login e permissoes. Essas operacoes nao foram convertidas em edicao parcial nesta etapa. Desativacao/reativacao mantem o fluxo anterior, com confirmacao na ficha. O bloco Acesso explica o gerenciamento pelo administrador no Gratis e apresenta os dados do acesso quando o plano permite.

## Validacao local

- scripts/tests/player_cards_test.php: cards e perfil em projeto/banco descartaveis; autorizacao/CSRF; campos escapados; datas; versoes antigas; camisa duplicada e posicao inexistente; preservacao de credenciais e vinculos; sincronizacao do participante; falha induzida no usuario com rollback integral; apresentacao do plano Gratis.
- scripts/tests/player_profile_ui.cjs: tres temas e larguras reais 1280, 768, 390 e 320; foto, abrir edicao por secao, cancelar/resetar sem POST, campos obrigatorios e ausencia de overflow.
- scripts/tests/player_cards_ui.cjs: regressao dos cards e seus menus.
- scripts/tests/football_modules_test.php: catalogo, base e rotas sincronizados e schema idempotente.

Copias de codigo atualizadas em modules/jogadores, bases/futebol e projects/sabia-fc. Backup privado da ficha anterior e digests dos dados em private-futebol/perfil-jogador-*. A atualizacao de arquivos nao modifica jogadores, participantes, acessos, escalacoes ou financeiro do projeto real; os digests anteriores/posteriores foram conferidos. Sem alteracao de schema e sem publicacao em producao.
