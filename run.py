"""Start the demo:  python run.py   (then open the printed address)"""
import argparse
import tempfile
import threading
from datetime import date
from pathlib import Path

from app import seed, access
from app.api import App

parser = argparse.ArgumentParser(description="Freight operations demo (fictional data)")
parser.add_argument("--port", type=int, default=8000)
parser.add_argument("--db", type=Path, help="database file to create or reuse (default: a fresh temporary one)")
parser.add_argument("--as-of", type=date.fromisoformat, default=date.today(), help="demo date, YYYY-MM-DD")
args = parser.parse_args()

db_path = args.db or Path(tempfile.mkdtemp(prefix="freight-demo-")) / "demo.sqlite"
if not db_path.exists():
    seed.build(db_path, args.as_of)
passwords = access.credentials()
app = App(db_path, args.as_of, args.port, passwords=passwords)
print("Local test accounts | passwords change each time the server starts")
for user, password in passwords.items():
    print(f"{user:12} {password}", flush=True)
del passwords, password
print(f"Freight operations demo: {app.url}   (fictional data, demo date {args.as_of}, Ctrl+C to stop)", flush=True)
# Deliver any queued events to the local receiver once the server is listening.
threading.Thread(target=app.flush_webhooks, daemon=True).start()
try:
    app.serve_forever()
except KeyboardInterrupt:
    pass
