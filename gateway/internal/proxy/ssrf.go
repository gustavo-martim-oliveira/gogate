package proxy

import (
	"errors"
	"fmt"
	"net"
	"net/netip"
	"net/url"
	"strings"
	"syscall"
	"time"
)

// ErrSSRFBlocked indicates an upstream target or resolved IP was rejected by SSRF policy.
var ErrSSRFBlocked = errors.New("upstream target blocked by SSRF policy")

var (
	awsMetadataIP = netip.MustParseAddr("169.254.169.254")
	ecsMetadataIP = netip.MustParseAddr("169.254.170.2")
	ec2IPv6MetaIP = netip.MustParseAddr("fd00:ec2::254")
	cgnatPrefix   = netip.MustParsePrefix("100.64.0.0/10")
)

var forbiddenHostnames = map[string]struct{}{
	"metadata.google.internal": {},
	"metadata.goog":            {},
	"metadata":                 {},
	"169.254.169.254":          {},
}

// ValidateUpstreamURL checks scheme, structure, and literal IP restrictions for an upstream URL.
func ValidateUpstreamURL(rawURL string, allowPrivate bool) (*url.URL, error) {
	parsed, err := url.ParseRequestURI(strings.TrimSpace(rawURL))
	if err != nil {
		return nil, fmt.Errorf("invalid upstream url: %w", err)
	}

	scheme := strings.ToLower(parsed.Scheme)
	if scheme != "http" && scheme != "https" {
		return nil, fmt.Errorf("%w: unsupported scheme %q", ErrSSRFBlocked, parsed.Scheme)
	}
	if parsed.User != nil {
		return nil, fmt.Errorf("%w: userinfo in upstream url is not allowed", ErrSSRFBlocked)
	}

	host := strings.ToLower(strings.TrimSpace(parsed.Hostname()))
	if host == "" {
		return nil, fmt.Errorf("%w: empty upstream host", ErrSSRFBlocked)
	}

	if _, blocked := forbiddenHostnames[host]; blocked {
		return nil, fmt.Errorf("%w: forbidden metadata hostname %q", ErrSSRFBlocked, host)
	}

	if !allowPrivate && (host == "localhost" || strings.HasSuffix(host, ".localhost")) {
		return nil, fmt.Errorf("%w: localhost upstream is forbidden", ErrSSRFBlocked)
	}

	if addr, err := netip.ParseAddr(host); err == nil {
		if IsForbiddenIP(addr, allowPrivate) {
			return nil, fmt.Errorf("%w: ip %s is not permitted", ErrSSRFBlocked, addr)
		}
	}

	return parsed, nil
}

// IsForbiddenIP evaluates whether a resolved IP address violates SSRF rules.
func IsForbiddenIP(addr netip.Addr, allowPrivate bool) bool {
	if !addr.IsValid() {
		return true
	}

	ip := addr.Unmap()

	// Cloud metadata and unspecified/multicast addresses are always blocked.
	if ip == awsMetadataIP || ip == ecsMetadataIP || ip == ec2IPv6MetaIP {
		return true
	}
	if ip.IsUnspecified() || ip.IsMulticast() {
		return true
	}

	if allowPrivate {
		return false
	}

	if ip.IsLoopback() || ip.IsPrivate() || ip.IsLinkLocalUnicast() || ip.IsLinkLocalMulticast() {
		return true
	}

	if cgnatPrefix.Contains(ip) {
		return true
	}

	return false
}

// NewSafeDialer builds a net.Dialer that validates the resolved socket IP right before connect(2),
// mitigating DNS rebinding and TOCTOU attacks.
func NewSafeDialer(allowPrivate bool, timeout time.Duration) *net.Dialer {
	return &net.Dialer{
		Timeout:   timeout,
		KeepAlive: 30 * time.Second,
		Control: func(network, address string, _ syscall.RawConn) error {
			host, _, err := net.SplitHostPort(address)
			if err != nil {
				return fmt.Errorf("%w: invalid socket address", ErrSSRFBlocked)
			}
			addr, err := netip.ParseAddr(host)
			if err != nil {
				return fmt.Errorf("%w: unparseable resolved ip", ErrSSRFBlocked)
			}
			if IsForbiddenIP(addr, allowPrivate) {
				return fmt.Errorf("%w: resolved ip %s is forbidden", ErrSSRFBlocked, addr)
			}
			return nil
		},
	}
}
