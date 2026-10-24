# Modulo Partidas

Modulo neutro para agenda e controle de partidas, confrontos ou eventos competitivos.

## Primeira versao

- Eventos/competicoes.
- Partidas com participantes A e B.
- Local, data, status e observacoes.
- Estrutura preparada para placar, resultados e escalacao.


## Agenda e preparacao do Amistoso gratis (0.3.0)

Criacao exige competicao: no Gratis, Amistoso externo. Novos amistosos sao sempre agendados, sem jogadores ou snapshot. A pagina Partidas e a agenda central, com referencia a competicao, adversario, data e local. Preparacao e confirmacao acontecem por POST com CSRF e permissao administrativa; Meu Time e copiado somente em Escalar time. Consultar o jogo nao o escala. Preparacao usa preparation_state (none/draft/confirmed), sem mudar o enum de status existente.

Uma trava de linha (match_agenda_mutex, id=1) serializa preparar, confirmar, atualizar escala, desfazer e iniciar. Somente uma partida pode estar em preparacao/confirmada ou em andamento. Confirmar exige titular e jogadores ativos; iniciar exige confirmacao. Editar jogadores invalida a confirmacao; partida iniciada nao permite alterar a escala por esses controladores. Atualizar a partir de Meu Time exige confirmacao da interface e substitui explicitamente titulares e reservas, em transacao; bloqueado se houver pagamentos vinculados. Desfazer preparacao preserva o agendamento e a ultima escala, mas libera a escolha de outro jogo.

Revisao e derivada, sem finalizar automaticamente: status scheduled e data anterior ao dia atual em America/Sao_Paulo. Horario ultrapassado no mesmo dia nao vence o jogo. Revisoes nao bloqueiam outra preparacao, permanecem listadas e admitem reagendamento (voltando sem preparacao ativa) ou finalizacao com os dois placares informados. Nao sao apagadas ou canceladas como atalho. Partidas live nunca entram em revisao apenas pela data. Finalizadas seguem para o historico da competicao. Limite de agendamentos do plano permanece existente.

Migracao aditiva: coluna preparation_state com padrao none e tabela singleton de trava. Escalacoes e resultados anteriores sao preservados; registros antigos exigem preparar/confirmar explicitamente, reaproveitando a copia existente, e so sao substituidos pelo comando de atualizar. Codigo e schema sao sincronizados no catalogo, base e projeto local. Backup privado antes da migracao e conferencia de todas as linhas anteriores. Nao reverter para codigo que copie automaticamente escalacoes em partidas ainda sem preparo; preservar os estados e historicos. Treinos e campeonatos do Start conservam seu fluxo anterior. Nenhuma publicacao em producao nesta etapa.
