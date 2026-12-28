# Docker

Esta pasta contém os Dockerfiles e configurações da infraestrutura GoGate.

## Serviços

- `gateway`: Data Plane Go.
- `admin`: Laravel, PHP-FPM e nginx.
- `reverb`: servidor WebSocket.
- `queue-worker`: processamento Redis.
- `scheduler`: tarefas periódicas Laravel.
- `postgres`: PostgreSQL 16.
- `redis`: Redis 7.

## Portas

| Serviço | Porta |
| --- | --- |
| Gateway | `8080` |
| Admin | `8000` |
| Reverb | `8081` |
| PostgreSQL | `5432` |
| Redis | `6379` |

## Volumes

- `postgres_data`: dados persistentes do PostgreSQL.
- `redis_data`: dados persistentes do Redis.

## Inicialização do Admin

O Dockerfile do Admin usa `docker/admin/entrypoint.sh`. Durante o startup:

1. Cria diretórios de cache e ajusta permissões.
2. Aguarda o PostgreSQL aceitar conexões.
3. Executa `php artisan migrate --force --no-interaction`.
4. Para nginx/PHP-FPM em execução.

O comportamento pode ser desativado:

```dotenv
GOGATE_AUTO_MIGRATE=false
```

Quando ativo, uma migration falha termina o entrypoint com código de erro. Laravel não inicia normalmente nesse caso. O Laravel usa sua tabela de migrations para manter idempotência; o entrypoint não usa `migrate:fresh`, não apaga dados e não executa seeders.

## Ordenação

Reverb, queue worker e scheduler dependem do healthcheck do Admin no Docker Compose. Assim, eles aguardam as migrations e o serviço administrativo antes de iniciar. Somente o Admin executa migrations automaticamente.

## Variáveis

As variáveis principais vêm de `.env` pela configuração `env_file` dos serviços. Não coloque credenciais reais em Dockerfiles ou scripts.

## Inicialização

```bash
cp .env.example .env
docker compose up -d --build
```

Os endpoints podem ser verificados em:

- Gateway: `http://localhost:8080/health`
- Admin: `http://localhost:8000/up`
- Reverb: porta `8081`
