# Usuários, papéis, permissões e auditoria

## Inicialização do controle de acesso

A migration `2026_12_20_110000_bootstrap_access_control_catalog` cria os papéis `Super Admin`, `admin` e `user`, registra o catálogo completo de permissões dos módulos e concede esse catálogo ao papel `admin`. Assim, o primeiro cadastro de negócio funciona após a aplicação das migrations, sem depender de uma execução manual prévia de `db:seed`.

O seeder continua disponível para inicializar os dados de desenvolvimento e reaplicar as permissões conhecidas. Ele não cria uma conta de usuário padrão.

## Cadastro e verificação de e-mail

O cadastro público valida nome, e-mail exclusivo e senha. A conta é autenticada após o cadastro, mas o usuário é direcionado para a tela de verificação de e-mail. Dashboard, módulos de negócio e área administrativa exigem autenticação e verificação de e-mail. As rotas gerais de perfil exigem autenticação; os recursos de integração dentro do perfil, como a vinculação do Telegram, também aplicam o middleware de verificação.

A aplicação também oferece:

- Envio e reenvio do link de verificação.
- Recuperação e redefinição de senha.
- Verificação do novo endereço quando o usuário altera o e-mail no perfil.

A mensagem de recuperação não revela se o endereço está cadastrado. A redefinição bem-sucedida da senha também confirma o endereço de e-mail. Contas antigas foram marcadas como verificadas por migration para preservar o acesso.

Com **MAIL_MAILER=log**, nenhum e-mail é entregue: a mensagem e o link ficam no log da aplicação. A configuração SMTP de produção está documentada em [E-mail com Brevo](email-brevo.md).

## Papéis

O sistema utiliza Spatie Laravel Permission. Os papéis abaixo são criados pela migration de bootstrap e também são mantidos pelo seeder:

| Papel | Uso |
| --- | --- |
| **admin** | Papel do proprietário/administrador do negócio. Recebe as permissões criadas pelos seeders. |
| **user** | Papel padrão das contas seguintes. Não recebe automaticamente as permissões CRUD dos módulos. |
| **Super Admin** | Conta técnica de desenvolvedor, separada dos usuários do negócio. É reservada ao ambiente local/teste e não deve ser atribuída ao proprietário da distribuidora. |

### Primeiro usuário do negócio

No cadastro, o backend verifica se já existe algum usuário que não possua o papel **Super Admin**. Se não existir, a nova conta recebe **admin**; caso já exista um usuário do negócio, a nova conta recebe **user**.

A verificação e a atribuição de papel ocorrem em uma transação com bloqueio do registro do papel admin para impedir que dois cadastros concorrentes recebam privilégios de primeiro administrador.

Contas técnicas Super Admin não consomem a vaga de primeiro proprietário. Portanto, criar uma conta de desenvolvedor no ambiente local não impede que o primeiro usuário real receba admin.

O ID do registro do usuário não concede privilégios. O bypass administrativo exige exclusivamente o papel explícito **Super Admin**.

## Conta técnica de desenvolvedor

O comando **developer:create-user** cria uma conta técnica com papel Super Admin, marcando o e-mail como verificado. Por segurança, o comando falha fora dos ambientes **local** e **testing**.

~~~bash
docker compose exec app php artisan developer:create-user
~~~

O comando solicita e-mail e senha de forma interativa. A senha não deve ser passada na linha de comando nem armazenada no Git.

O papel Super Admin tem um bypass global no Gate da aplicação. É uma ferramenta técnica de desenvolvimento, não uma conta para operação diária da distribuidora. O seletor de papéis da administração não oferece esse papel para atribuição comum.

## Permissões

A migration de bootstrap registra o catálogo de permissões com o guard **web**:

- Administração de usuários e permissões: prefixo **permissions.user**.
- Categorias: prefixo **category.action**.
- Fornecedores: prefixo **supplier.action**.
- Produtos: prefixo **product.action**.
- Estoque: prefixo **stock.action**.
- Movimentações: prefixo **transition.action**.

Nos módulos de negócio, as ações são listagem, criação, edição e exclusão. As Policies verificam as permissões correspondentes no backend; ocultar um botão na interface não substitui a autorização no servidor.

O papel admin recebe as permissões criadas pela migration e pelos seeders. O papel user é criado sem permissões CRUD por padrão e deve receber somente os acessos necessários por meio da administração de permissões. Ao introduzir uma nova ação ou módulo, atualize a migration/seeder, a policy, a interface administrativa e os testes juntos.

## Integração Telegram

A vinculação do chat de alertas exige o papel **admin** ou **Super Admin**. O Super Admin mantém acesso completo à integração, assim como às demais funcionalidades administrativas; usuários comuns continuam sem acesso. A conexão é privada, única e precisa ser confirmada na aplicação após o bot identificar o chat. O fluxo está detalhado em [Alertas Telegram](telegram-low-stock-alerts.md).

## Auditoria e eventos registrados

A auditoria usa Spatie Activitylog e serviços específicos:

- Login bem-sucedido, falha de login e logout são registrados como eventos de autenticação.
- Atividades de modelos que usam o trait compartilhado de auditoria registram eventos de criação, atualização e exclusão.
- Movimentações usam um logger agregado próprio para salvar o snapshot do cabeçalho e dos itens.
- O endereço IP do cliente é anexado às atividades pelo provider da aplicação, usando a rotina de resolução de IP do projeto.

A tela de auditoria permite pesquisar, filtrar, ordenar e abrir detalhes. Para movimentações, a tela exibe os dados do snapshot, inclusive valores anteriores e posteriores em atualizações.

Os logs históricos existentes não são migrados para o novo formato agregado.
