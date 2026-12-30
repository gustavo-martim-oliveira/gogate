package proxy

import (
	"context"
	"errors"
	"net"
	"net/netip"
	"testing"
	"time"
)

func TestValidateUpstreamURL(t *testing.T) {
	cases := []struct {
		name         string
		url          string
		allowPrivate bool
		wantErr      bool
	}{
		{name: "public https", url: "https://api.example.com", allowPrivate: false, wantErr: false},
		{name: "public http with port", url: "http://service.example.com:8080/v1", allowPrivate: false, wantErr: false},
		{name: "reject ftp scheme", url: "ftp://example.com", allowPrivate: false, wantErr: true},
		{name: "reject userinfo", url: "http://user:pass@example.com", allowPrivate: false, wantErr: true},
		{name: "reject localhost when private disallowed", url: "http://localhost:8081", allowPrivate: false, wantErr: true},
		{name: "allow localhost when private allowed", url: "http://localhost:8081", allowPrivate: true, wantErr: false},
		{name: "reject loopback ip when private disallowed", url: "http://127.0.0.1:8081", allowPrivate: false, wantErr: true},
		{name: "reject private ip when private disallowed", url: "http://10.0.0.15:8080", allowPrivate: false, wantErr: true},
		{name: "reject link local when private disallowed", url: "http://169.254.1.1", allowPrivate: false, wantErr: true},
		{name: "always reject cloud metadata even when private allowed", url: "http://169.254.169.254/latest/meta-data/", allowPrivate: true, wantErr: true},
		{name: "always reject gcp metadata hostname", url: "http://metadata.google.internal", allowPrivate: true, wantErr: true},
		{name: "always reject ipv4 mapped metadata", url: "http://[::ffff:169.254.169.254]", allowPrivate: true, wantErr: true},
	}

	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			_, err := ValidateUpstreamURL(tc.url, tc.allowPrivate)
			if tc.wantErr && err == nil {
				t.Fatalf("expected error for %s, got nil", tc.url)
			}
			if !tc.wantErr && err != nil {
				t.Fatalf("expected no error for %s, got %v", tc.url, err)
			}
		})
	}
}

func TestIsForbiddenIP(t *testing.T) {
	if !IsForbiddenIP(netip.MustParseAddr("100.64.0.1"), false) {
		t.Fatal("expected CGNAT ip to be forbidden when allowPrivate=false")
	}
	if !IsForbiddenIP(netip.MustParseAddr("0.0.0.0"), true) {
		t.Fatal("expected unspecified ip to always be forbidden")
	}
	if IsForbiddenIP(netip.MustParseAddr("93.184.216.34"), false) {
		t.Fatal("expected public ip to be allowed")
	}
}

func TestSafeDialerBlocksLoopbackConnect(t *testing.T) {
	ln, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		t.Fatalf("listen failed: %v", err)
	}
	defer ln.Close()

	dialer := NewSafeDialer(false, 2*time.Second)
	conn, err := dialer.DialContext(context.Background(), "tcp", ln.Addr().String())
	if conn != nil {
		_ = conn.Close()
	}
	if !errors.Is(err, ErrSSRFBlocked) {
		t.Fatalf("expected ErrSSRFBlocked when dialing loopback with allowPrivate=false, got: %v", err)
	}
}
