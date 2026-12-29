# GoGate Roadmap

Versão atual: **0.4.0**

**GoGate — Open Source API Gateway & Load Balancer**

Uma solução open source para gerenciamento, proteção, roteamento e distribuição de tráfego entre APIs, utilizando Golang no Data Plane e Laravel no Control Plane.

Estados: **Concluído**, **Em andamento** e **Planejado**.

## Fase 1 — Fundação e arquitetura

- [x] **Concluído**: Gateway HTTP em Go.
- [x] **Concluído**: Reverse Proxy HTTP com reescrita de path e remoção de headers hop-by-hop.
- [x] **Concluído**: Rotas exatas, parâmetros nomeados e curingas finais `/*`.
- [x] **Concluído**: Snapshot thread-safe com atualização dinâmica sem reiniciar o Gateway.
- [x] **Concluído**: Laravel 13 + Livewire 4 no Control Plane.
- [x] **Concluído**: PostgreSQL como banco do Control Plane.
- [x] **Concluído**: Redis para rate limiting, filas auxiliares e eventos operacionais.
- [x] **Concluído**: Laravel Reverb para broadcasting.
- [x] **Concluído**: Docker Compose para os serviços da plataforma.
- [x] **Concluído**: Serviço HTTP mock em Go para testes locais.
- [x] **Concluído**: Instalador web inicial com estado persistente e bloqueio pós-instalação.
- [ ] **Em andamento**: Inicialização Docker automática e documentação operacional da stack.

## Fase 2 — Segurança e controle de tráfego

- [x] **Concluído**: API Clients e API Keys.
- [x] **Concluído**: Proteção opcional por Upstream.
- [x] **Concluído**: Proteção opcional individual por rota.
- [x] **Concluído**: Herança da proteção do Upstream sobre a rota.
- [x] **Concluído**: API Key via `X-API-Key` ou `Authorization: Bearer`.
- [x] **Concluído**: Rate Limiting distribuído Redis.
- [x] **Concluído**: Logs de auditoria administrativos.
- [x] **Concluído**: Proteção contra SSRF e validação de DNS no proxy.
- [x] **Concluído**: Controle de métodos HTTP por rota.
- [x] **Concluído**: Identificação do API Client autenticado no contexto interno do Go.
- [ ] **Planejado**: Permissões granulares por API Client.
- [ ] **Planejado**: Métricas de consumo por cliente.
- [ ] **Planejado**: Políticas avançadas de acesso por método, path e ambiente.

## Fase 3 — Load Balancing e disponibilidade

- [x] **Concluído**: Múltiplos targets por Upstream.
- [x] **Concluído**: Peso por target.
- [x] **Concluído**: Prioridade por target.
- [x] **Concluído**: Seleção ponderada com Round Robin.
- [x] **Concluído**: Weighted Round Robin.
- [x] **Concluído**: Least Connections com contadores concorrentes.
- [x] **Concluído**: Random e Weighted Random.
- [x] **Concluído**: IP Hash por endereço normalizado.
- [x] **Concluído**: Consistent Hash com anel virtual.
- [x] **Concluído**: Health Checks periódicos por target.
- [x] **Concluído**: Circuit Breaker com estados CLOSED, OPEN, HALF_OPEN.
- [x] **Concluído**: Failover entre targets healthy.
- [x] **Concluído**: Estados HEALTHY, UNHEALTHY e RECOVERING.
- [x] **Concluído**: Recuperação gradual com sucessos consecutivos.
- [x] **Concluído**: Bloqueio de retry em métodos não idempotentes, salvo configuração ou `Idempotency-Key`.
- [ ] **Planejado**: Resolver afinidade confiável quando o Gateway ficar atrás de proxies configuráveis.
- [ ] **Planejado**: Estratégias explícitas de failback.
- [ ] **Planejado**: Métricas individuais por target e histórico de disponibilidade.


## Fase 4 — Observabilidade

- [x] **Concluído**: Dashboard administrativo.
- [x] **Concluído**: Métricas Prometheus no endpoint `/metrics`.
- [x] **Concluído**: `X-Request-ID` e logs estruturados JSON no Gateway.
- [x] **Concluído**: Histórico de requisições via Redis e scheduler Laravel.
- [x] **Concluído**: Incidentes e eventos operacionais.
- [x] **Concluído**: Interface Gateway Request Logs com filtros, indicadores e agregações reais.
- [x] **Concluído**: Broadcasting de operações e incidentes.
- [x] **Concluído**: Eventos Redis para health, circuit breaker e failover.
- [ ] **Em andamento**: Cobrir e consolidar a ingestão completa de logs e métricas no Laravel.
- [ ] **Planejado**: Gráficos de tráfego por rota.
- [ ] **Planejado**: Distribuição de requisições por target.
- [ ] **Planejado**: Latência individual e percentis.
- [ ] **Planejado**: Histórico de disponibilidade.
- [ ] **Planejado**: Taxa de erros e alertas configuráveis.
- [ ] **Planejado**: Exportação e análise externa das métricas.

## Fase 5 — Estabilidade e comunidade

- [ ] **Planejado**: Testes unitários mais abrangentes.
- [ ] **Planejado**: Testes de integração isolados do Docker.
- [ ] **Planejado**: Testes de concorrência.
- [ ] **Planejado**: Testes de carga.
- [ ] **Planejado**: Guia completo de desenvolvimento.
- [ ] **Planejado**: Guia de contribuição.
- [ ] **Planejado**: Exemplos de configuração adicionais.
- [ ] **Planejado**: Primeira versão pública estável.
- [ ] **Planejado**: Processo formal de releases e changelogs.
