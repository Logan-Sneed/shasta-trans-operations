"""Named queries from sql/reports.sql."""
import re

from .db import ROOT

_PARTS = re.split(r"^-- name: (\w+)\n", (ROOT / "sql" / "reports.sql").read_text(encoding="utf-8"), flags=re.M)
QUERIES = dict(zip(_PARTS[1::2], (q.strip().rstrip(";") for q in _PARTS[2::2])))


def run(conn, name, as_of):
    params = {"as_of": as_of.isoformat()} if ":as_of" in QUERIES[name] else {}
    return [dict(row) for row in conn.execute(QUERIES[name], params)]


def dashboard(conn, as_of):
    return {name: run(conn, name, as_of) for name in QUERIES}
