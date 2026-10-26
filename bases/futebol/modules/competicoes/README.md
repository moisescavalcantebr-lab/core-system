# Competicoes

Modulo base para competicoes externas e internas.

- Externa: meu time contra outros times.
- Interna: disputas entre jogadores ou equipes internas.

## Apresentacao do Start

Catalogo, paines de campeonato/treino e formulario seguem o padrao de cards do Futebol, com campos responsivos e acao Criar Partida apenas no cabecalho. As mesmas regras de disponibilidade, limites, pontuacao e classificacao continuam em uso. Ajustes restritos a apresentacao; nao ativa planos, nao cria competicoes novas no projeto e nao migra agendamentos ou resultados. A classificacao de competicoes permanece separada do ranking de participacao do elenco.

## Exclusão e histórico de campeonatos

Excluir abre uma tela de impacto e exige CSRF e confirmação explícita. A exclusão utiliza o mutex da Agenda e uma transação para remover somente registros ligados à competição: partidas, participações, escalações, confirmações/logs, eventos ao vivo, logs de ciclo, estatísticas, súmulas/resultados, classificação/linhas, regras e participantes. Tabelas opcionais são detectadas; erros de exclusão não são ignorados. Vínculos financeiros bloqueiam a operação. Jogadores, Meu Time e outras competições permanecem intactos.

Finalizar exige confirmação e ausência de partidas agendadas, ao vivo ou em revisão. Partidas canceladas não impedem o encerramento. O registro recebe finished_at e closed_snapshot (colunas anuláveis), incluindo nome do time e indicadores/configuração da classificação. O histórico lista campeonatos finalizados com paginação. O encerramento libera o próximo campeonato, mantendo os dados anteriores em consulta. Rotas antigas de edição de campeonato, regras, participantes e classificação não alteram campeonatos finalizados. Exclusão permanente do arquivo continua possível mediante a tela de confirmação e o bloqueio financeiro.

Registros finalizados antes deste recurso continuam acessíveis; sem snapshot antigo, não é possível reconstruir nomes de time de épocas anteriores. A lista sinaliza esses registros. Nenhum campeonato existente é encerrado ou excluído durante a instalação.

## Cartões por campeonato

A coluna cards_enabled permite escolher a política em Criar/Editar campeonato, mesmo após cadastrar partidas. Novos campeonatos recebem a preferência de Meu Time; depois de salvos, são independentes dessa preferência. Registros antigos sem escolha explícita permanecem desativados até habilitação pelo administrador, sem apagar totais/eventos anteriores. O Grátis continua sem controles de cartões. A escolha é preservada no snapshot de encerramento.
