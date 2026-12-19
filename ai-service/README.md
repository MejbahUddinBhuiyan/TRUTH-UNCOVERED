# Duplicate Report AI Service (FastAPI)

Private, server-to-server service. Never expose it to browsers or the internet.

## Setup (PowerShell, from `ai-service/`)
```powershell
py -3.12 -m venv .venv          # use `py -3.13` if 3.12 is not installed
.\.venv\Scripts\Activate.ps1
python -m pip install --upgrade pip
pip install torch --index-url https://download.pytorch.org/whl/cpu
pip install -r requirements-dev.txt
Copy-Item .env.example .env      # then edit INTERNAL_API_KEY
python scripts\pin_model.py      # prints MODEL_REVISION=<hash>; paste it into .env
```

### Existing Windows environment

`requirements.txt` pins `regex==2026.11.9` on Windows only. This version imports
and runs with the existing Sentence Transformer model; the `2026.12.10` binary
was blocked by Windows Smart App Control. Keep Windows security enabled.

To apply only this pin to an existing environment, run from `ai-service/`:

```powershell
.\.venv\Scripts\python.exe -m pip install --no-deps "regex==2026.11.9"
.\.venv\Scripts\python.exe -m pip check
```

The targeted command preserves all other installed dependency versions. It does
not require recreating the environment or downloading the model. New runtime and
development installs both inherit the Windows pin from `requirements.txt`.

## Run
```powershell
uvicorn app.main:app --host 127.0.0.1 --port 8001
```
First start downloads the model once (a few hundred MB) into `.cache/models` (git-ignored). After that inference is fully local.
Check: `http://127.0.0.1:8001/health`, `/ready` (wait for `ready`), `/docs`.

## Tests
```powershell
python -m pytest -v                        # fast tests (mocked embeddings)
python -m pytest tests\test_api.py -v      # one file
python -m pytest --cov=app --cov-report=term-missing
$env:RUN_MODEL_TESTS="1"; python -m pytest tests\test_real_model.py -v   # real model, downloads once
ruff check app tests scripts
```
## Evaluation
```powershell
python scripts\build_dataset.py            # regenerates data\eval_pairs.jsonl (fictional)
python scripts\evaluate.py --sweep-floor   # real metrics -> ..\docs\duplicate-detector\results\eval_model.json
```
`--embedder hashing` is a smoke test only (word overlap, not AI quality).
