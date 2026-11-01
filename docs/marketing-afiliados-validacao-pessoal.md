# Validação pessoal local — 29/10/2026

Escopo confirmado pelo proprietário: **manter somente prévias locais por enquanto**. A entrega local inclui Blog, Landing Pages, Afiliados, Funil e Relacionamento. Não inclui envio real, contratação de provedor, publicação em servidor ou abertura para clientes.

## Resultado técnico

Seis suítes aprovadas no Docker local:

- project_local_tokens_test.php: primeiro acesso nas quatro bases, expiração, uso único e isolamento.
- landing_page_banners_test.php: compatibilidade legada, campos ocultos/opcionais, destinos e captura.
- project_blog_test.php: edição/publicação, uploads privados, CSRF, contexto de projeto e atualização.
- project_affiliates_test.php: valores exatos, moedas, estados financeiros, histórico e rollback.
- project_funnel_test.php: artigo → landing → clique/cadastro, atribuição, reenvios e destinos fixos.
- project_relationship_test.php: consentimento separado, confirmação, descadastro, bloqueio, gerações, expiração, fila/prévias, rollback integrado, captura sem Funil, atualização e retenção.

Os testes criam projetos descartáveis e não usam a senha do proprietário. O teste de relacionamento copiou todas as tabelas de uma fixture para outro banco descartável e conferiu as quantidades restauradas; isso não é backup do piloto nem prova de restauração de uploads, domínio ou credenciais de produção. Aceite pelo provedor e timeout foram simulados por classes falsas sem rede. Nenhum e-mail foi enviado.

No navegador, formulário, painel e confirmação foram conferidos. A inscrição fictícia foi solicitada, sua confirmação foi aberta pela prévia administrativa e confirmada explicitamente pelo botão. Abrir a URL não confirmou automaticamente. Em 390 × 844, inscrição e painel não apresentaram rolagem horizontal da página. Tabelas têm rolagem interna. Evidências em output/relationship-qa, somente com dados de teste. A largura foi conferida pelo DOM; a captura painel-mobile.jpg corresponde efetivamente ao viewport móvel.

No piloto: 23 tabelas verificadas com CHECK TABLE QUICK; 13 fontes e 26 cópias conferidas por SHA-256. Relatório local em _deploy/relationship-recovery-check.json. A base publicada bases/marketing não foi alterada. Isso não certifica o disco nem comprova ausência de todas as falhas possíveis.

## Uso pelo proprietário

1. Entre no administrador do projeto com sua senha e abra **Relacionamento**. Se houver sessão antiga de outro projeto, use Sair e entre novamente no projeto correto.
2. Em Inscrições, confira a autorização e escolha Ativo em modo de prévia. O piloto foi instalado pausado.
3. Edite os textos da sequência e habilite as mensagens que deseja testar. Horas são contadas a partir da confirmação. Para testar imediatamente, use zero nas mensagens de teste antes da confirmação. Textos mudados depois não alteram mensagens já preparadas.
4. Abra Inscrição ou uma landing publicada com e-mail visível. Marque a autorização conscientemente. Um cadastro sem a marcação continua sendo apenas um lead.
5. Volte ao administrador e pressione Gerar prévias locais. Abra a confirmação na prévia e pressione Confirmar inscrição. Apenas depois são preparadas as mensagens da sequência habilitada.
6. Gere as prévias já vencidas e confira nome, texto e link. Abra o descadastro e confirme: mensagens pendentes/prévias são canceladas.
7. Ajuste artigos, ofertas e condições reais e use o funil para acompanhar seu teste pessoal. Visita, clique, lead e comissão continuam medidas distintas. Receita permanece manual e separada por moeda.

No modo atual a mensagem de confirmação não chega na caixa de e-mail. O acesso pela prévia administrativa é o mecanismo de teste local. Não há agendamento de envios, execução em segundo plano ou automação externa.

## Atualização e retomada após interrupção

Instalação: docker exec app_php php /var/www/html/app/console/install_personal_relationship.php --owner-id=5 --apply

Integridade: docker exec app_php php /var/www/html/scripts/tests/relationship_recovery_check.php --owner-id=5

Os instaladores verificam o arquivo temporário por SHA-256 antes de substituir cada cópia. A instalação completa não é uma transação única; depois de queda de energia, reexecutar o instalador e conferir o relatório. Guardar backup independente e testar a restauração antes de qualquer migração em servidor.

A manutenção simula por padrão: docker exec app_php php /var/www/html/app/console/maintain_personal_relationship.php --owner-id=5

--apply remove somente recibos de captura/inscrição vencidos há mais de dois dias. Não remove leads, inscritos, provas de consentimento, descadastros, mensagens ou registros financeiros. A simulação do piloto encontrou zero recibos nessa condição. Não foi aplicada limpeza nem agendada tarefa no piloto.

## Limites e próxima decisão

O desenvolvimento e a validação técnica do escopo local estão concluídos. Uso pessoal continuado, conteúdo/oferta real e experiência de campanha ainda precisam ocorrer; não há resultado comercial comprovado. Envio externo ficou expressamente adiado pelo proprietário.

Antes de ativar envio futuro: selecionar provedor compatível, conectar conta de teste, autenticar remetente/domínio, integrar e homologar aceite, descadastro, reclamação/bounce e recuperação de falhas. Não reprocessar automaticamente uma tentativa com resultado incerto. Antes de publicar para clientes, cumprir os critérios da análise de clientes.
