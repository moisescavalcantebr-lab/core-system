# Cards de Jogadores

O modelo Elenco prioriza avatar/foto, nome, posicao, camisa e formacao atual. Os nomes das formacoes respeitam Meu Time e a validacao compartilhada de vagas; jogadores fora dos campos aparecem como Disponivel. Sem Meu Time instalado, o cadastro funciona normalmente e informa Sem formacao definida.

Ver perfil continua levando para a ficha existente. Editar e Desativar ficam no menu de opcoes. A desativacao exige confirmacao visual e mantem o endpoint original com POST e CSRF. Cancelar a confirmacao nao envia o formulario. O aviso informa que posicao e camisa serao liberadas, conforme o comportamento ja existente do endpoint.

## Ranking de participacao

Cada card tem uma area reservada, com traco e identificacao de ranking ainda nao calculado. Nao sao mostrados pontos ficticios, posicoes por ordem de cadastro ou a classificacao antiga baseada em presencas. A regra geral de um ponto por partida finalizada sera implementada separadamente.

Nenhuma tabela ou historico foi alterado nesta entrega. As tabelas de partidas/presencas nao sao consultadas para preencher esse espaco.

## Atualizacao

Depois do deploy, sincronizar o modulo Jogadores no projeto. O layout utiliza as variaveis de tema existentes, com cards responsivos e duas colunas no celular. A foto possui iniciais como alternativa quando nao ha arquivo cadastrado.

## Testes

- `docker exec app_php php /var/www/html/scripts/tests/player_cards_test.php`
- `node scripts/tests/player_cards_ui.cjs` com Playwright disponivel via NODE_PATH.
- `docker exec app_php php /var/www/html/scripts/tests/football_modules_test.php`

Os testes usam banco temporario, verificam cadastros e formacoes preservados, funcionamento sem Meu Time, identificacao de nomes personalizados, escape, controle de acesso e CSRF. A verificacao visual cobre temas claro, escuro e sunset, largura de 320 a 1440px, carregamento de foto, menu, confirmacao e cancelamento de desativacao.

## Card compacto e analise do perfil — 23/10/2026

Time e posicao passam a ocupar uma unica faixa horizontal abaixo do nome, retirando a linha exclusiva de formacao. A altura minima do card passa de 340 para 300 pixels; avatar, nome, estado, camisa, ranking e acoes permanecem. Nomes longos sao truncados somente na apresentacao da faixa, com descricao completa no title; a sigla da posicao permanece nessa descricao. Catalogo, base Futebol e Sabia FC local foram sincronizados, sem modificar banco ou escalacao.

Os testes visuais agora usam a largura real solicitada no Playwright. Conferidos 1440, 1024, 640, 360 e 320 pixels, temas dark, light e sunset, mesma linha de time/posicao, duas colunas no celular, foto, menu, confirmacao, teclado e ausencia de overflow. Teste PHP mantem a verificacao de autorizacao, CSRF e preservacao de jogadores e formacoes.

### Proposta para o perfil (implementada parcialmente na etapa seguinte)

A rota show.php deve ser a ficha unica, com foto, apelido, camisa, time e posicao no cabecalho. As secoes Dados pessoais, Elenco e Acesso podem oferecer Editar, Salvar e Cancelar dentro da propria ficha, sem abrir o formulario completo atual. Dados pessoais incluem nome, apelido, nascimento, contato e observacoes; Elenco inclui posicao, camisa, pe dominante e estado; Acesso permanece separado e respeita o plano.

Cada salvamento deve aceitar apenas os campos da secao, conferir ADMIN/CSRF, validar as regras existentes e atualizar jogador/participante atomicamente. O fluxo atual update.php espera o formulario completo e interpreta campos de acesso ausentes como desativacao; nao deve ser reutilizado diretamente para edicoes parciais. Alterar apelido ou posicao nao pode modificar credenciais, vinculos de usuario, permissoes, financeiro ou escalação. Novo cadastro pode continuar usando create.php; links de edicao podem apontar para a ficha quando esse fluxo estiver implementado.


A ficha integrada e a edicao de Dados pessoais/Elenco foram implementadas em seguida. Foto, credenciais e reativacao mantem os fluxos completos existentes. Detalhes e testes em `docs/futebol-perfil-jogador.md`.
