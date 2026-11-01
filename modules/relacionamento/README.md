# Relacionamento pessoal — draft

Módulo do projeto, com Landing Pages e integração opcional a Funil. Banco próprio; inscrição nunca é inferida de lead antigo. Login de administrador vinculado ao projeto. Instalação preserva dados e configuração; captura fica inicialmente pausada e os três textos são rascunhos desativados.

O único adaptador disponível no produto é prévia local. Não há SMTP, Zoho, credenciais ou envio real. Aceite e resultado incerto são estados preparados para futura integração e exercitados com adaptadores falsos em testes. Prévia, aceite pelo provedor e entrega são conceitos distintos; entrega não é medida.

Formulário de 2 horas, confirmação de 48 horas e consentimento com snapshot/versionamento. Confirmação e descadastro exigem ação por POST; abrir link não inscreve ninguém. Token fica no fragmento da URL, é enviado no corpo do formulário e armazenado por hash; o administrador consegue abrir o link na prévia privada. Reinscrição exige nova geração/confirmação; bloqueado não é reativado por formulário. Descadastro antigo também cancela reinscrição posterior, favorecendo a vontade de parar.

Conteúdo das mensagens é congelado ao confirmar, com nome e link de descadastro. Horários em UTC no painel. Prévias só são geradas quando vencidas. Alterações nos textos valem para confirmações futuras. Sem importação de lista ou inclusão forçada.

Resultado ambíguo e tentativa interrompida ficam como incertos, sem reenvio automático. Um futuro adaptador deve usar chave de idempotência, timeouts menores que cinco minutos, autenticação de domínio, webhooks de bounce/reclamação assinados e conciliação com o provedor. Isso ainda não está conectado ou homologado.

Retenção manual: simulação por padrão; aplica apenas a recibos de formulário expirados há mais de dois dias. Contatos, provas de consentimento, descadastros, mensagens e resultados financeiros são preservados. Sem agendamento automático.

Zoho Mail e Zoho Campaigns não devem ser usados neste piloto afiliado, pelas políticas verificadas em 29/10/2026. Selecionar provedor compatível antes de implementar envio externo. Textos, identidade do responsável e privacidade precisam ser revistos pelo proprietário antes de campanha real.
