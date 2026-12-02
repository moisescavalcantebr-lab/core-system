# Reinício parcial ou completo do Futebol — proposta

Análise em 02/11/2026. Não implementado; nenhum dado foi zerado. O usuário pediu definir o que pode ou não ser limpo antes de publicar a próxima entrega.

## O que já existe

Existem encerramento de jogador, cancelamento/regularização de partida, finalização de competição e exclusão esportiva com preservação financeira. Não há um reinício funcional integrado de Futebol. O Core possui exclusão definitiva de projeto, que remove projeto/arquivos e banco após o prazo próprio; não atende ao reinício do uso de um projeto existente e não deve ser reutilizada para esse fim.

## Duas opções de uso

1. **Parcial, por área e seleção.** Refazer formações e banco; limpar agendamentos ou competições/históricos selecionados; manter os demais dados. Cada item selecionado continua respeitando os impedimentos reais. Não apagar o jogador para apenas refazer uma escalação.
2. **Completo, novo ciclo de uso.** Encerrar o ciclo esportivo atual e iniciar outro vazio. A decidir se conserva o elenco existente ou encerra seus cadastros para receber novas inscrições. Não equivale a apagar o projeto ou o banco. Dados antigos podem ficar arquivados ou ser removidos do histórico esportivo após regularização, conforme a escolha que ainda será definida.

## Matriz sugerida para decisão

| Área | Parcial | Completo | Sugestão |
|---|---|---|---|
| Formações e banco | Selecionar o que refazer | Limpar organização atual | Elenco não é a escalação; tratar separadamente |
| Partidas/agendamentos | Selecionados | Encerrar/limpar o ciclo esportivo | Cancelar jogos não realizados e regularizar antes de excluir |
| Competições e histórico esportivo | Selecionados | Arquivar ou excluir o ciclo anterior, a decidir | Não estornar partidas realizadas apenas por limpar histórico |
| Jogadores | Manter | Manter ou encerrar cadastros, a decidir | Encerramento só depois de crédito e pendências zerados corretamente |
| Caixa, cobranças, crédito, saques e comprovantes | Preservar | Preservar o registro financeiro | Novo período de acompanhamento pode começar sem apagar dinheiro ou auditoria |
| Conta administrativa | Preservar | Preservar | Evitar perder acesso ao projeto |
| Nome, logo, modalidade, aparência, regras e configurações | Preservar por padrão | Preservar ou redefinir itens escolhidos | Decisão separada dos dados de uso |
| Plano, assinatura e carteira entre projeto/Core | Preservar | Preservar | Estão fora do reinício do Futebol |

## Regras recomendadas

Crédito e dívida não somem por reinício. A saída de um jogador exige regularização; valor devolvido de partida cancelada pode continuar no crédito se o elenco for mantido. O caixa precisa continuar refletindo os lançamentos reais, mesmo que a tela passe a acompanhar um período novo. Comprovantes e auditorias permanecem associados aos registros financeiros originais.

O reinício não muda IDs de registros antigos nem reutiliza sua identidade em cadastros novos. Não usar TRUNCATE/reset de contadores. Mantém o isolamento entre cadastros encerrados e novas inscrições.

Uma implementação futura deve ser exclusiva do ADMIN, ter prévia do impacto por área, mostrar os impedimentos com links, exigir confirmação explícita e registrar o que foi feito. Deve aproveitar os mesmos validadores da exclusão individual. Precisa de backup/restauração verificáveis e proteção contra repetição e operações concorrentes. Nenhum botão de reset deve ser exposto antes dessas definições.

## Decisões ainda abertas

- No completo, manter o elenco ou encerrar os cadastros antigos?
- Preservar o ciclo esportivo anterior em arquivo ou apagar os registros esportivos já resolvidos?
- Manter nome, aparência e regras ou oferecer uma redefinição opcional desses campos?

Recomendação inicial: parcial por área; no completo, começar um ciclo esportivo novo mantendo administração, configurações e financeiro. Elenco e permanência do histórico anterior devem ser escolhas explícitas.

## Decisão e implementação posterior em 02/11/2026

O usuário definiu apenas o reset completo: limpar todos os dados de uso dos módulos, inclusive jogadores e financeiro do projeto, preservando administração e financeiro entre admin e Core. Pendências financeiras geram avisos, não bloqueio no reset confirmado. Backup protegido por responsável e restauração foram implementados e publicados; veja `futebol-backup-reset-restauracao.md`. Não há reset parcial.
