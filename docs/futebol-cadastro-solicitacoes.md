# Cadastro público e convites de jogadores

Jogadores 0.5.0, implementação local em 27/10/2026.

## Formulário

O endereço `cadastro-jogador.php` recebe solicitações, sem criar imediatamente uma conta, participante ou jogador ativo. O formulário público contém nome completo, apelido opcional, WhatsApp com DDD, usuário e senha, com botão para mostrar e conferir a senha. Nascimento, posição preferencial e pé dominante não são solicitados. O perfil do jogador será analisado em etapa posterior. A preferência usa nomes esportivos, sem GO1/GO2 ou escolha de vaga. A posição principal e a camisa são definidas na aprovação pelo administrador. O novo jogador entra disponível; titulares e banco são definidos somente em Meu Time. A foto pode ser adicionada depois em Meu Perfil.

O mínimo da senha é de seis caracteres, com confirmação. O formulário preserva os campos não secretos quando há erro; senhas não são reapresentadas ou guardadas na sessão. O nascimento não aceita datas inválidas ou futuras; contato, usuário, posição e pé dominante são validados no servidor. O envio exige CSRF e chave de submissão da sessão. Reenvios não criam solicitações duplicadas.

## Conferência administrativa

Jogadores oferece o botão **Solicitações**, com contagem de pendentes. A conferência permite:

- Vincular o acesso a um jogador ativo e sem conta, após confirmação explícita da identidade. Nome, contato, posição, camisa e histórico esportivo existentes permanecem preservados.
- Criar um novo jogador, com posição principal e camisa disponível escolhidas pelo administrador, sem atribuir titular ou reserva. Se houver o mesmo nome ou WhatsApp no elenco, o servidor exige confirmação de que são pessoas diferentes ou a utilização do vínculo existente.
- Recusar com motivo registrado.

Apenas ADMIN ativo em plano que permita acesso de jogador pode conferir. A aprovação cria conta PLAYER, participante e vínculo em transação. Plano, identidade, usuário, situação do jogador, limite ativo e camisa são revalidados. As aprovações são serializadas com o mesmo bloqueio dos perfis de jogadores; reenvios de uma aprovação concluída não criam outra conta. Não são substituídas contas já existentes ou credenciais de outro usuário.

A solicitação armazena somente o hash da senha enquanto está pendente. Após aprovar ou recusar, esse hash é removido da solicitação. Na aprovação, a conta recebe o hash e o jogador pode acessar a área atual com o usuário e a senha escolhidos. Nada é enviado automaticamente por WhatsApp ou e-mail.

## Convites

O administrador pode gerar um convite para um jogador ativo sem acesso. O link dura sete dias, é de uso único e fica vinculado ao jogador no servidor. Gerar outro invalida o convite anterior ainda não usado. O banco guarda somente o hash do token; o link é mostrado ao administrador para copiar e compartilhar.

O convite permite enviar a solicitação mesmo com o cadastro público geral fechado. Ele não pula a conferência e não autoriza vincular outro jogador. O vínculo existente não consome uma nova vaga do elenco. Convites expirados, usados ou revogados são recusados. Convites e solicitações continuam indisponíveis no Grátis.

## Compatibilidade e instalação

Nenhuma conta anterior é convertida em solicitação ou bloqueada por esta atualização. Não há reserva de camisa, escalação ou cobrança durante o cadastro público. Aprovar uma solicitação também não coloca o jogador automaticamente em uma formação de Meu Time.

Novas instalações recebem as duas tabelas no schema do módulo. `database/registration.sql` é a migração aditiva para instalações existentes e é distribuída com o módulo, inclusive na sincronização que preserva o schema antigo da base. A tela administrativa prepara somente essas tabelas quando necessário. A instalação local foi preparada e os digests dos usuários, jogadores, participantes, elenco e partidas anteriores permaneceram iguais.

Catálogo, módulo instalado na base Futebol, rotas da base e projeto local foram atualizados. Sem publicação em produção e sem envio de solicitações fictícias no projeto real.

## Validação

- `player_registration_test.php`: solicitação sem ativação, campos inválidos, CSRF/nonce, preservação de campos sem senha, reenvios, identidade, aprovações, entrada no portal, limite/camisa, concorrência, vínculo sem duplicação, convite substituído/expirado/usado, recusa e descarte de hash, plano/papel/conta bloqueada e rollback após inserção de conta e pessoa.
- `player_registration_ui.cjs`: formulário, convite, recibo, conferência e cópia de link em 1280/768/390/360, com estilos reais, campos corretos e sem rolagem horizontal.
- `player_cards_test.php`: perfis e cadastro administrativo preservados.
- O formulário real em `https://localhost:8443/projects/sabia-fc/web/cadastro-jogador.php` foi aberto sem envio, em computador e celular, com resposta 200, confirmação de senha e sem campo de camisa.

## Pendência separada da auditoria geral

`football_modules_test.php` ainda para em `bases/futebol/web/admin/classificacao/training_fields.php`, ausente nessa cópia de rotas da base. A comparação geral encontrou 51 divergências de rotas em outros módulos; o módulo Jogadores desta entrega está alinhado. A cópia instalada no projeto local possui o helper de classificação. As demais divergências não foram sobrescritas em massa durante este ajuste do cadastro e devem ser tratadas numa sincronização revisada da base Futebol.
