# GoGate — API Clients, Políticas de Acesso e Métricas de Consumo

## 1. Autenticação e Identificação de API Client

- O consumidor envia a chave via `X-API-Key` ou `Authorization: Bearer <key>` (`X-API-Key` tem precedência).
- O Go Gateway valida o hash SHA-256 da chave em tempo constante contra o snapshot sincronizado (`api_keys`) e armazena o `APIClientIdentity` (`ID`, `Name`, `APIKeyID`) no `context.Context` interno — nunca confiando em headers livres de identificação enviados pelo cliente.
- A obrigatoriedade de API Key segue a herança: `route.require_api_key || upstream.require_api_key`.

## 2. Precedência Determinística das Políticas (`authorizeClient`)

Todas as verificações são cumulativas (**AND** lógico, fail-closed):

1. **Rota e método HTTP da rota**: o roteador exige correspondência de path (`404` se inexistente) e de método permitido na rota (`405` se não permitido).
2. **Autenticação por API Key**: exigida quando a rota ou o upstream requer API Key (`401` se ausente/inválida/expirada, `503` se snapshot indisponível).
3. **Política granular do API Client** (`client_policies` no snapshot, gerida pelo model `ApiClientPolicy`, quando o cliente está autenticado e possui política ativa):
   - `allowed_upstream_ids`: lista de Upstreams permitidos (`403 client_policy_denied`).
   - `allowed_route_ids`: lista de Rotas permitidas (`403 client_policy_denied`).
   - `allowed_methods`: métodos HTTP permitidos ao cliente, em interseção com os métodos da rota (`403 client_policy_denied`).
   - `allowed_paths`: padrões de path avaliados via `router.PathMatcher` (segmentos exatos, `{parametro}` e curinga final `/*`) (`403 client_policy_denied`).
   - Clientes **sem política ativa** preservam o comportamento padrão compatível com versões anteriores.
   - Snapshot ausente falha fechado (`503 authorization_unavailable`); políticas inválidas no snapshot rejeitam a atualização em `BuildSnapshot`, preservando o último snapshot válido.
4. **Rate Limiting distribuído (Redis)**: política da rota e política individual do target (`429 rate_limit_exceeded` / `target_rate_limit_exceeded`).
5. **Proxy reverso**: encaminhamento para o target selecionado.

## 3. Métricas de Consumo por API Client

### Data Plane (Go + Prometheus `/metrics`)
- Contadores agregados sem labels de alta cardinalidade nem exposição de API Keys, tokens ou IPs:
  - `gogate_client_authenticated_requests_total`
  - `gogate_client_authorization_denied_total`
  - `gogate_client_requests_by_status_class_total{class="2xx|3xx|4xx|5xx"}`

### Control Plane (Laravel)
- `GatewayClientMetricsAggregator` agrega consumo horário por `api_client_id` interno na tabela `gateway_client_metrics` (com `requests_total`, `successes`, `errors`, `blocked_total`, `average_latency_ms`, `p95_latency_ms`).
- `GatewayRequestLogAnalytics::clients()` e o Dashboard (`SystemOverview`) permitem filtrar por API Client, consultar consumo individual, latência e bloqueios (`authorization_denied`, `rate_limit_exceeded`).
