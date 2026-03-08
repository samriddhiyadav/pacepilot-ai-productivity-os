# Security Checklist

## Existing Risks

- Hardcoded secrets/paths were present in config.
- AI script execution path can be abused without validation.
- Debug settings can leak internals if enabled in production.

## Required Hardening

1. Keep all secrets in environment variables.
2. Restrict and validate script names for execution.
3. Enforce CSRF validation on mutating requests.
4. Add request throttling and input validation.
5. Keep verbose errors in logs only.

## Production Practices

- HTTPS-only deployment
- least-privilege DB account
- centralized logs + alerting for AI script failures
