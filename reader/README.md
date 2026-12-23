# Paper reader

Reads a photo of a driver's paper, or of a trip's بوجر, with an AI provider and checks every value with Pydantic.
Laravel's queue runs it (`app/Drivers/Reading/PythonPaperReader.php`): one JSON request on
standard input, one JSON answer on standard output, no port and no service of its own. Why:
`docs/adr/0010-reading-drivers-papers.md`.

- `papers.py`: the papers we read, field by field (Pydantic models), and the checks.
- `providers.py`: who reads the photo. Add a provider there; nothing else changes.

```sh
python3 -m venv /tmp/reader && /tmp/reader/bin/pip install -r reader/requirements.txt pytest
cd reader && /tmp/reader/bin/python -m pytest
```

Never put a real paper or its values in a test: they are people's identity documents.
