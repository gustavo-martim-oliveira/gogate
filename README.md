# GoGate API Gateway

**GoGate** é um API Gateway com núcleo de alta performance em **Go** e painel administrativo reativo em **Laravel 13 + Livewire 4 + Laravel Reverb**, utilizando **PostgreSQL**, **Redis** e **Docker**.

> Status atual: **núcleo HTTP, snapshots, API keys, rate limiting Redis, balanceamento, métricas e Control Plane administrativo implementados**; reste a integração completa de ingestão de logs de requisição e observabilidade histórica no Laravel.

---

## Arquitetura

- **Gateway (`gateway/`)**: Núcleo HTTP em Go (`net/http` e `httputil.ReverseProxy`), roteamento dinâmico thread-safe (`atomic.Pointer`) com rotas exatas, segmentos nomeados (por exemplo, `/api/orders/{id}`), curingas finais `/*`, precedência específica, prioridade de targets, `strip_prefix` e métodos HTTP, proteção contra SSRF e DNS rebinding (`net.Dialer.Control`), limite de payload, timeouts, remoção de headers hop-by-hop, logger estruturado JSON (`log/slog`), propagação de `X-Request-ID`, graceful shutdown, snapshots válidos do Control Plane, API keys SHA-256, rate limiting distribuído Redis e endpoints `/health`, `/ready` e `/metrics`.
- **Serviço de Teste (`gateway/cmd/testservice`)**: Upstream HTTP mock em Go para validação local de rotas, query params, payloads e timeouts (`/slow`).
- **Admin (`admin/`)**: Control Plane em Laravel 13 + Livewire 4 + Tailwind CSS (tema escuro), configurado com PostgreSQL, Redis e Laravel Reverb.
- **Realtime (`reverb`)**: Servidor WebSocket dedicado com Laravel Reverb e Redis scaling.
- **Workers (`queue-worker`, `scheduler`)**: Processamento assíncrono de filas e tarefas agendadas.

## Autenticação por API Key

A exigência de API Key pode ser configurada em cada Upstream e individualmente em cada rota. A política efetiva é a união das duas configurações: se o Upstream ou a rota exigir autenticação, o Gateway rejeita a requisição sem uma chave válida. Assim, uma rota não pode remover a proteção herdada do Upstream.

Envie a chave em `X-API-Key` ou como `Authorization: Bearer <chave>`. Quando ambos forem enviados, `X-API-Key` tem precedência. O Gateway valida as credenciais usando o snapshot em memória e remove a API Key dos headers encaminhados ao serviço de destino. Alterações nas políticas e credenciais são aplicadas quando o próximo snapshot é sincronizado, sem reiniciar o Gateway.

## Portas Padrão

| Serviço | Porta | Descrição |
| --- | --- | --- |
| `gateway` | `8080` | API Gateway HTTP (Go) |
| `admin` | `8000` | Painel Administrativo (Laravel 13 + Livewire 4) |
| `reverb` | `8081` | WebSocket Server (Laravel Reverb) |
| `postgres` | `5432` | Banco de dados PostgreSQL |
| `redis` | `6379` | Redis (Rate Limit, Cache, Filas, Broadcasting) |

---

## Como Executar (Docker Compose)

1. Crie o arquivo `.env` na raiz a partir do template:

```bash
cp .env.example .env
```

2. Defina uma `APP_KEY` válida para o Laravel (por exemplo via container PHP):

```bash
docker run --rm -v "$PWD/admin:/app" -w /app composer:2 php artisan key:generate --show
```

Copie o valor retornado para `APP_KEY=` no `.env` da raiz e ajuste as senhas/tokens locais.

3. Suba toda a stack:

```bash
docker compose up -d --build
```

4. Execute as migrations iniciais no PostgreSQL:

```bash
docker compose exec admin php artisan migrate --force
```

5. Verifique os endpoints iniciais:

- Gateway Liveness: `http://localhost:8080/health`
- Gateway Readiness: `http://localhost:8080/ready`
- Admin Health: `http://localhost:8000/up`
- Admin Control Plane: `http://localhost:8000`

---

## Testes

### Gateway (Go)

```bash
cd gateway
go vet ./...
go test -v -race ./...
```

### Teste local do Gateway HTTP com serviço mock (sem Docker)

Em um terminal, inicie o serviço upstream de teste:

```bash
cd gateway
go run ./cmd/testservice -port 9001 -name users-service
```

Em outro terminal, inicie o GoGate apontando para `routes.example.json`:

```bash
cd gateway
GATEWAY_ROUTES_FILE=./routes.example.json GATEWAY_ALLOW_PRIVATE_UPSTREAMS=true go run ./cmd/gateway
```

Teste o encaminhamento:

```bash
curl -i http://localhost:8080/api/users/42?active=true
```

### Métricas e histórico de requisições

- Métricas do processo: `http://localhost:8080/metrics`
- O Gateway publica resumos no Redis na lista `gogate:gateway-request-logs`.
- O scheduler Laravel executa `gogate:drain-request-logs` a cada minuto e persiste o histórico em PostgreSQL.
- Mudanças administrativas são retransmitidas pelo Reverb no canal público `gogate.operations`.
- Eventos operacionais de health, circuit breaker e failover são publicados no Redis, processados com reserva/ack e deduplicação no Laravel, e retransmitidos pelo canal privado `gogate.incidents`. Targets exibem os estados `HEALTHY`, `UNHEALTHY` e `RECOVERING`; o failover prioriza targets ativos e saudáveis conforme a prioridade configurada.
- Requisições GET/HEAD/OPTIONS podem executar failover entre targets healthy. POST/PUT/PATCH/DELETE só repetem com `Idempotency-Key` ou `GATEWAY_RETRY_NON_IDEMPOTENT=true`.

### Admin (Laravel / Livewire)

```bash
docker compose exec admin php artisan test
```
