"""python -m sarh_reader < request.json > answer.json

Request: {"paper", "photo", "media_type", "provider", "model", "timeout"}
Answer:  {"ok": true, "found", "values", "problems", "model", "input_tokens", "output_tokens"}
     or  {"ok": false, "reason", "retry"}

Only the answer goes to standard output. Values from a paper are never printed anywhere else.
"""

import json
import sys
from pathlib import Path

from .papers import PAPERS, check, written
from .providers import PROVIDERS, Provider, ReadingFailed


def answer(request: dict, provider: Provider | None = None) -> dict:
    paper = PAPERS[request["paper"]]
    provider = provider or PROVIDERS[request["provider"]](request["model"], float(request["timeout"]))
    try:
        reading = provider.read(Path(request["photo"]), request["media_type"], written(paper), str(paper.__doc__))
    except ReadingFailed as error:
        return {"ok": False, "reason": error.reason, "retry": error.retry}

    values, problems = check(paper, reading.answer)
    return {
        "ok": True,
        "found": bool(getattr(reading.answer, "is_this_paper")) and any(values.values()),
        "values": values,
        "problems": problems,
        "model": reading.model,
        "input_tokens": reading.input_tokens,
        "output_tokens": reading.output_tokens,
    }


def main() -> None:
    if "--check" in sys.argv:  # the image's smoke test: everything imports, and every model builds
        print(json.dumps({"papers": {name: len(written(paper).model_json_schema()["properties"]) for name, paper in PAPERS.items()}}))
        return
    sys.stdout.reconfigure(encoding="utf-8")
    print(json.dumps(answer(json.loads(sys.stdin.buffer.read())), ensure_ascii=False))


if __name__ == "__main__":
    main()
