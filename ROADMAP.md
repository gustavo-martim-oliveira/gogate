# GoGate Roadmap

Versão atual: **0.9.0**

**GoGate — Open Source API Gateway & Load Balancer**

Uma solução open source para gerenciamento, proteção, roteamento e distribuição de tráfego entre APIs, utilizando Golang no Data Plane e Laravel no Control Plane.

Estados: **Concluído**, **Em andamento** e **Planejado**.

## Prioridades máximas — Próximas implementações

- [ ] **Prioridade crítica — Segurança do Failover e Retry por Idempotência**: Implementar uma política segura de repetição de requisições durante o failover, considerando os métodos HTTP e o risco de execução duplicada de operações. Métodos não idempotentes, especialmente POST e PATCH, não devem ser repetidos automaticamente após o início do envio da requisição, salvo quando houver uma configuração explícita ou mecanismo confiável de idempotência, como `Idempotency-Key`, com suporte à deduplicação no serviço de destino. Diferenciar falhas anteriores ao envio de falhas ocorridas após o envio e registrar as decisões de retry nos logs.

- [ ] **Prioridade alta — Seleção de API Keys autorizadas por Upstream e rota**: Permitir selecionar quais API Keys, vinculadas aos API Clients cadastrados, estão autorizadas a acessar cada Upstream ou rota. A configuração deve ser opcional: quando a proteção por API Key estiver habilitada e nenhuma chave específica for selecionada, todas as API Keys válidas e ativas devem ser aceitas. Quando houver seleção, somente as chaves explicitamente autorizadas poderão acessar o recurso. Exibir no painel administrativo os clientes e as credenciais autorizadas, sem revelar os segredos completos.

---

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
- [x] **Concluído**: Inicialização Docker com criação manual de `.env`, migrations automáticas pós-instalação e documentação operacional completa da stack (`docker/README.md`).

## Fase 2 — Segurança e controle de tráfego

- [x] **Concluído**: API Clients e API Keys.
- [x] **Concluído**: Proteção opcional por Upstream.
- [x] **Concluído**: Proteção opcional individual por rota.
- [x] **Concluído**: Herança da proteção do Upstream sobre a rota.
- [x] **Concluído**: API Key via `X-API-Key` ou `Authorization: Bearer`.
- [x] **Concluído**: Rate Limiting distribuído Redis.
- [x] **Concluído**: Logs de auditoria administrativos.
- [x] **Concluído**: ACL granular com Spatie Permissions em rotas, Livewire, Blade e canais de broadcasting (incluindo correção do bypass `is_admin` para roles restritas).
- [x] **Concluído**: Proteção contra SSRF e validação de DNS no proxy.
- [x] **Concluído**: Controle de métodos HTTP por rota.
- [x] **Concluído**: Identificação do API Client autenticado no contexto interno do Go.
- [x] **Concluído**: Permissões granulares por API Client.
- [x] **Concluído**: Métricas de consumo por cliente.
- [x] **Concluído**: Políticas avançadas de acesso por método, path e ambiente.
- [ ] **Pendente de completude**: Seleção opcional de API Keys específicas por Upstream/rota; sem seleção, a regra deve aceitar todas as chaves válidas e ativas.

## Fase 3 — Load Balancing e disponibilidade

- [x] **Concluído**: Múltiplos targets por Upstream.
- [x] **Concluído**: Gerenciamento individual de estado, edição e verificação manual de targets.
- [x] **Concluído**: Rate Limiting individual por target com Redis.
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
- [x] **Concluído**: Estabilização de Targets recuperados por sucessos consecutivos e janela de recuperação.
- [ ] **Pendente de implementação**: Reintegração gradual real, com aumento progressivo da participação/peso do Target recuperado no tráfego.
- [x] **Concluído**: Bloqueio de retry em métodos não idempotentes, salvo configuração ou `Idempotency-Key`.
- [x] **Concluído**: Afinidade confiável atrás de proxies configuráveis (trusted proxies para X-Forwarded-For/X-Real-IP), incluindo configuração visual no Admin.
- [x] **Concluído**: Seleção e persistência administrativa das estratégias Immediate, Gradual e Manual, com propagação ao Gateway.
- [x] **Concluído**: Ação administrativa de reintegração explícita para o modo Manual.
- [ ] **Pendente de validação**: Testes end-to-end das três estratégias; o modo Gradual ainda precisa de ramp-up real de tráfego.
- [x] **Concluído**: Métricas individuais por target com requisições, sucesso, erro, latência, timeouts, falhas de conexão e failovers.


## Fase 4 — Observabilidade

- [x] **Concluído**: Dashboard administrativo.
- [x] **Concluído**: Atualização automática da Dashboard por polling Livewire com intervalo controlado.
- [x] **Concluído**: Notificações administrativas Toastr para sucesso, erro e feedback de sessão.
- [x] **Concluído**: Métricas Prometheus no endpoint `/metrics`.
- [x] **Concluído**: `X-Request-ID` e logs estruturados JSON no Gateway.
- [x] **Concluído**: Histórico de requisições via Redis e scheduler Laravel.
- [x] **Concluído**: Incidentes e eventos operacionais.
- [x] **Concluído**: Interface Gateway Request Logs com filtros, indicadores e agregações reais.
- [x] **Concluído**: Broadcasting de operações e incidentes.
- [x] **Concluído**: Eventos Redis para health, circuit breaker e failover.
- [x] **Concluído**: Métricas agregadas por hora por Target no PostgreSQL com P50/P95/P99.
- [x] **Concluído**: Dashboard com filtros por período, Upstream, rota, Target e status HTTP.
- [x] **Concluído**: Gráficos reais de tráfego, status HTTP e distribuição por Target.
- [x] **Concluído**: Retenção configurável de logs e métricas agregadas.
- [x] **Concluído**: Prometheus `/metrics` estendido (histograma de latência, classes HTTP, conexões ativas, rate limits e autenticação opcional).
- [x] **Concluído**: Integração assíncrona com Slack (`Go -> Laravel -> Queue -> Slack`) com criptografia, anti-flood, deduplicação e retry.
- [x] **Concluído**: Backups PostgreSQL (`pg_dump`) com seleção de logs preservando schema e download autorizado.
- [x] **Concluído**: Exportação filtrada assíncrona em CSV/JSON para Request Logs, Audit Logs e Rotas.
- [ ] **Em andamento**: Exportadores nativos OpenTelemetry (OTLP traces/logs) no Data Plane Go.
- [ ] **Planejado**: Histórico visual completo de disponibilidade por Target.
- [ ] **Planejado**: Taxa de erros e alertas configuráveis.
- [ ] **Planejado**: Exportação e análise externa das métricas.

## Fase 5 — Estabilidade e comunidade

- [x] **Concluído**: Testes unitários adicionais para métricas, Health Check, Circuit Breaker e snapshots.
- [x] **Concluído**: Testes de concorrência e Race Detector em componentes sensíveis do Go.
- [ ] **Planejado**: Testes de integração isolados do Docker, incluindo propagação de failback e trusted proxies.
- [ ] **Planejado**: Testes de carga com evidência de throughput, CPU, memória e Redis.
- [ ] **Planejado**: Guia completo de desenvolvimento.
- [ ] **Planejado**: Guia de contribuição.
- [ ] **Planejado**: Exemplos de configuração adicionais.
- [ ] **Planejado**: Primeira versão pública estável.
- [ ] **Planejado**: Processo formal de releases e changelogs.

## Fase 6 — Internacionalização e comunidade

- [x] **Concluído**: Idiomas pt_BR, en e ru.
- [x] **Concluído**: Primeira etapa do instalador dedicada à seleção de idioma.
- [x] **Concluído**: Persistência global temporária/permanente e preferência individual por usuário.
- [x] **Concluído**: Seletor de idioma no painel administrativo e na autenticação.
- [x] **Concluído**: Middleware central de resolução de locale.
- [x] **Concluído**: Traduções nativas do Laravel por domínio.
- [x] **Concluído**: Testes de locales, UTF-8, cirílico e preferência de usuário.
- [x] **Concluído**: Guia CONTRIBUTING e arquivos de suporte da comunidade.
- [x] **Concluído**: Templates GitHub de bugs, funcionalidades e Pull Requests.
- [ ] **Planejado**: Cobertura integral de todas as telas administrativas em tradução por domínio.
- [ ] **Planejado**: Auditoria automática e contínua de textos fixos.
- [ ] **Planejado**: Licença pública escolhida e autorizada pelo responsável.
