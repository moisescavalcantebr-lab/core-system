# Participantes — identificação e lista

Versão 0.2.1. A apresentação adota o nome definido na base, como Funcionários, mantendo o cadastro e as permissões existentes.

- Lista com nome, matrícula, contato, situação, acesso e ações.
- Busca por nome, apelido, matrícula ou e-mail; filtro de situação e paginação de 25 registros.
- Matrícula opcional no cadastro e na edição administrativa: até 40 caracteres, com zeros à esquerda preservados e unicidade por projeto. Não substitui usuário, senha ou vínculo de acesso.
- Matrícula guardada em `participant_identifiers`, incluída no contrato de backup/reset do módulo. A alteração de matrícula participa da mesma transação do cadastro e da conta vinculada.
- Ao atualizar instâncias antigas, criar a tabela nova antes de publicar as novas rotas; a atualização local foi limitada à base Piloto e aos seus projetos de teste. Outras bases conservam sua versão instalada.
- Configurações de acesso opcional/obrigatório e nomes personalizados devem ser preservadas na atualização do manifesto e do schema instalado.

Validação: `scripts/tests/participant_access_test.php` e `scripts/tests/almoxarifado_test.php`, com recursos descartáveis.
