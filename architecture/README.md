# Architecture Notes

## Modules

- UI pages: task/habit/goal/dashboard/settings/media
- Config and security/session controls in `config.php`
- AI execution through Python scripts in `ai_integration/`

## Data Flow

1. User action from PHP page
2. Business logic writes/reads MySQL
3. Optional AI script invoked through `callPythonScript()`
4. Result rendered to UI and persisted where needed

## Scaling Notes

- Move AI execution to queue/worker for long-running tasks.
- Add service layer for shared module logic.
- Add monitoring for script latency and error rate.
