# Internal Integration Contract

PacePilot uses internal Python scripts via `callPythonScript()` in `config.php`.

## Scripts

- `task_parser.py`
- `scheduler.py`
- `habit_engine.py`

## Input

JSON payload passed through a temporary file path.

## Output

Each script returns JSON:

```json
{
  "status": "success",
  "data": {}
}
```

On failure, PHP returns error object with `status=error` and safe message.
