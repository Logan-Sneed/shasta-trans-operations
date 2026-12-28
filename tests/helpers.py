import tempfile
import shutil
import atexit
from datetime import date, timedelta
from pathlib import Path

from app import db, seed

AS_OF = date(2030, 6, 8)
OPS = ("Test Manager", "Operations Manager")


def day(offset):
    return (AS_OF + timedelta(days=offset)).isoformat()


# Every test receives its own file. Build the same fixture once per process.
_template = tempfile.TemporaryDirectory()
atexit.register(_template.cleanup)
_fixture = Path(_template.name) / "seed.sqlite"


def fresh():
    directory = tempfile.TemporaryDirectory()
    path = Path(directory.name) / "t.sqlite"
    if not _fixture.exists():
        seed.build(_fixture, AS_OF)
    shutil.copyfile(_fixture, path)
    return directory, path, db.connect(path)


def quote_request(**overrides):
    data = {"customer": "Northgate Supply", "origin": "St. Louis, MO", "destination": "Tulsa, OK",
            "miles": 400, "weight_lb": 30000, "commodity": "Dry goods", "pickup_on": day(20), "due_on": day(21)}
    data.update(overrides)
    return data
