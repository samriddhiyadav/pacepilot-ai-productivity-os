# PacePilot - AI Productivity OS

[![License: MIT](https://img.shields.io/badge/License-MIT-green.svg)](./LICENSE)
[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4.svg)](#tech-stack)
[![Python](https://img.shields.io/badge/Python-3.10%2B-blue.svg)](#tech-stack)

PacePilot is a productivity platform that combines task management, habit tracking, goal planning, and AI-assisted scheduling to help users build consistent execution routines.

## Problem Statement

Productivity tools often fragment tasks, habits, and goals into disconnected workflows. Users struggle to build consistency because recommendations are static and not context-aware.

## Solution Overview

PacePilot integrates:
- task, habit, and goal modules in one system
- AI-assisted parsing/scheduling via Python scripts
- profile/settings/media workflows
- centralized dashboard visibility

## Architecture

```mermaid
graph LR
    U[User] --> UI[PHP Pages]
    UI --> APP[Core PHP Logic]
    APP --> DB[(MySQL)]
    APP --> AI[Python AI Scripts]
```

## Tech Stack

- **Frontend**: PHP-rendered UI, HTML/CSS/JS
- **Backend**: PHP (PDO, sessions)
- **AI Layer**: Python (`task_parser.py`, `scheduler.py`, `habit_engine.py`)
- **Database**: MySQL
- **Runtime**: XAMPP + Python

## Features

- Task planning and prioritization
- Habit streak and consistency support
- Goal setting and progress workflows
- AI-assisted scheduling and parsing
- Dashboard insights and settings management

## Project Structure

```text
pacepilot/
  index.php
  dashboard.php
  tasks.php
  habits.php
  goals.php
  media.php
  settings.php
  auth.php
  config.php
  ai_integration/
    task_parser.py
    scheduler.py
    habit_engine.py
  docs/
    schema.sql
    seed.sql
    DEPLOYMENT.md
    API.md
    SECURITY.md
```

## Screenshots

Add screenshots in `docs/screenshots/`:
- `home.png`
- `dashboard.png`
- `tasks.png`
- `habits-goals.png`

## Demo

- **Live URL**: `https://<your-demo-url>`
- **Demo GIF**: `docs/screenshots/demo.gif`

## Installation

1. Clone repo.
2. Copy `.env.example` to `.env` and configure values.
3. Import `docs/schema.sql` and optional `docs/seed.sql`.
4. Ensure Python runtime is installed and available via `PYTHON_BIN`.
5. Run under XAMPP and open `/pacepilot`.

## Usage

1. Authenticate user session.
2. Create tasks/habits/goals.
3. Trigger AI-backed recommendation/parse flows.
4. Track progress from dashboard and adjust settings.

## API / Integration Docs

See [docs/API.md](./docs/API.md) for internal AI script integration contract.

## Deployment Plan

Fastest deploy path:
- PHP app on **Railway** or **Render**
- Managed MySQL
- Python runtime available to app service/container

Steps: [docs/DEPLOYMENT.md](./docs/DEPLOYMENT.md)

## Security Notes

Hardening checklist: [docs/SECURITY.md](./docs/SECURITY.md)

## Future Improvements

- Add asynchronous job queue for AI workloads.
- Add integration tests for task/habit/goal workflows.
- Add request-level rate limiting and abuse protection.
- Add observability (structured logging + latency metrics).
- Add role-based access and audit trail.

## Contributing

See [CONTRIBUTING.md](./CONTRIBUTING.md).

## License

MIT License - see [LICENSE](./LICENSE).
