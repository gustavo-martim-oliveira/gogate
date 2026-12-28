FROM golang:1.22-alpine AS builder

WORKDIR /src

COPY gateway/go.* ./
RUN go mod download

COPY gateway/ .
RUN CGO_ENABLED=0 GOOS=linux go build -trimpath -ldflags="-s -w" -o /out/gogate-gateway ./cmd/gateway

FROM alpine:3.20

RUN apk add --no-cache ca-certificates tzdata \
    && adduser -D -g '' gogate

COPY --from=builder /out/gogate-gateway /usr/local/bin/gogate-gateway

USER gogate
EXPOSE 8080

ENTRYPOINT ["/usr/local/bin/gogate-gateway"]
