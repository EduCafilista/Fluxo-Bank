# Fluxo Bank

Backend Laravel com API REST, PostgreSQL 16 e interface web em Blade e Tailwind CSS. O projeto executa as operações bancárias em um ambiente acadêmico de simulação.

## Executar com Docker

Na pasta `backend`:

```sh
docker compose up --build -d
docker compose exec api php artisan fluxo:verificar
```

Abra [http://localhost:8000](http://localhost:8000). O Compose instala as dependências, compila os ativos, executa as migrations, carrega o catálogo e os dados de demonstração, e inicia o agendador.

| Perfil de demonstração | E-mail | Senha |
| --- | --- | --- |
| Administrador | `admin@fluxo.test` | `senha123` |
| Cliente | `ana@fluxo.test` | `senha123` |
| Cliente | `bruno@fluxo.test` | `senha123` |

O administrador encontra **Solicitações e chamados**, **Usuários** e **Contas e KYC** no menu. O cadastro público em `/acesso/cadastro` cria o cliente e a conta na mesma transação, com abertura `EM_ANALISE` e situação operacional `PENDENTE`. Novos cadastros sempre aguardam uma decisão, mesmo se uma instalação antiga mantiver `FLUXO_KYC_AUTOMATICO=true`.

Em **Solicitações e chamados**, o filtro **Abertura de conta** reúne os novos cadastros e seu histórico. ADMIN e ATENDENTE podem analisar o cadastro e registrar a decisão. O titular acompanha o resultado pelo e-mail cadastrado. A aprovação informa o link de acesso, preservando um eventual bloqueio por fraude. A recusa informa o motivo e mantém o acesso à conta bloqueado. A web e a API liberam a autenticação do cliente após a aprovação da abertura. O servidor tenta enviar a notificação após confirmar a transação. Repetir a mesma decisão não duplica a notificação. Configure o [provedor de e-mail](#verificação-em-duas-etapas-por-e-mail) para entregar essas mensagens.

## Central de solicitações e chamados

A rota administrativa `/administracao/solicitacoes` reúne aberturas de conta, suporte e alterações solicitadas pelos titulares, com filtros por tipo e situação. O endereço antigo `/administracao/chamados` redireciona para essa central. As aberturas antigas continuam vinculadas a `contas`; não são duplicadas em chamados.

O cliente encontra seus protocolos, os valores enviados, as respostas e o resultado em **Solicitações e suporte** (`/suporte`). O perfil e as telas de limites encaminham as mudanças que dependem de aprovação para a mesma fila.

| Operação do titular | Tratamento |
| --- | --- |
| Nome e e-mail de pessoa física; razão social, representante legal e e-mail de pessoa jurídica | Solicitação de alteração cadastral. Exige a senha atual no envio; aplica apenas os campos permitidos após aprovação ADMIN. |
| Aumento de qualquer limite Pix ou do cartão | Solicitação com os valores atuais e propostos. Se o formulário mistura aumentos e reduções, o conjunto aguarda decisão. Os tetos da instituição continuam obrigatórios. |
| Redução de limites Pix ou do cartão | Aplicação imediata para proteção do titular. Uma mudança posterior nos mesmos valores impede a aprovação de um pedido antigo incompatível. |
| Desbloqueio ou encerramento de conta | Solicitação para ADMIN. A aprovação revalida as condições da conta; o encerramento exige saldo zero e ausência de agendamentos pendentes. |
| Suporte | ADMIN ou ATENDENTE responde e conclui o chamado. Uma resposta de suporte não substitui a aprovação ou recusa de uma alteração. |
| Bloqueio preventivo, senha e 2FA | Mantêm seus próprios controles de segurança e não aguardam a fila administrativa. |

Os pedidos registram protocolo, valores no envio, valores solicitados, responsável, data e histórico. A recusa exige um motivo e preserva os dados vigentes. Cada titular pode ter uma pendência por tipo e cartão: reenviar os mesmos dados retorna o mesmo protocolo; uma solicitação diferente deve aguardar a decisão anterior. A aprovação usa transação e locks, confere se os dados relevantes ainda correspondem ao envio e aplica a alteração junto da decisão. Pedidos concluídos não podem receber uma decisão oposta. A mudança de e-mail revoga os acessos anteriores do titular, que entra novamente com o e-mail aprovado.

Os dados estruturados e o histórico dos pedidos ficam cifrados no banco. A auditoria por tabela e a trilha central continuam registrando as operações com proteção dos dados pessoais. Os endpoints de cliente da API seguem o mesmo fluxo da Web e retornam HTTP 202 quando uma operação cria uma solicitação pendente.

O botão **Modo escuro** fica no topo das telas de acesso, do cliente e da administração. Na primeira visita, segue a preferência do sistema. A escolha manual fica salva no navegador e acompanha a navegação; comprovantes impressos e PDFs mantêm a apresentação clara.

## Executar sem Docker

Use PHP 8.4 com PDO PostgreSQL, DOM e mbstring, Composer 2, Node.js 22 e PostgreSQL 16. Crie o banco e configure a conexão no `.env`.

```sh
cp .env.example .env
composer install
npm ci
npm run build
php artisan key:generate
php artisan migrate
php artisan db:seed
php artisan serve
```

Execute `php artisan schedule:work` em outro terminal para processar os agendamentos. Em servidor com cron, use `php artisan schedule:run` a cada minuto. Use `php artisan db:seed --class=DemoSeeder` somente em uma instalação de demonstração: o seeder aprova explicitamente suas contas de exemplo, sem mudar a regra dos cadastros públicos. Preserve a `APP_KEY` ao atualizar uma instalação já existente.

### Verificação em duas etapas por e-mail

Configure o provedor em **Render → fluxo-api → Environment**. Para usar a Brevo por SMTP no Render gratuito, confirme o remetente na Brevo e use estas variáveis.

| Variável | Valor |
| --- | --- |
| `FLUXO_EMAIL_PROVIDER` | `laravel` |
| `FLUXO_2FA_EMAIL_ENTREGA` | `true` |
| `MAIL_MAILER` | `smtp` |
| `MAIL_SCHEME` | `smtp` |
| `MAIL_HOST` | `smtp-relay.brevo.com` |
| `MAIL_PORT` | `2525` |
| `MAIL_USERNAME` | SMTP Login exibido na Brevo |
| `MAIL_PASSWORD` | Chave SMTP da Brevo |
| `MAIL_FROM_ADDRESS` | Endereço confirmado como remetente na Brevo |

Se o serviço usa Resend, configure `FLUXO_EMAIL_PROVIDER=resend`, `RESEND_API_KEY` e um remetente com domínio verificado. O Blueprint preserva o provedor escolhido no serviço.

Na Web, abra **Meu perfil → Verificação em duas etapas**. No Android, abra **Perfil → Segurança e limites**. Confirme a senha atual, informe o código de ativação e entre novamente. O login envia outro código de seis dígitos ao e-mail do cadastro e libera o acesso após a confirmação. O código vale três minutos por padrão. **Reenviar código por e-mail** substitui o código daquela tentativa de login quando o provedor aceita o novo envio.

Para atualizar uma instalação existente, preserve o banco e o `.env`. Execute `php artisan migrate` e `npm run build`. A migration do catálogo preenche os planos e itens padrão que estiverem ausentes. O painel de compras simuladas aparece quando `FLUXO_SIMULACOES_FINANCEIRAS=true`, já habilitado no Docker Compose local.

A migration `2026_12_02_000001_registrar_decisao_abertura.php` adiciona motivo e responsável às decisões de abertura. A migration `2026_12_03_000001_unificar_solicitacoes_e_chamados.php` amplia `chamados_suporte` com tipo, dados cifrados, histórico e decisão, preserva chamados existentes como suporte e atualiza a proteção da auditoria. Preserve a `APP_KEY` para continuar lendo os dados cifrados. Decisões antigas de abertura são preservadas e podem não ter responsável ou motivo registrados. O Dockerfile do Render executa as migrations no início da aplicação. Instalações sem esse startup devem executar `php artisan migrate --force` antes de atender requisições da nova versão e atualizar os caches de configuração e views. Publicar a branch no GitHub, por si só, não comprova que o serviço hospedado já está usando a versão.

## Administração e API

- Em **Solicitações e chamados → Emissão de cartão**, o ADMIN define o limite e aprova ou recusa o pedido. Cada conta pode ter um físico válido de débito e um de crédito, com um virtual válido por físico. Um pedido pendente ocupa sua posição até a decisão. Nas compras simuladas em débito, aplica-se o limite atual do cartão.
- Em **Meus cartões**, o titular consulta os dados simulados do virtual com a senha atual. O físico exibe o número mascarado. Web e Android exibem as compras de débito do cartão e permitem registrar uma contestação por compra.
- Em **Avisos de viagem**, o titular edita ou cancela avisos ativos e agendados. O histórico conserva avisos vencidos ou cancelados e as mudanças registradas.
- **ADMIN** aprova ou recusa solicitações de alteração de conta, cria, edita, remove e altera perfis. ADMIN também pode desbloquear contas, ajustar limites Pix e encerrar contas com saldo zero e sem agendamentos pendentes. Um administrador pode editar seus dados, com o próprio perfil protegido.
- **ATENDENTE** acompanha contas, decide o KYC, registra bloqueios por fraude, responde chamados e consulta a auditoria.
- **CLIENTE** controla a própria conta. Em Pagamentos pode ler uma imagem com QR Pix ou colar o código de uma cobrança Fluxo, revisar o favorecido e autorizar o pagamento.
- As chaves Pix são simuladas no cadastro local. CPF e CNPJ numérico são validados e comparados com o cadastro. O e-mail precisa ser confirmado pelo 2FA. Chaves de celular ficam indisponíveis para cadastro e recebimento enquanto o envio de códigos por SMS estiver indisponível. Registros anteriores continuam disponíveis para revogação. Registro, unicidade e validações cadastrais na rede Pix dependem de integração com o DICT e os serviços oficiais.
- A exclusão do usuário revoga o acesso, anonimiza o cadastro, descarta as chaves Pix do titular e preserva o histórico contábil. O encerramento de uma conta bancária preserva o cadastro de acesso.
- A especificação HTTP está em [docs/openapi.yaml](docs/openapi.yaml) e é servida em `/api/v1/openapi.yaml`. A emissão dos tokens de acesso e renovação ocorre no login da API após a conclusão do 2FA, quando habilitado.

## Verificação e recuperação

Configure um banco de testes separado conforme `phpunit.xml` e execute `php artisan test`. A [matriz de requisitos](docs/REVISAO-REQUISITOS.md) registra o que foi implementado, as condições de execução e os pontos que exigem validação externa.

Para backup periódico do PostgreSQL, configure a execução semanal no ambiente que hospeda o banco e proteja o acesso ao arquivo. A restauração deve ser feita primeiro em banco separado.

```sh
docker compose exec -T db pg_dump -U fluxouser -Fc fluxodb > fluxo-backup.dump
docker compose exec -T db createdb -U fluxouser fluxo_restore
docker compose exec -T db pg_restore -U fluxouser --no-owner -d fluxo_restore < fluxo-backup.dump
docker compose exec -T db psql -U fluxouser -d fluxo_restore -c 'SELECT count(*) FROM contas'
```
