# Fluxo Bank — Plataforma Bancária Digital

O **Fluxo Bank** é um projeto acadêmico de plataforma bancária digital, composto por um sistema web responsivo e um aplicativo Android nativo, integrados ao backend Laravel e ao banco de dados PostgreSQL. A infraestrutura de demonstração está hospedada no Render.

> As operações financeiras são simuladas. O projeto não realiza movimentação de dinheiro real nem integração com o Sistema de Pagamentos Instantâneos (SPI).

## 1. Acesso ao sistema

- **Web:** [Fluxo Bank — entrar](https://fluxo-api-w858.onrender.com/acesso/entrar)
- **API REST:** `https://fluxo-api-w858.onrender.com/api/v1/`
- **Verificação da API:** [Health check](https://fluxo-api-w858.onrender.com/api/v1/health)
- **APK Android:** versão 1.0.0 compilada; publicação para download no GitHub Releases pendente.

O serviço utiliza o plano gratuito do Render. Após um período de inatividade, a primeira requisição pode demorar enquanto a instância reinicia.

## 2. Tecnologias

| Componente | Tecnologia |
| --- | --- |
| Frontend web | Blade e Tailwind CSS |
| Backend | PHP 8.3+, Laravel 13 |
| Aplicativo mobile | Android nativo em Java, Android Studio, ViewBinding e Material |
| Comunicação mobile | Retrofit, OkHttp e Gson (JSON) |
| QR Code | ZXing |
| Autenticação | Sessão web, Laravel Sanctum na API e fluxos de 2FA |
| Banco de dados | PostgreSQL 16, migrations e Eloquent |
| Infraestrutura | Docker, Docker Compose e Render |
| Testes | PHPUnit, testes Feature e Unit, GitHub Actions |

O Dockerfile utiliza PHP 8.4 CLI, enquanto o `composer.json` declara PHP 8.3 como versão mínima.

## 3. Arquitetura

```mermaid
flowchart TD
    W[Web - Blade e Tailwind] --> B[Laravel - Render]
    M[Android - Java] -->|HTTPS / API REST v1| B
    B --> P[(PostgreSQL)]
```

O frontend web é renderizado pelo Laravel e utiliza suas rotas web. O aplicativo Android consome a API REST por HTTPS e não acessa diretamente o banco de dados. As regras de negócio e a persistência são centralizadas no backend.

## 4. Funcionalidades

| Funcionalidade | Web | Android |
| --- | --- | --- |
| Cadastro, login e fluxo de 2FA | Sim | Sim |
| Saldo e extrato | Sim | Sim |
| Transferências e comprovantes | Sim | Sim |
| Pix, chaves e recebimento | Sim | Sim |
| Pagamentos Pix | Sim | Sim (QR Code e copia e cola) |
| Cartões físicos e virtuais | Sim | Sim |
| Perfil e segurança | Sim | Sim |
| Assinaturas e aviso de viagem | Sim | Telas implementadas |
| Recuperação de senha | Sim | Não disponível |
| Boletos e agendamentos | Sim | Não disponível |
| Suporte e backoffice | Sim | Não disponível |

No Android, a opção “Esqueci minha senha” existe na interface, mas informa que a funcionalidade não está disponível. A recuperação deve ser feita pela [versão web](https://fluxo-api-w858.onrender.com/acesso/recuperar).

### Perfis de acesso

- **Cliente:** consulta e movimentação da própria conta, Pix, cartões e configurações pessoais.
- **ATENDENTE:** acesso ao backoffice, acompanhamento de contas, solicitações, chamados e auditoria, conforme as permissões definidas no backend.
- **ADMIN:** acesso administrativo, incluindo funções restritas de gerenciamento de usuários, perfis e limites.

## 5. Organização do repositório

```text
Fluxo-Bank/
├── .github/workflows/fluxo-tests.yml
├── Documentacao/
│   ├── Diagramas/
│   ├── libreproject/
│   ├── Prototipos-Mobile-Referencia/
│   ├── Escopo-Projeto.md
│   ├── Levantamento-Requisitos-Final.md
│   ├── Frontend-Web-Implementacao.md
│   ├── PrototipacaoFigma.md
│   └── QuadroDeGestao.md
├── Projeto/
│   ├── backend/
│   │   ├── app/
│   │   ├── bootstrap/
│   │   ├── config/
│   │   ├── database/migrations/
│   │   ├── docs/
│   │   ├── resources/views/web/
│   │   ├── routes/
│   │   ├── tests/
│   │   ├── Dockerfile
│   │   └── docker-compose.yml
│   └── render.yaml
└── README.md
```

O código Android foi desenvolvido separadamente no projeto `FluxoApp`. Para a entrega consolidada, será incorporado a `Projeto/mobile/`, junto à documentação do aplicativo. O manual único em PDF será incluído em `Documentacao/` após a revisão final.

## 6. API REST

O prefixo `/api/v1` está configurado em `Projeto/backend/bootstrap/app.php`.

| Módulo | Exemplos de endpoints |
| --- | --- |
| Saúde | `GET /api/v1/health` |
| Cadastro e acesso | `POST /api/v1/cadastro`, `POST /api/v1/login`, `GET /api/v1/eu` |
| Conta e extrato | `GET /api/v1/conta`, `GET /api/v1/conta/extrato` |
| Transações | `GET /api/v1/transacoes`, `POST /api/v1/transferencias` |
| Simulações | `POST /api/v1/depositos`, `POST /api/v1/pix/recebimentos` |
| Demais módulos | Pix, cartões, boletos, agendamentos, assinaturas, suporte e backoffice |

Consulte a [especificação OpenAPI](Projeto/backend/docs/openapi.yaml) para os contratos completos. As rotas protegidas utilizam autenticação e os middlewares aplicáveis. O cliente Android envia token Bearer e adiciona `Idempotency-Key` às requisições POST quando não há uma chave definida.

### Depósitos e Pix simulados

Depósito e recebimento Pix são operações distintas no histórico financeiro. Os endpoints de simulação estão registrados no código e protegidos pelo middleware de simulação financeira. A habilitação depende da configuração do ambiente:

```env
FLUXO_SIMULACOES_FINANCEIRAS=true
```

Use essa configuração somente em ambiente isolado de demonstração e com autorização de backoffice. Não disponibilize créditos arbitrários para usuários comuns. Um retorno `403` pode indicar simulação desativada ou falta de autorização.

## 7. Execução local

### Web e backend

Requisitos: Git, Docker e Docker Compose.

```bash
git clone https://github.com/EduCafilista/Fluxo-Bank.git
cd Fluxo-Bank/Projeto/backend
docker compose up --build -d
```

A configuração local disponibiliza a aplicação em `http://localhost:8000` e executa migrations e seeders. Acesse `/acesso/entrar` pelo navegador.

Para verificar as rotas e executar os testes:

```bash
docker compose exec api php artisan route:list --path=api/v1
docker compose exec api php artisan test
```

Utilize um banco de testes isolado, sem dados de produção.

### Aplicativo Android

1. Abra a pasta do projeto `FluxoApp` no Android Studio (após a integração ao repositório, `Projeto/mobile/`).
2. Aguarde a sincronização do Gradle.
3. Selecione um emulador ou dispositivo físico com Android 7.0 ou superior (API 24).
4. Execute o aplicativo pelo Android Studio.

O pacote é `br.com.fluxo.app`, versão `1.0.0`, com `compileSdk` e `targetSdk` 34. A URL da API está em `ApiClient.java`, na constante `BASE_URL`.

Para gerar o APK de demonstração, utilize **Build APK(s)** no Android Studio. O arquivo debug é gerado em `app/build/outputs/apk/debug/app-debug.apk`. Para distribuição, publique o APK no GitHub Releases e insira o link nesta seção e no manual. Não versione `local.properties`, caches, diretórios `build/`, arquivos de assinatura ou credenciais.

## 8. Segurança e qualidade

O código contém autenticação, autorização por perfil, fluxos de 2FA, limitação de requisições, auditoria, validação de dados e middleware de idempotência. As mensagens de validação orientam o usuário sobre entradas incorretas, saldo insuficiente e limites de transferência.

Os testes automatizados estão em `Projeto/backend/tests/Unit` e `Projeto/backend/tests/Feature`. O workflow de integração contínua está em `.github/workflows/fluxo-tests.yml`.

A presença desses mecanismos no código não equivale à comprovação de todos os cenários em produção. Não publique credenciais reais, tokens, arquivos `.env` ou chaves de assinatura.

## 9. Implantação no Render

O arquivo [`Projeto/render.yaml`](Projeto/render.yaml) define o serviço web Docker e o banco PostgreSQL. Antes da apresentação ou de uma nova publicação, valide:

1. Disponibilidade de `/up` e `/api/v1/health`.
2. Migrations e conexão com o banco correto.
3. Login, 2FA, conta, extrato e transferências com dados fictícios.
4. Integração web/mobile e permissões do backoffice.
5. SMTP, execução do scheduler e testes de integração no PostgreSQL.

As tarefas agendadas declaradas em `routes/console.php` dependem de um processo que execute o scheduler Laravel periodicamente. A execução efetiva no Render precisa ser validada.

## 10. Documentação

- [Diagramas UML e DER](Documentacao/Diagramas)
- [Casos de uso](Documentacao/Diagramas/DiagramaCasosDeUso.md)
- [Escopo do projeto](Documentacao/Escopo-Projeto.md)
- [Levantamento de requisitos](Documentacao/Levantamento-Requisitos-Final.md)
- [Prototipação Figma](Documentacao/PrototipacaoFigma.md)
- [Implementação web](Documentacao/Frontend-Web-Implementacao.md)
- [Quadro de gestão](Documentacao/QuadroDeGestao.md)
- [Cronograma ProjectLibre](Documentacao/libreproject/Fluxo-ProjectLibre.xml)
- [Cronograma CSV](Documentacao/libreproject/cronograma-fluxo.csv)
- [Documentação técnica do backend](Projeto/backend/docs)

## 11. Checkpoint 4 — situação da entrega (03/12/2026)

- [x] Implementação do sistema web.
- [x] Desenvolvimento do aplicativo Android nativo.
- [x] Geração do APK de demonstração.
- [x] Atualização do cronograma ProjectLibre em arquivo separado.
- [ ] Incorporar o código Android e o cronograma atualizado ao repositório.
- [ ] Publicar APK para download.
- [ ] Finalizar manual único em PDF com capturas web e mobile.
- [ ] Validar os cenários finais em produção.
- [ ] Realizar commits finais da entrega.
