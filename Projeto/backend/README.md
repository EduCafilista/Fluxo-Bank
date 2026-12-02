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

O administrador encontra **Solicitações**, **Usuários** e **Contas e KYC** no menu. O cadastro público em `/acesso/cadastro` cria o cliente e a conta na mesma transação, com abertura `EM_ANALISE` e situação operacional `PENDENTE`. Novos cadastros sempre aguardam uma decisão, mesmo se uma instalação antiga mantiver `FLUXO_KYC_AUTOMATICO=true`.

Em **Solicitações**, as abas **Pendentes**, **Aprovadas** e **Recusadas** mostram a fila e seu histórico. ADMIN e ATENDENTE podem analisar o cadastro e registrar uma decisão. A aprovação libera a conta, preservando um eventual bloqueio por fraude; a recusa exige motivo, mantém as operações bloqueadas e exibe esse motivo ao titular. As duas decisões registram data e responsável, retiram o pedido da fila pendente e tentam enviar a notificação por e-mail após confirmar a transação. Repetir a mesma decisão não duplica a notificação; uma decisão conflitante é rejeitada. O cliente pode entrar e consultar o resultado mesmo quando a abertura é recusada.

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

Execute `php artisan schedule:work` em outro terminal para processar os agendamentos. Em servidor com cron, use `php artisan schedule:run` a cada minuto. Use `php artisan db:seed --class=DemoSeeder` somente em uma instalação de demonstração: o seeder aprova explicitamente suas contas de exemplo, sem mudar a regra dos cadastros públicos. Preserve a `APP_KEY` ao atualizar uma instalação já existente. Para 2FA por e-mail, configure o transporte SMTP e `FLUXO_2FA_EMAIL_ENTREGA=true`.

Para atualizar uma instalação existente, preserve o banco e o `.env`. Execute `php artisan migrate` e `npm run build`. A migration do catálogo preenche os planos e itens padrão que estiverem ausentes. O painel de compras simuladas aparece quando `FLUXO_SIMULACOES_FINANCEIRAS=true`, já habilitado no Docker Compose local.

A atualização de solicitações inclui uma migration que adiciona o motivo da recusa e o responsável pela decisão em `contas`; decisões antigas são preservadas e podem não ter esses campos. O Dockerfile do Render executa as migrations no início da aplicação. Instalações sem esse startup devem executar `php artisan migrate --force` antes de atender requisições da nova versão e atualizar os caches de configuração e views. Publicar a branch no GitHub, por si só, não comprova que o serviço hospedado já está usando a versão.

## Administração e API

- **ADMIN** cria, edita, remove e altera perfis. ADMIN também pode desbloquear contas, ajustar limites Pix e encerrar contas com saldo zero e sem agendamentos pendentes. Um administrador pode editar seus dados, com o próprio perfil protegido.
- **ATENDENTE** acompanha contas, decide o KYC, registra bloqueios por fraude, responde chamados e consulta a auditoria.
- **CLIENTE** controla a própria conta. Em Pagamentos pode ler uma imagem com QR Pix ou colar o código de uma cobrança Fluxo, revisar o favorecido e autorizar o pagamento.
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
