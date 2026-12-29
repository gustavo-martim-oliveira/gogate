# Contributing to GoGate

## Architecture

GoGate uses a Go Data Plane and a Laravel/Livewire Control Plane. PostgreSQL persists configuration, Redis distributes counters and operational queues, and Reverb provides real-time events.

## Requirements

- Go compatible with `gateway/go.mod`
- PHP 8.4 and Composer
- Node.js
- PostgreSQL 16
- Redis 7
- Docker and Docker Compose

## Local setup

```bash
cp .env.example .env
docker compose up -d --build
```

Open `http://localhost:8000` and complete the multilingual installer.

For development without Docker:

```bash
cd gateway
go run ./cmd/gateway

cd ../admin
composer install
cp .env.example .env
php artisan migrate
npm install
npm run dev
php artisan serve
```

## Tests

```bash
cd gateway
go vet ./...
go test ./...
go test -race ./internal/router ./internal/server ./internal/health ./internal/proxy

cd ../admin
php artisan test
vendor/bin/pint --test
npm run build
```

## Translations

Locales are stored in `admin/lang/<locale>/`. Supported locales are `pt_BR`, `en`, and `ru`. Add every key to all three locales and use `__()` or `@lang` in user-facing Blade, Livewire, validation and JavaScript surfaces. Technical identifiers and logs must remain in English.

Run the internationalization tests after changing UI strings.

## Code conventions

- Keep changes focused and preserve the existing architecture.
- Do not commit secrets or credentials.
- Add tests for behavior changes.
- Run formatters and the smallest relevant test suite.
- Use descriptive branch names and commit messages.

## Pull requests

Create a branch, document behavior changes, include test evidence, and open a Pull Request using the repository template.
