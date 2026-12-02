# Auditor do Core

Primeiro perfil executável da Central: análise manual de credenciais e isolamento.
O diagnóstico local é determinístico e não usa IA. O parecer opcional da OpenAI
interpreta apenas os indicadores produzidos por esse diagnóstico.

## Preparação

1. Execute `php app/console/migrate_core.php` para conferir o plano e
   `php app/console/migrate_core.php --apply` para aplicá-lo.
2. Cadastre o Auditor pela Central ou execute
   `php app/console/core_auditor.php --apply --actor=ID`, com um SUPER_ADMIN ativo.
   O comando é idempotente e não habilita execução automaticamente.
3. Para gerar o primeiro relatório local pelo terminal, acrescente `--local-report`.
   Esse modo libera as auditorias para a execução solicitada e restaura a pausa geral
   se ela estava ativa. Também não faz chamadas externas.
4. No painel, abra **Sistema → Central de Agentes → Auditor do Core**.
   Use **Liberar auditorias manuais** e **Gerar diagnóstico local**.

## Conectar à OpenAI

Defina `CORE_AGENTS_OPENAI_API_KEY` no ambiente do processo PHP/Apache do servidor.
Use uma chave de um projeto dedicado na OpenAI e configure limites/alertas de uso
nesse projeto. Não coloque a chave no cadastro, banco, código ou chat.

Em Docker, injete essa variável no serviço `app` por sua configuração privada de
deploy, preservando os demais volumes e portas, e recrie o serviço conforme o fluxo
de deploy existente. Arquivos `.env` não são carregados automaticamente pelo PHP;
a variável precisa estar disponível em `getenv()` no processo que atende o painel.
A chave também deve estar presente no ambiente do PHP CLI se este for utilizado
para futuros comandos com IA. O comando de preparação acima usa somente modo local.

O painel informa apenas se existe uma chave configurada; isso não comprova conexão,
saldo ou autorização do modelo. A primeira conexão real ocorre quando um SUPER_ADMIN
aciona **Analisar com OpenAI**. Nenhuma chamada paga integra os testes automatizados.

O cliente utiliza a Responses API, `gpt-6.1-terra`, raciocínio `none`, até 2.500 tokens
de saída e entrada limitada a 16.000 bytes de indicadores. Não há seleção de URL,
modelo arbitrário, ferramentas remotas, navegação, shell ou SQL a partir da IA.
`store=false` desabilita armazenamento de estado da resposta; não significa ausência
de toda retenção operacional pelo provedor. Consulte sua política de dados.

## Acesso e limites

- SUPER_ADMIN ativo cadastra, libera, inicia, pausa e cancela. ADMIN apenas consulta.
- Apenas o perfil interno `core_auditor_v1` executa. Um cadastro comum não ganha
  capacidade por receber o mesmo nome, provedor ou descrição.
- A Central começa pausada. Cada execução exige uma ação manual e CSRF.
- Uma execução ativa por Central, até 60 segundos e 20 inícios por dia em UTC.
  Os limites menores cadastrados no perfil também são respeitados. A seleção do
  provedor/modelo e um orçamento mínimo de US$ 0,05 são exigidos no modo OpenAI.
- Cada análise externa reserva conservadoramente US$ 0,05 no histórico, inclusive
  quando falha ou é cancelada. `cost_cents` representa essa reserva, não faturamento
  medido. O diagnóstico local registra zero. Confira o custo real na OpenAI.
  As taxas usadas na estimativa devem ser revistas quando o provedor mudar preços.
- Sem repetição automática de chamadas, agenda, execução em lote ou tarefas livres.
- Pausa, cancelamento, mudança de revisão do perfil e revogação do solicitante são
  verificados antes/depois da chamada e durante a transferência. Cancelar localmente
  não garante interrupção do processamento/cobrança no provedor.
- Uma execução abandonada por falha do processo é encerrada como falha na próxima
  admissão após 90 segundos. Não existe worker obrigatório nesta primeira versão.

## Dados e isolamento

O coletor lê apenas caminhos fixos do Core, não segue links simbólicos, limita o
tamanho dos arquivos e produz observações com textos fixos, caminhos e linhas.
Não aceita caminhos, consultas, instruções ou comandos informados pelo modelo.
Não lê arquivos `env`, bases, instâncias, dados pessoais ou corpos de logs.
Compara em memória a identidade de banco já carregada pela aplicação e exporta
somente a conclusão dessa comparação, sem usuário, host, senha ou nome de banco.

O executor escreve exclusivamente o estado e histórico da própria Central e consulta
as identidades necessárias à autorização. Não altera arquivos, dados comerciais,
GRANTs ou bancos de projetos. A autorização é verificada pelo Core; o texto da IA é
escapado na interface e nunca despachado como código ou ferramenta.

O processo PHP ainda compartilha a identidade e privilégios do Core. Esta versão
reduz a superfície com operações fixas; não cria isolamento de sistema operacional
ou um usuário MySQL exclusivo para o executor. Antes de ampliar ferramentas, adote
worker separado, credenciais específicas e capacidades com escopo no servidor.

Achados são indicadores limitados, não uma auditoria completa. Ausência de um padrão
conhecido exige revisão manual; não comprova que um risco foi corrigido. Os relatórios
separam as observações estáticas do parecer de IA, que requer validação humana.

## Validação

`php app/tests/core_foundation.php` usa banco descartável e transporte OpenAI simulado:
permissões, idempotência, pausa, cancelamento, revogação, reserva, filtragem de evidências,
links simbólicos e renderização segura do parecer. Não utiliza chave real.

Referências: [Responses API](https://developers.openai.com/api/reference/resources/responses/methods/create),
[modelo e preços](https://developers.openai.com/api/docs/models/gpt-6.1-terra).

O levantamento manual posterior de privilégios e acessos entre Core e projetos está
registrado em [Revisão local de credenciais e isolamento](core-access-local.md).
Esse levantamento não amplia as ferramentas ou permissões do Auditor.
