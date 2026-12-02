# Regras da competição no celular

Publicado em 02/11/2026. Até 640px, cada regra ocupa um cartão com ordem, status, título, descrição em largura completa e ações Editar/Excluir acessíveis. Textos longos e quebras de linha são preservados; os botões têm altura mínima de 44px. Acima de 640px, mantém a tabela. CSS restrito à página.

Distribuído no módulo original, pacote e página da base Futebol, pacote e página do Sabiá FC (cinco arquivos). Consultas, autorização, CSRF e exclusão permanecem iguais. Nenhuma migração de banco.

Validação: PHP sem erro de sintaxe; prévia real com tema da aplicação em 320, 360, 390, 640, 768 e 1280px, duas regras, descrição longa e palavra sem espaços, sem overflow. Tela publicada renderizada para o responsável com sessão temporária; checksum das regras preservado; acesso anônimo exige login. Backups do código e hashes conferidos.

Release: `/opt/private-core-update/rules-mobile-20261102-8GGFys`.

Teste visual: `scripts/tests/competition_rules_mobile_ui.cjs`.
