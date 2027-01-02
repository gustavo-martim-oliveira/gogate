GoGate — Open Source API Gateway & Load Balancer

**Status:** EM DESENVOLVIMENTO
**Versão:** 0.9.0

O GoGate é uma solução open source para gerenciamento, proteção, roteamento e distribuição de tráfego entre APIs. O Data Plane é implementado em Go para processamento de baixa latência, enquanto o Laravel 13 + Livewire 4 forma o Control Plane administrativo.

- Repositório: https://github.com/gustavo-martim-oliveira/gogate
- [Roadmap oficial](./ROADMAP.md)
- [Documentação do Gateway](./gateway/README.md)
- [Documentação do Admin](./admin/README.md)
- [Documentação Docker](./docker/README.md)
- [Observabilidade, Slack, Backups e Exportações](./docs/OBSERVABILITY_BACKUP_EXPORTS.md)
- [Políticas de API Clients e Métricas de Consumo](./docs/SECURITY_CLIENT_POLICIES.md)

## Arquitetura

### Data Plane

O Gateway em Go recebe o tráfego, aplica a rota correspondente, autenticação por API Key, rate limiting, balanceamento e failover, e encaminha a requisição ao Upstream.

### Control Plane

O Laravel gerencia usuários, API Clients, API Keys, Upstreams, targets, rotas, políticas de rate limiting, auditoria, incidentes e histórico de requisições. Ele publica snapshots para o Gateway e distribui atualizações por Redis e Reverb.

## Tecnologias

- Go
- Laravel 13
- Livewire 4
- PostgreSQL 16
- Redis 7
- Laravel Reverb
- Docker Compose
- Tailwind CSS
- Métricas em formato textual compatível com Prometheus

## Idiomas

- Português (Brasil) — padrão
- English
- Русский

O idioma é escolhido na primeira tela do instalador, permanece disponível após reinicialização e pode ser alterado por usuário autenticado ou pela sessão atual.

## Licença

O GoGate ainda não possui um arquivo LICENSE ou uma licença pública definida. Até que o responsável autorize uma licença, a reutilização ou redistribuição não possui permissões claras. Consulte a seção de pendências no roadmap antes de distribuir o projeto.

## Funcionalidades implementadas

- Gateway HTTP e Reverse Proxy.
- Roteamento dinâmico com rotas exatas, parâmetros nomeados e curingas `/*`.
- Snapshots thread-safe atualizados periodicamente.
- API Clients e API Keys com armazenamento por hash, políticas granulares de acesso (Upstreams, rotas, métodos HTTP, padrões de path com negação explícita e ambiente) e métricas individuais de consumo.
- Proteção obrigatória por Upstream e por rota individual.
- Headers `X-API-Key` e `Authorization: Bearer`.
- Rate limiting distribuído com Redis.
- Proteção SSRF e controle de métodos.
- Múltiplos targets, pesos e prioridades.
- Gerenciamento individual de targets, incluindo ativação, edição, verificação manual de conexão e reintegração administrativa no modo Manual.
- Configuração de estratégia de Failback por Upstream (Immediate, Gradual e Manual) e configuração global de Trusted Proxies no painel administrativo.
- Rate Limiting individual por target, cumulativo com a política da rota.
- Seleção ponderada por Round Robin e failover.
- Health Checks, Circuit Breaker e estados de recuperação. A estratégia atualmente chamada Gradual aguarda sucessos consecutivos e estabilização; o aumento progressivo real da participação do Target no tráfego ainda está pendente.
- Request ID e logs estruturados.
- Métricas em `/metrics`.
- Dashboard, histórico, auditoria, incidentes e broadcasting.
- Usuários administrativos e ACL granular com Spatie Permissions (Livewire, Views Blade e Broadcast Channels).
- Observabilidade externa: Prometheus exposition 0.0.4 aprimorado (histograma, status classes, conexões ativas, rate limit events e autenticação Bearer opcional via `GATEWAY_METRICS_TOKEN`) e painel de integrações (Prometheus, OpenTelemetry OTLP e Grafana).
- Notificações Slack assíncronas via fila Laravel (`Go Gateway -> Laravel -> Queue -> Slack`), com webhook criptografado, anti-flood, deduplicação e retry.
- Backups PostgreSQL com `pg_dump` assíncrono em 4 combinações (incluindo/excluindo Request Logs e Audit Logs preservando o schema) e download autenticado.
- Exportação filtrada assíncrona em CSV/JSON (streaming via `cursor()`) para Request Logs, Audit Logs e Rotas com permissões granulares e auditoria.
- Painéis somente leitura de Redis, PostgreSQL e Reverb.
- Gateway Request Logs com filtros, indicadores, agregações e detalhes reais.
- Métricas individuais por Target com totais, latência P50/P95/P99, timeouts, falhas de conexão e failovers.
- Histórico agregado por Target persistido no PostgreSQL.
- Dashboard com filtros combinados por período, Upstream, rota, Target e status HTTP.
- Round Robin, Weighted Round Robin, Least Connections, Random, Weighted Random, IP Hash e Consistent Hash.
- Internacionalização completa de português brasileiro, inglês e russo.
- Seleção de idioma na primeira etapa do instalador e preferência individual para usuários.

## Em desenvolvimento

- Testes de integração isolados do Docker.
- Testes de carga com evidência real de throughput, CPU, memória e Redis.
- Estratégias adicionais de load balancing.
- Métricas detalhadas por API consumer.
- Testes de carga externos com evidências.
- Reintegração gradual real (ramp-up progressivo de tráfego).
- Seleção opcional de API Keys específicas por Upstream/rota; quando nenhuma chave específica for selecionada, a regra desejada é aceitar todas as chaves válidas e ativas.

Consulte [ROADMAP.md](./ROADMAP.md) para o estado detalhado das fases.

## Estrutura

```text
gateway/       Data Plane em Go
admin/         Control Plane Laravel/Livewire
docker/        Dockerfiles e configuração nginx/entrypoint
docker-compose.yml
ROADMAP.md
```

## Requisitos

- Go compatível com o módulo do projeto.
- PHP 8.4 e extensões necessárias para o Admin.
- PostgreSQL 16 e Redis 7.
- Node.js para os assets do Laravel.
- Docker Compose para a stack completa.

## Configuração

Copie `.env.example` para `.env` na raiz e ajuste credenciais e URLs.

Variáveis relevantes:

| Variável | Uso |
| --- | --- |
| `APP_KEY` | Criptografia do Laravel |
| `DB_*` | Conexão PostgreSQL |
| `REDIS_*` | Conexão Redis |
| `GOGATE_AUTO_MIGRATE` | Executa migrations no startup do Admin; padrão `true` |
| `GATEWAY_CONTROL_PLANE_URL` | URL do snapshot Laravel |
| `GATEWAY_INTERNAL_TOKEN` | Token interno do Control Plane |
| `GATEWAY_SYNC_INTERVAL` | Intervalo de sincronização do snapshot |
| `GATEWAY_REDIS_ADDR` | Redis usado pelo Gateway |
| `GATEWAY_ALLOW_PRIVATE_UPSTREAMS` | Permite targets privados para testes/desenvolvimento |

## Executar com Docker Compose

```bash
cp .env.example .env
docker compose up -d --build
```

Ao iniciar pela primeira vez, o GoGate não executa migrations automaticamente antes da configuração inicial. Abra `http://localhost:8000` para iniciar o assistente web em `/install`:

1. Verifique PHP e permissões.
2. Configure e teste o PostgreSQL.
3. Crie o primeiro usuário Super Admin.
4. Valide PostgreSQL, Redis, Reverb e o Data Plane Go.
5. Execute migrations e roles/permissões.
6. Escolha instalação limpa ou dados demonstrativos.
7. Finalize e acesse o login.

O instalador é bloqueado após a conclusão. A página guarda um marcador persistente no volume `admin_storage` e um registro no PostgreSQL. Uma instalação interrompida pode ser retomada pela página `/install`.

Antes da conclusão do instalador, o entrypoint inicia o Admin sem executar migrations automaticamente. Após o bloqueio de instalação existir, o entrypoint pode aguardar o PostgreSQL e executar `php artisan migrate --force --no-interaction`. A falha de uma migration impede o Admin de iniciar normalmente. Reverb, queue worker e scheduler aguardam o healthcheck do Admin. Somente o Admin executa migrations automaticamente.

Para desativar a execução automática temporariamente:

```dotenv
GOGATE_AUTO_MIGRATE=false
```

## Executar sem Docker

Gateway:

```bash
cd gateway
GATEWAY_ROUTES_FILE=./routes.example.json \
GATEWAY_ALLOW_PRIVATE_UPSTREAMS=true \
go run ./cmd/gateway
```

Serviço upstream mock:

```bash
cd gateway
go run ./cmd/testservice -port 9001 -name users-service
```

Admin:

```bash
cd admin
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve
npm install
npm run dev
```

## Configuração de rota

```json
[
  {
    "id": "users",
    "name": "users-api",
    "path": "/api/users/*",
    "methods": ["GET", "POST"],
    "upstream_url": "http://127.0.0.1:9001",
    "strip_prefix": false,
    "is_active": true,
    "require_api_key": false
  }
]
```

Upstreams com múltiplos targets são fornecidos pelo snapshot do Laravel. Targets são selecionados por prioridade, peso e estado de health.

## API Key

```bash
curl -H "X-API-Key: SUA_API_KEY" http://localhost:8080/api/users/42
curl -H "Authorization: Bearer SUA_API_KEY" http://localhost:8080/api/users/42
```

Quando os dois headers forem enviados, `X-API-Key` prevalece. A chave não é encaminhada ao destino.

## Endpoints

| Endpoint | Descrição |
| --- | --- |
| `GET /health` | Liveness |
| `GET /ready` | Readiness |
| `GET /metrics` | Métricas em formato textual |

## Testes

```bash
cd gateway
go vet ./...
go test ./...

cd ../admin
php artisan test
vendor/bin/pint --test
```

## Contribuir

Crie uma branch a partir da branch principal, preserve os padrões existentes, adicione testes focados e valide o Gateway e o Admin localmente sem dependência de Docker.

## Licença

Nenhum arquivo de licença foi encontrado no repositório. A licença não foi definida neste projeto.
