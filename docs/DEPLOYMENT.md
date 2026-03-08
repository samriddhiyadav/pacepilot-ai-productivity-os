# Deployment Guide (PacePilot)

PacePilot requires PHP runtime, MySQL, and local Python execution support.

## Recommended Fast Deploy: Railway

1. Push repository to GitHub.
2. Create Railway app service.
3. Add MySQL service.
4. Configure environment variables from `.env.example`.
5. Import `docs/schema.sql` (+ `docs/seed.sql` if needed).
6. Ensure Python is available in runtime image/container.
7. Deploy and validate AI-assisted task/habit endpoints.

## Alternative: Render

- Deploy PHP app service.
- Attach managed MySQL.
- Provide Python runtime in build/start environment.

## Post-Deployment Checklist

- DB connectivity and migrations
- auth/session behavior over HTTPS
- task/habit/goal CRUD flows
- AI script execution path and fallback handling
