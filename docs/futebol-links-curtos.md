# Links curtos da lista de presença

Estado: publicado em 03/11/2026, junto com o banco lateral no celular.

A lista copiada para WhatsApp usa dois endereços por jogador ativo: `/p/<codigo>` para confirmar presença e `/a/<codigo>` para solicitar acesso. O WhatsApp continua exibindo o endereço; texto copiado não permite esconder a URL atrás de “clique aqui”.

Os atalhos encaminham às mesmas páginas existentes. Não autenticam, não confirmam presença e não aprovam acesso. Login, identidade, situação do jogador, prazo e revogação após reset continuam sendo validados pelo destino. Links longos já enviados continuam válidos conforme as regras existentes.

O serviço compartilhado fica em `app/services/projects/system/project_navigation_links.php`, distribuído pelo instalador do Sistema às bases e projetos. O endpoint raiz `web/project-link.php` aceita somente os dois destinos previstos. A regra da `.htaccess` deve ser incorporada preservando as demais regras do servidor.

Os códigos são estáveis para o mesmo token e não expõem nome ou senha. Os registros ficam fora do acesso público em `storage/private/project_links`, sem nova tabela ou migração. Na publicação, criar esse diretório com proprietário do PHP (www-data, UID 33 no contêiner atual), modo 0700; os registros usam 0600. Preservar o diretório entre publicações e incluí-lo no backup completo do servidor. O backup de dados dos módulos não inclui esse cache; se os registros não existirem após uma restauração, gerar e compartilhar uma nova lista.

Validação: teste integrado PHP de presença e solicitação de acesso; códigos estáveis e individuais; destinos restritos; código desconhecido e método inválido; identidade incorreta; revogação após reset; teste visual de cópia em 320, 360, 390 e 1280 px; sincronização do Sistema; rota real no Apache HTTPS; escrita como www-data. Nenhuma alteração no pagamento ou nas contas dos jogadores.

Publicação: `/opt/private-core-update/short-links-mobile-20261103-YXyP6P`. Backup do código e banco antes da ativação; 22 arquivos verificados no host e Docker. Testes reais de lista, destinos HTTPS, solicitação, revisão, confirmação rápida e escalação aprovados. Dados de negócio do Core e projeto, configurações privadas e metadados preservados. Apenas o Sabiá FC existe no servidor entre os projetos locais deste pacote; as bases receberam o helper compartilhado.
