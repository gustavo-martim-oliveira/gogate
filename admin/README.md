# GoGate Admin — Control Plane

Versão: **0.6.0**

O Admin é o Control Plane do GoGate, implementado com Laravel 13, Livewire 4, PostgreSQL, Redis e Laravel Reverb.

## Responsabilidade

- Gerenciar usuários administrativos.
- Gerenciar API Clients e API Keys.
- Gerenciar Upstreams e targets, incluindo estado administrativo, edição, conectividade manual e políticas individuais.
- Gerenciar rotas, métodos, strip prefix e autenticação.
- Gerenciar políticas de rate limiting.
- Construir snapshots consumidos pelo Gateway Go.
- Registrar auditoria, histórico de requisições e incidentes.
- Broadcast de eventos operacionais e de configuração.

O Admin não participa do encaminhamento crítico das requisições HTTP. A validação no Data Plane usa o snapshot em memória distribuído pelo endpoint interno.

## Componentes administrativos

- Dashboard e visão operacional.
- API Clients.
- API Keys com hash SHA-256.
- Upstreams, targets, pesos e prioridades.
- Rotas e políticas efetivas de API Key.
- Rate limiting.
- Logs de auditoria.
- Incidentes operacionais.
- Gateway Request Logs com filtros, indicadores e agregações.

## Configuração

Na raiz do repositório, `.env.example` é o template da stack Docker. Quando executado localmente, configure `admin/.env` ou o ambiente utilizado pelo Artisan.

Banco e cache:

```dotenv
DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=gogate
DB_USERNAME=gogate
DB_PASSWORD=...

REDIS_HOST=127.0.0.1
REDIS_PORT=6379
QUEUE_CONNECTION=redis
```

Variáveis Reverb:

```dotenv
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=gogate-app
REVERB_APP_KEY=...
REVERB_APP_SECRET=...
REVERB_HOST=127.0.0.1
REVERB_PORT=8081
REVERB_SCALING_ENABLED=true
```

## Instalador web

Na primeira inicialização, abra `http://localhost:8000`. O Admin redireciona para `/install` enquanto não houver marcador persistente nem registro PostgreSQL concluído.

O assistente configura PostgreSQL, cria o primeiro Super Admin, valida Redis/Reverb/Gateway, executa migrations, cria roles/permissões e permite instalação limpa ou dados demonstrativos inativos.

O estado é retomável: o sistema persiste etapas concluídas em `storage/app/gogate/installation.json`, a configuração protegida do banco em `storage/app/gogate/database.json` e o bloqueio final em `storage/app/gogate/installed.lock`. A tabela `installations` registra o estado permanente no banco.

Após a conclusão, `/install` é bloqueado e o usuário é enviado ao login.

## Migrations

Execute manualmente em desenvolvimento local:

```bash
php artisan migrate
```

No Docker, o container Admin usa `GOGATE_AUTO_MIGRATE=true` por padrão e executa:

```bash
php artisan migrate --force --no-interaction
```

O entrypoint espera o PostgreSQL antes da migration. Falhas impedem o PHP-FPM/nginx de iniciar. A opção pode ser desativada por `GOGATE_AUTO_MIGRATE=false`, mas migrations e deploy passam a ser responsabilidade do processo externo.

## Gateway Request Logs

A área **Observabilidade → Gateway Request Logs** consulta diretamente a tabela `gateway_request_logs`.

Campos utilizados:

- `request_id`
- `method`
- `path`
- `route_id`
- `upstream_id`
- `target_id`
- `target_url`
- `api_client_id`
- `response_status`
- `response_time_ms`
- `attempts`
- `failover_executed`
- `error`
- `ip_address`
- `created_at`

Os filtros são aplicados no SQL antes da paginação. Failover é identificado por `incident_events.request_id`; a interface não inventa esse estado. Target alternativo e tentativas são exibidos quando existirem incidentes de failover correspondentes.

Indicadores e gráficos são calculados por agregações SQL por período, método, código HTTP e Upstream. A página requer a permission `gateway_requests.view`, concedida aos perfis Administrator, Operator e Viewer pelo seeder padrão.

O Dashboard também calcula distribuição real por Target e percentis P50/P95/P99 a partir dos registros persistidos. Métricas horárias agregadas por Target ficam em `gateway_target_metrics` e possuem retenção configurável por `GOGATE_TARGET_METRICS_RETENTION_DAYS` e `GOGATE_REQUEST_LOG_RETENTION_DAYS`.

## Comunicação com o Gateway

O endpoint interno publica o snapshot em `/api/internal/gateway/config`, protegido pelo token interno configurado em `GATEWAY_INTERNAL_TOKEN`.

O snapshot contém:

- Rotas ativadas.
- Upstreams e targets ativos.
- Pesos e prioridades.
- Estados de health.
- Políticas efetivas de API Key.
- Políticas de rate limiting.
- API Keys válidas indexadas por hash.

O Gateway mantém o último snapshot válido caso uma sincronização falhe.

## Filas e scheduler

- `gogate:drain-request-logs`: persiste resumos idempotentes vindos do Redis, agrega métricas por Target e remove dados antigos conforme a retenção configurada.
- `gogate:drain-operational-events`: reserva e processa eventos operacionais, com dead-letter para payloads inválidos.
- Queue worker processa jobs Redis.
- Scheduler dispara os trabalhos periódicos.

Reverb, queue worker e scheduler aguardam o healthcheck do Admin no Docker, mas não executam migrations diretamente.

## Testes

```bash
php artisan test
vendor/bin/pint --test
```

Alguns testes podem exigir PostgreSQL ou Redis. O projeto não exige Docker para os testes locais que usam SQLite ou mocks; testes dependentes de serviços externos devem ser identificados como indisponíveis caso o ambiente não os forneça.
