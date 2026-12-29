# GoGate Gateway — Data Plane

Versão: **0.6.0**

O Gateway é o Data Plane do GoGate, implementado em Go com `net/http`, `httputil.ReverseProxy`, snapshots atomicos e Redis.

## Responsabilidade

- Receber requisições HTTP.
- Resolver rotas por path e método.
- Aplicar autenticação por API Key.
- Aplicar rate limiting distribuído.
- Aplicar Rate Limiting de rota e de target com Redis.
- Selecionar targets por prioridade e peso.
- Executar health checks, failover e Circuit Breaker.
- Encaminhar a requisição ao Upstream.
- Registrar logs estruturados e métricas.

O Gateway não consulta PostgreSQL nem chama o Laravel por requisição de tráfego.

## Estrutura

- `cmd/gateway`: inicialização do processo.
- `cmd/testservice`: Upstream HTTP mock.
- `internal/router`: matching e snapshot de rotas.
- `internal/controlplane`: sincronização e validação do snapshot.
- `internal/server`: HTTP server, autenticação e middleware.
- `internal/proxy`: Reverse Proxy, SSRF, retry e failover.
- `internal/health`: Health Checks e Circuit Breaker.
- `internal/ratelimit`: integração Redis.
- `internal/observability`: logging JSON.
- `internal/config`: configuração por ambiente.

## Inicialização

```bash
cd gateway
go run ./cmd/gateway
```

Com arquivo local de rotas:

```bash
GATEWAY_ROUTES_FILE=./routes.example.json \
GATEWAY_ALLOW_PRIVATE_UPSTREAMS=true \
go run ./cmd/gateway
```

Com snapshot do Control Plane:

```dotenv
GATEWAY_CONTROL_PLANE_URL=http://127.0.0.1:8000
GATEWAY_INTERNAL_TOKEN=...
GATEWAY_SYNC_INTERVAL=30s
```

## Snapshot

O snapshot é obtido do Laravel e validado antes da aplicação. A última configuração válida permanece ativa se uma nova sincronização falhar. Rotas e dados de credenciais são armazenados em memória.

## Roteamento

São suportadas rotas exatas, parâmetros nomeados e curingas finais:

```text
/api/orders
/api/orders/{id}
/api/orders/*
```

Cada rota pode restringir métodos HTTP e habilitar `strip_prefix`.

## Load Balancing

A implementação atual seleciona o target healthy de maior prioridade e aplica pesos dentro desse nível de prioridade. A seleção usa um contador Round Robin ponderado. Failover tenta targets alternativos para métodos idempotentes ou quando um método ou `Idempotency-Key` permite retry.

O Gateway implementa Round Robin, Weighted Round Robin, Least Connections, Random, Weighted Random, IP Hash e Consistent Hash. Todos os targets elegíveis precisam estar ativos e saudáveis. A maior prioridade continua prevalecendo entre targets; dentro do nível de prioridade, o algoritmo seleciona o próximo target. IP Hash e Consistent Hash usam o IP de origem da conexão diretamente; proxies confiáveis não são inferidos automaticamente.

## Observabilidade

O endpoint `/metrics` expõe contadores globais e métricas live por Target, incluindo requisições totais, sucessos, erros, requisições em andamento, timeouts, falhas de conexão, failovers e latência média/P50/P95/P99 limitada em memória.

Os resumos de requisição enviados ao Redis incluem Target utilizado, quantidade de tentativas, indicação de failover e erro sanitizado. O Admin persiste esses dados no PostgreSQL e agrega métricas históricas por hora.

## Health Checks e Circuit Breaker

O processo verifica targets em `/health` periodicamente. Os estados disponíveis são `HEALTHY`, `UNHEALTHY` e `RECOVERING`. Falhas consecutivas abrem o circuito; após o tempo configurado, o Gateway permite tentativas half-open e volta a fechar o circuito após sucessos configurados.

Variáveis principais:

- `GATEWAY_HEALTH_CHECK_INTERVAL`
- `GATEWAY_HEALTH_CHECK_TIMEOUT`
- `GATEWAY_CIRCUIT_FAILURE_THRESHOLD`
- `GATEWAY_CIRCUIT_OPEN_DURATION`
- `GATEWAY_CIRCUIT_HALF_OPEN_ATTEMPTS`
- `GATEWAY_CIRCUIT_RECOVERY_SUCCESSES`

## API Keys

Chave via:

```bash
curl -H "X-API-Key: SUA_API_KEY" http://localhost:8080/api/recurso
curl -H "Authorization: Bearer SUA_API_KEY" http://localhost:8080/api/recurso
```

`X-API-Key` prevalece quando ambos são enviados. A autenticação usa os hashes do snapshot e verifica expiração, revogação e estado do API Client. Chaves não são encaminhadas ao Upstream.

A proteção efetiva é `upstream.require_api_key || route.require_api_key`.

## Rate Limiting

Políticas são associadas às rotas no Admin. O Redis mantém contadores distribuídos. Falha do Redis não encerra o processo: o limiter atual permite o tráfego enquanto registra um aviso.

## Métricas e logs

- `/health`: liveness.
- `/ready`: readiness.
- `/metrics`: contadores HTTP no formato textual.
- Logs estruturados JSON por `log/slog`.
- `X-Request-ID` propagado ao proxy e às respostas.

## Serviço mock

```bash
cd gateway
go run ./cmd/testservice -port 9001 -name users-service
```

## Testes

```bash
cd gateway
gofmt -w .
go vet ./...
go test ./...
```
