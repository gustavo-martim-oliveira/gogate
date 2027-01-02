package server

import (
	"net/http"
	"strconv"
	"strings"

	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/controlplane"
	"github.com/gustavo-martim-oliveira/gogate/gateway/internal/router"
)

type authorizationError struct {
	statusCode int
	code       string
	message    string
}

// authorizeClient applies the optional restrictive policy of the authenticated API client.
//
// Precedence (all checks are cumulative AND gates, never overrides):
//  1. Route resolution and route/upstream HTTP method restrictions (router).
//  2. API key authentication and inherited upstream/route protection.
//  3. API client access policy (this function).
//  4. Route and target rate limiting.
//
// An absent or inactive policy preserves legacy behavior. An explicitly configured
// policy is restrictive: every configured dimension must allow the request.
// Missing snapshot or invalid policy configuration fails closed.
func authorizeClient(match router.MatchResult, r *http.Request, snapshot *controlplane.Snapshot) *authorizationError {
	identity, ok := APIClientFromContext(r.Context())
	if !ok {
		return nil
	}
	if snapshot == nil {
		return &authorizationError{
			statusCode: http.StatusServiceUnavailable,
			code:       "authorization_unavailable",
			message:    "API client authorization is temporarily unavailable",
		}
	}
	policy, ok := snapshot.ClientPolicies[identity.ID]
	if !ok || !policy.IsActive {
		return nil
	}

	if policy.AllowedUpstreamIDs != nil {
		upstreamID, err := strconv.ParseInt(match.Route.UpstreamID, 10, 64)
		if err != nil {
			return clientPolicyDenied()
		}
		if _, allowed := policy.AllowedUpstreamIDs[upstreamID]; !allowed {
			return clientPolicyDenied()
		}
	}
	if policy.AllowedRouteIDs != nil {
		routeID, err := strconv.ParseInt(match.Route.ID, 10, 64)
		if err != nil {
			return clientPolicyDenied()
		}
		if _, allowed := policy.AllowedRouteIDs[routeID]; !allowed {
			return clientPolicyDenied()
		}
	}
	if policy.AllowedMethods != nil {
		if _, allowed := policy.AllowedMethods[strings.ToUpper(strings.TrimSpace(r.Method))]; !allowed {
			return clientPolicyDenied()
		}
	}
	if policy.AllowedPathMatchers != nil {
		allowed := false
		for _, matcher := range policy.AllowedPathMatchers {
			if matcher.Match(r.URL.Path) {
				allowed = true
				break
			}
		}
		if !allowed {
			return clientPolicyDenied()
		}
	}

	return nil
}

func clientPolicyDenied() *authorizationError {
	return &authorizationError{
		statusCode: http.StatusForbidden,
		code:       "client_policy_denied",
		message:    "Access denied by API client policy",
	}
}
