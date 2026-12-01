# BenchLab

Compare model-generated SQL queries and Python scripts through the task library, with per-case scoring and measured model usage.

## MTPLX

Start MTPLX with `mtplx serve --host 127.0.0.1 --port 8801`, then choose **MTPLX** in **New benchmark** and select a model from its catalog. Do not use port 8000: Laravel Herd serves BenchLab there, so `/v1/models` returns an HTML 404 instead of a model list.

Set `BENCH_MTPLX_URL` (default `http://127.0.0.1:8801/v1`) and, if required, `BENCH_MTPLX_KEY` in `.env`. If the server binds localhost without authentication, leave the key blank. `BENCH_MTPLX_TIMEOUT` defaults to 180 seconds and `BENCH_MTPLX_MAX_TOKENS` to 4096. Restart queue workers after configuration changes. The model picker supports refreshing the catalog and reports connection, authentication, and wrong-port (non-JSON response) errors.

For oMLX, set `BENCH_OMLX_URL` to the API address shown by the oMLX app (default `http://127.0.0.1:8800/v1` for the CLI; the desktop app may use a different port such as 12341). Both model pickers show "No models available" until their server is running and reachable at the configured URL.

## Python coding benchmarks

The library includes dependency build scheduling (cycles, duplicate edges, zero-duration tasks), concurrent interval analysis (half-open boundaries and disjoint peaks), and an idempotent transfer ledger (retries, rejected transfers, exact integer arithmetic). Each task has six independently specified fixtures. SQL also includes purchase sessionization and internal room availability.

On **macOS with Laravel Herd**, Python benchmarks use the built-in `/usr/bin/sandbox-exec` automatically. Docker is not required. Set `BENCH_PYTHON` to an absolute Python 3.11+ executable, for example:

```dotenv
BENCH_PYTHON=/opt/homebrew/bin/python3.12
BENCH_PYTHON_SANDBOX=native
```

Restart `php artisan dev` or any long-running queue listeners after changing environment variables. Choose a Python task and a model (or **Reference solution**) from **New benchmark**.

Each script reads JSON from stdin and prints one JSON value. The macOS sandbox allows reading Python/system libraries and a fresh temporary working directory; it denies network access, subprocess creation, and access to project files or other user files. CPU time, wall time, file output size, and open descriptors are limited. This native backend does not provide Docker's hard container memory limit. Expected answers stay in Laravel.

On other platforms, the optional Docker backend (`BENCH_PYTHON_SANDBOX=docker`) uses `BENCH_DOCKER=docker` and `BENCH_PYTHON_IMAGE=python:3.12-alpine`. Start Docker and run `docker pull python:3.12-alpine` once. Containers have no network or host mounts, a read-only root, an unprivileged user, dropped capabilities, and CPU, memory, process, output, and execution limits. Neither backend falls back to unrestricted execution.

Queue reservations automatically stay at least 30 seconds longer than the benchmark worker timeout (currently 260 seconds by default, with a 290-second reservation). Increasing `BENCH_OMLX_TIMEOUT`, `BENCH_OLLAMA_TIMEOUT`, or `BENCH_MTPLX_TIMEOUT` also increases both budgets. Refresh cached configuration and restart workers after changes. This prevents a second worker from reclaiming a model request that is still running.

## SWE-bench style patch tasks

Two tasks (`Retry helper off-by-one` and `Cart total ignores quantity`) present a tiny repository and an issue description. The model returns a unified diff; the runner applies it in the same sandbox used for Python tasks and runs a hidden `unittest` module, scoring one check per test. The hidden tests are never included in the prompt.

Patches are restricted to relative repository paths (no traversal, absolute paths, test files, oversized files, or more than 16 files), and hunks must match the original source exactly. Use **Reference solution** to evaluate the repository-owned reference diff without a provider. Model output is otherwise generated exactly like SQL and Python tasks. `BENCH_SWE_TIMEOUT` (default 60 seconds) bounds patch application plus test execution; queue reservations grow with it automatically.

Run the trusted patch-applier tests with `composer test:python`, or the full suite with `composer test`. Model-generated patches are always run through the native macOS sandbox or Docker — never with the trusted plain mode.

## Development checks

SQL evaluation requires Python **3.11+** configured through `BENCH_PYTHON`. The native Python backend uses the same executable; optional containers use their own runtime.

```sh
composer test
# Run the trusted runner/reference tests separately (no Docker required):
composer test:python
```

The local tests execute repository-owned, fixed scripts. On macOS they also exercise the real native sandbox and verify file, network, and subprocess restrictions. PHP integration tests mock the optional Docker backend and run all Python and patch references through the actual macOS sandbox. Never invoke the runner without `--native` for model-generated code outside a container.
