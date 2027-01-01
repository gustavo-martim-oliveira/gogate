# Docker — Operação e Inicialização da Stack GoGate

Esta pasta contém os Dockerfiles, configurações de nginx/entrypoint e a documentação operacional da stack GoGate.

## Pré-requisitos

- Docker Engine 24+ (ou Docker Desktop).
- Docker Compose v2 (`docker compose`).
- Portas livres no host: `8080`, `8000`, `8081`, `5432` e `6379` (ou ajuste via `.env`).
- Mínimo recomendado: 2 vCPUs, 2 GB de RAM e 5 GB de espaço em disco livre.

## Serviços

| Serviço | Papel | Porta padrão |
| --- | --- | --- |
| `gateway` | Data Plane em Go (proxy reverso, roteamento, rate limit, health checks e `/metrics`) | `8080` |
| `admin` | Control Plane (Laravel 13, Livewire 4, PHP-FPM e nginx) | `8000` |
| `reverb` | Servidor WebSocket Laravel Reverb | `8081` |
| `queue-worker` | Worker de filas Redis (notificações Slack, backups e exportações) | interna |
| `scheduler` | Agendador Laravel (`schedule:work`) para drenar logs e eventos operacionais | interna |
| `postgres` | Banco de dados persistente PostgreSQL 16 | `5432` |
| `redis` | Cache, sessões, contadores de rate limit, filas e eventos operacionais | `6379` |

## Ordenação de inicialização

1. `postgres` e `redis` sobem primeiro com healthchecks (`pg_isready` e `redis-cli ping`).
2. `admin` aguarda `postgres` e `redis` saudáveis.
3. `gateway`, `reverb`, `queue-worker` e `scheduler` aguardam o healthcheck do `admin` (`http://127.0.0.1:8000/up`).
4. Somente o container `admin` executa migrations automaticamente (quando `GOGATE_AUTO_MIGRATE=true` e após o instalador concluir).

## Configuração do ambiente (`.env` manual)

> **Decisão operacional:** a criação do arquivo `.env` é **sempre manual**. Não inicie o Docker Compose antes de criar o arquivo `.env`, pois o bind mount `.env:/var/www/html/.env` pode fazer o Docker criar um diretório vazio chamado `.env` no host.

1. Copie o template:
   ```bash
   cp .env.example .env
   ```
2. Ajuste as variáveis obrigatórias no `.env`:
   - `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`
   - `GATEWAY_INTERNAL_TOKEN` (segredo compartilhado entre `gateway` e `admin`)
   - `REVERB_APP_KEY`, `REVERB_APP_SECRET`
   - `APP_URL` e `VITE_REVERB_HOST` (se acessar fora de `localhost`)
   - `GATEWAY_METRICS_TOKEN` (opcional, protege `GET /metrics` com Bearer token)

## Inicialização da aplicação

```bash
cp .env.example .env
# edite .env conforme necessário
docker compose up -d --build
```

Verifique o status dos containers e endpoints de saúde:

```bash
docker compose ps
```

- Gateway (liveness): `http://localhost:8080/health`
- Gateway (readiness): `http://localhost:8080/ready`
- Gateway (métricas Prometheus): `http://localhost:8080/metrics`
- Admin (healthcheck): `http://localhost:8000/up`
- Reverb: porta `8081`

## Instalação inicial (`/install`)

Na primeira inicialização (sem o marcador `/var/www/html/storage/app/gogate/installed.lock`), o `admin` sobe **sem** executar migrations automaticamente.

Acesse `http://localhost:8000` e siga as 8 etapas do assistente web:
1. Idioma (`pt_BR`, `en`, `ru`).
2. Verificação de requisitos e permissões.
3. Configuração e teste do PostgreSQL.
4. Criação do primeiro usuário `Super Admin`.
5. Validação de PostgreSQL, Redis, Reverb e Gateway.
6. Execução das migrations e criação de roles/permissões.
7. Escolha entre instalação limpa ou dados demonstrativos.
8. Finalização e bloqueio do instalador.

Após concluída a instalação, reinicializações futuras executam `php artisan migrate --force --no-interaction` automaticamente de forma idempotente (nunca executa `migrate:fresh` ou seeders).

Para desativar migrations automáticas temporariamente:

```dotenv
GOGATE_AUTO_MIGRATE=false
```

## Persistência de dados e volumes

| Volume | Conteúdo |
| --- | --- |
| `postgres_data` | Dados persistentes do PostgreSQL 16 |
| `redis_data` | Persistência AOF do Redis 7 (`--appendonly yes`) |
| `admin_storage` | `installed.lock`, `database.json`, logs Laravel, backups privados (`storage/app/private/backups`) e exportações (`storage/app/private/exports`) |

## Parada e reinicialização

```bash
# Parar serviços mantendo dados e volumes
docker compose stop

# Reiniciar um serviço específico
docker compose restart admin

# Derrubar containers e rede mantendo volumes
docker compose down
```

> **Atenção:** não execute `docker compose down -v` em produção, pois a flag `-v` apaga permanentemente os volumes `postgres_data`, `redis_data` e `admin_storage`.

## Atualização da aplicação

1. Faça backup do banco antes de atualizar (veja seção abaixo).
2. Atualize o código (`git pull`).
3. Reconstrua e reinicie os containers:
   ```bash
   docker compose up -d --build
   ```
4. Acompanhe o startup do `admin` para confirmar que as migrations concluíram sem erro:
   ```bash
   docker compose logs -f admin
   ```

## Backup e recuperação

- Pela interface administrativa: **Operações → Backups** (`/backups`), com `pg_dump` assíncrono e opções de incluir/excluir `gateway_request_logs` e `audit_logs` preservando o schema.
- Restauração manual e detalhes completos: consulte [docs/OBSERVABILITY_BACKUP_EXPORTS.md](../docs/OBSERVABILITY_BACKUP_EXPORTS.md).
- Backup rápido via CLI:
  ```bash
  docker compose exec -T postgres pg_dump -U "$DB_USERNAME" "$DB_DATABASE" > backup.sql
  ```

## Logs e troubleshooting

```bash
# Logs em tempo real de todos os serviços
docker compose logs -f

# Logs de um serviço específico
docker compose logs --tail=100 admin
docker compose logs --tail=100 gateway
docker compose logs --tail=100 queue-worker
docker compose logs --tail=100 scheduler
```

Problemas comuns:
- **`.env` virou um diretório**: ocorreu porque `docker compose up` foi executado sem `.env` existente. Pare os containers (`docker compose down`), remova o diretório vazio `.env` e execute `cp .env.example .env`.
- **`admin` encerra com erro de `.env file not found`**: confirme que `.env` existe como arquivo regular na raiz do projeto.
- **`admin` encerra com erro de migration**: verifique `docker compose logs admin`, corrija o erro/credencial do PostgreSQL e reinicie o serviço.
- **Notificações/backups/exportações ficam em `queued`**: verifique se `queue-worker` está `Up` (`docker compose ps` e `docker compose logs queue-worker`).
- **Containers órfãos antigos (ex.: `gogate-env-init`)**: podem ser removidos com segurança via `docker compose up -d --remove-orphans`.

## Manutenção básica

```bash
# Verificar saúde da stack
docker compose ps

# Limpar caches do Laravel no container admin
docker compose exec admin php artisan optimize:clear

# Verificar jobs falhos na fila
docker compose exec admin php artisan queue:failed
```
