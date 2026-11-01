# Afiliados — piloto pessoal, etapa 3

Módulo principal independente de Blog e Landing Pages, versão `draft`, instalado inicialmente somente no projeto pessoal local. Nenhuma alteração na carteira/planos ou nos dados de outros projetos.

Responsável pelas tabelas `affiliate_offers`, `affiliate_commissions`, `affiliate_costs` e `affiliate_audit`, todas no banco do projeto. Não guarda credenciais de programas e não consulta saldo real de parceiro ou banco.

## Operação

- Ofertas: programa, link HTTP/HTTPS, moeda, condições, link/data de conferência dos termos, status ativa/pausada/arquivada.
- Comissões: referência do parceiro única por oferta e sensível a maiúsculas, data de origem, valor, moeda da oferta, campanha e observações. Estados exclusivos: pendente, aprovada, recebida ou estornada. Recebida exige data; estornada exige data de estorno. Estorno é integral nesta versão.
- Custos: descrição, data do gasto, valor, moeda, oferta opcional e campanha. Anular retira o custo do resumo sem eliminar o registro.
- Correções exigem motivo e revisão atual. O histórico grava antes/depois e responsável na mesma transação da alteração. Não há exclusão nem edição de histórico pela interface.
- Chave de criação impede repetição do mesmo formulário. Reenvio com os mesmos dados retorna o registro já criado; alteração de dados com chave reutilizada é recusada. Referência duplicada da comissão também é recusada.
- A moeda da oferta não pode mudar depois que houver comissões. Para outra moeda, cadastrar outra oferta. Custos podem usar moeda diferente, permanecendo em resumo separado.

Valores positivos são validados como texto com até 10 dígitos inteiros e duas casas decimais, gravados em `DECIMAL(12,2)` e somados em SQL decimal. Não há arredondamento silencioso, conversão cambial ou soma por ponto flutuante. Moedas iniciais: USD, BRL, EUR e GBP.

O resumo apresenta a posição atual das comissões pela data de origem e dos custos pela data do gasto. Resultado parcial = aprovadas + recebidas − custos ativos. Pendentes e estornadas ficam fora; estornadas aparecem em coluna própria e não são subtraídas duas vezes. Este indicador não é um fluxo de caixa por data de recebimento. Alterar status modifica a posição atual do período de origem; histórico preserva o estado anterior. Não existe garantia de aprovação/pagamento pelo parceiro: os dados são registros manuais do proprietário.

## Instalação e limites

```powershell
docker exec app_php php /var/www/html/app/console/install_personal_affiliates.php --owner-id=5 --apply
```

O ID 5 é do administrador confirmado no Docker. A CLI reutiliza os guardas do piloto e não funciona em produção. Reinstalação preserva dados; a base publicada não recebe o módulo.

Administração: `/admin/afiliados/`. Exige administrador ativo, sem troca de senha pendente e sessão vinculada ao projeto. O handler de login segue o mesmo contrato introduzido no Blog. Alterações exigem POST e CSRF. O módulo não tem rota pública nem redirecionador de links nesta etapa.

Métricas de cliques/visitas, associação ao funil, importação/API/postback e automação permanecem nas etapas seguintes. A referência de campanha é um texto interno, não uma nova cópia do Content Studio.
