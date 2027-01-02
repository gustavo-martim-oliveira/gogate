package server

import (
	"net"
	"net/http"
	"net/netip"
	"strings"
)

// resolveClientIP extracts the real client IP for affinity strategies (ip_hash, consistent_hash).
//
// Security rules:
//   - If trustedProxies is empty or r.RemoteAddr is not within trustedProxies,
//     X-Forwarded-For and X-Real-IP are ignored completely to prevent spoofing.
//   - When r.RemoteAddr is a trusted proxy, X-Forwarded-For is walked from right to left,
//     skipping trusted proxy hops, and returning the first untrusted client IP.
func resolveClientIP(r *http.Request, trustedProxies []netip.Prefix) string {
	remoteIP := parseRemoteIP(r.RemoteAddr)
	if !remoteIP.IsValid() {
		return ""
	}
	if len(trustedProxies) == 0 || !isTrustedIP(remoteIP, trustedProxies) {
		return remoteIP.String()
	}

	if xff := strings.TrimSpace(r.Header.Get("X-Forwarded-For")); xff != "" {
		parts := strings.Split(xff, ",")
		var parsed []netip.Addr
		for _, part := range parts {
			candidate := strings.TrimSpace(part)
			if candidate == "" {
				continue
			}
			addr, err := netip.ParseAddr(candidate)
			if err != nil {
				// Malformed X-Forwarded-For chain; fail safe to direct remote IP.
				return remoteIP.String()
			}
			parsed = append(parsed, addr.Unmap())
		}
		for i := len(parsed) - 1; i >= 0; i-- {
			if !isTrustedIP(parsed[i], trustedProxies) {
				return parsed[i].String()
			}
		}
		if len(parsed) > 0 {
			return parsed[0].String()
		}
	}

	if xri := strings.TrimSpace(r.Header.Get("X-Real-IP")); xri != "" {
		if addr, err := netip.ParseAddr(xri); err == nil {
			return addr.Unmap().String()
		}
	}

	return remoteIP.String()
}

func parseRemoteIP(remoteAddr string) netip.Addr {
	trimmed := strings.TrimSpace(remoteAddr)
	if trimmed == "" {
		return netip.Addr{}
	}
	if host, _, err := net.SplitHostPort(trimmed); err == nil {
		trimmed = host
	}
	addr, err := netip.ParseAddr(strings.Trim(trimmed, "[]"))
	if err != nil {
		return netip.Addr{}
	}
	return addr.Unmap()
}

func isTrustedIP(addr netip.Addr, prefixes []netip.Prefix) bool {
	for _, prefix := range prefixes {
		if prefix.Contains(addr) {
			return true
		}
	}
	return false
}
