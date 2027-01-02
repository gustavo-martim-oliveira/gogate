package router

import "testing"

func TestCompilePathPatternMatchesRouterSyntax(t *testing.T) {
	for _, test := range []struct {
		pattern string
		path    string
		want    bool
	}{
		{pattern: "/api/orders", path: "/api/orders", want: true},
		{pattern: "/api/orders", path: "/api/orders/", want: true},
		{pattern: "/api/orders", path: "/api/orders/42", want: false},
		{pattern: "/api/orders/{id}", path: "/api/orders/42", want: true},
		{pattern: "/api/orders/{id}", path: "/api/orders/42/items", want: false},
		{pattern: "/api/orders/{id}", path: "/api/orders/", want: false},
		{pattern: "/api/orders/*", path: "/api/orders/42/items", want: true},
		{pattern: "/api/orders/*", path: "/api/orders", want: true},
		{pattern: "/api/orders/*", path: "/api/other", want: false},
		{pattern: "/*", path: "/anything/at/all", want: true},
	} {
		t.Run(test.pattern+" -> "+test.path, func(t *testing.T) {
			matcher, err := CompilePathPattern(test.pattern)
			if err != nil {
				t.Fatalf("compile %q: %v", test.pattern, err)
			}
			if got := matcher.Match(test.path); got != test.want {
				t.Fatalf("Match(%q) = %t, want %t", test.path, got, test.want)
			}
		})
	}
}

func TestCompilePathPatternRejectsInvalidPatterns(t *testing.T) {
	for _, pattern := range []string{
		"",
		"   ",
		"api/orders",
		"/api/v{version}",
		"/api/prefix*",
		"/api/order*",
		"/api/orders/*/items",
		"/api/{order+id}",
		"/api/{a{b}}",
	} {
		if _, err := CompilePathPattern(pattern); err == nil {
			t.Fatalf("expected invalid pattern %q to be rejected", pattern)
		}
	}
}
