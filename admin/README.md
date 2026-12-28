# GoGate Admin — Control Plane

O Admin é o Control Plane do GoGate, implementado com Laravel 13, Livewire 4, PostgreSQL, Redis e Laravel Reverb.

## Responsabilidade

- Gerenciar usuários administrativos.
- Gerenciar API Clients e API Keys.
- Gerenciar Upstreams e targets.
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

- `gogate:drain-request-logs`: persiste resumos de requisições vindos do Redis.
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
