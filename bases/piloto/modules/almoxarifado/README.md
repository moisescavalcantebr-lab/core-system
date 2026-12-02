# Gestão de EPIs — troca e entrega

Versão 0.2.2, em rascunho. Desenvolvimento e testes locais; não publicar projetos de teste sobre projetos de clientes.

## Catálogo e acesso

O administrador cadastra produtos com foto, descrição, disponibilidade e opções de tamanho/numeração (até 50 por produto). O catálogo administrativo é uma lista com miniatura, nome/identificador, descrição, tamanhos, disponibilidade e Editar. Busca por nome/ID, filtros de tamanho e disponibilidade e paginação de 25 produtos são aplicados no servidor. A edição preserva os filtros ao voltar.

Funcionários veem apenas produtos disponíveis, em cards padronizados com três linhas de descrição, busca, filtro de tamanho e paginação. Cada EPI tem quantidade fixa de 1. Um produto já incluído na lista ou com troca aberta não pode ser solicitado outra vez, mesmo escolhendo outro tamanho. O tamanho registrado não muda quando o catálogo é editado.

Reutiliza contas ativas do projeto. Quando Participantes está instalado (mesmo renomeado Funcionários), exige participante ativo vinculado à conta. Matrícula, quando cadastrada, é preservada como texto no cabeçalho da solicitação. O menu member_menu é apenas navegação: endpoints e serviço validam permissões novamente.

O addon Categorias permanece sem alteração e sem instalação no Almoxarifado.

## Solicitação com itens

1. O funcionário seleciona EPIs e tamanhos no catálogo e adiciona à **Minha lista**.
2. Na lista, cada item recebe foto do EPI usado, motivo em texto ou ambos; ao menos uma dessas informações é obrigatória. Até 10 itens por envio.
3. O envio cria **uma solicitação**, com número, funcionário/matrícula, data e itens vinculados. Nenhum item é registrado se a validação do envio falhar.
4. **Minhas solicitações** e **Solicitações dos funcionários** usam a mesma identificação e situação geral. Busca por número, nome ou matrícula (limitada aos próprios registros para funcionários), filtros em andamento/concluídas e paginação de 25 solicitações.
5. **Ver pedido** apresenta os itens em lista compacta com miniatura ampliável, produto/tamanho, motivo/resposta, situação e última atualização. Cada linha pode ser expandida para consultar o texto completo, histórico e controles de atualização.
6. O administrador escolhe a nova situação em cada item. **Atualizar item** salva apenas aquele item. **Atualizar solicitação** salva todas as mudanças escolhidas; opções em branco permanecem como estão. Uma falha ou conflito desfaz todo esse envio e seu histórico.
7. O funcionário pode cancelar os próprios itens enquanto solicitados ou em análise. Após aprovação, a condução é do administrador.
8. Entregas exigem foto por item e confirmação da devolução do antigo, ou justificativa quando não devolvido. A atualização geral não dispensa essas verificações.

Etapas por item: solicitado → em análise/aprovado → em preparação → pronto para retirada → entregue. Recusa exige justificativa e somente é permitida nas etapas previstas. Itens entregues, recusados ou cancelados não podem ser alterados pela ação geral. Histórico e comprovantes continuam disponíveis pelo ID individual, inclusive em links antigos.

A situação geral é derivada dos itens, sem sobrescrevê-los. Há estados parcialmente pronta e entrega parcial. O resumo informa quantos estão prontos, entregues, recusados ou cancelados; um item pronto não marca todos os demais como prontos. Pedidos com término misto aparecem como Concluída, com os resultados individuais visíveis.

## Atualização de versões e dados existentes

O schema acrescenta epi_orders e epi_order_items sem alterar os registros, fotos, tamanhos e histórico existentes. Cada registro anterior sem vínculo recebe uma solicitação individual, preservando seus IDs. Não se deduzem agrupamentos históricos por nome ou proximidade de horário. A reaplicação do schema é idempotente.

Instalação e atualização de schema devem usar a rotina administrativa de instalação/sincronização de módulos. Não há migração automática na navegação HTTP. As duas novas tabelas estão declaradas no manifesto e integram backup, reset e restauração, incluindo o remapeamento do usuário proprietário. Backups de versões antigas exigem alinhamento de versões e estrutura antes da restauração, conforme validação do Sistema.

## Fotos, lista temporária e comunicação

JPEG, PNG ou WebP, até 5 MB e 16 megapixels, sujeitos também aos limites reais do PHP exibidos na tela. As fotos são decodificadas, redimensionadas até 1600 pixels e regravadas em JPEG, removendo metadados. Arquivos inválidos são rejeitados. Na solicitação, se uma foto falhar mas existir motivo em texto, o item pode seguir com aviso explícito de que a imagem não foi incluída; isso não se aplica à foto obrigatória de entrega.

Fotos ficam no banco do projeto, disponíveis somente por rota autenticada ao administrador e ao funcionário proprietário. A foto é um registro administrativo e não comprova confirmação independente do funcionário. Não é necessário fotografar pessoas.

Minha lista é temporária, separada por projeto e funcionário na sessão. Guarda IDs, tamanhos e motivos; não guarda arquivos nem reserva materiais. Ao expirar a sessão, a lista se perde. Se houver erro de envio, selecione as fotos novamente. Atualizações aparecem ao recarregar a página; não há envio de e-mail, WhatsApp ou comunicação externa.

O backup criptografado inclui as fotos. O limite global atual do pacote é 16 MB; o acúmulo de imagens deve ser considerado antes de ampliar o uso. Reset remove as solicitações, itens, fotos e histórico operacional e recria o produto inicial, dentro do fluxo existente de confirmação do Sistema.

## Dashboard

Painel administrativo fornecido pelo próprio módulo, sem alterar a matriz: itens aguardando análise, em atendimento, prontos para retirada e entregues no mês. Cada indicador conta **itens de EPI**, com mês em America/Sao_Paulo e limites convertidos para UTC. Os totais abrangem todos os registros, sem limite de listagem. Até cinco pendências mais antigas dão acesso à solicitação correspondente.

## Verificação

php scripts/tests/almoxarifado_test.php cria bancos e projeto descartáveis. Exercita paginação, busca/filtros, agrupamento por envio, compatibilidade de legados, isolamento entre funcionários, CSRF, atualização individual/global, conflitos, entregas parciais, multipart com fotos por item, indicadores, backup/reset/restauração e remapeamento de proprietário. Nenhuma dependência externa é necessária.

Identidade: a base utiliza o nome de exibição Almoxarifado; o módulo é Gestão de EPIs, com EPIs no menu administrativo e Meus EPIs no menu do funcionário. O identificador técnico do módulo e suas rotas permanecem almoxarifado. A base mantém o identificador piloto para preservar vínculos existentes; isso não impede novos projetos ou clones com nomes próprios.
