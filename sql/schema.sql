-- Shasta Trans freight operations demo. All data loaded into this schema is fictional.
PRAGMA foreign_keys = ON;

CREATE TABLE customers (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL UNIQUE
);

CREATE TABLE drivers (
  id INTEGER PRIMARY KEY,
  name TEXT NOT NULL UNIQUE,
  active INTEGER NOT NULL DEFAULT 1 CHECK (active IN (0,1))
);

CREATE TABLE vehicles (
  id INTEGER PRIMARY KEY,
  unit TEXT NOT NULL UNIQUE,
  in_service INTEGER NOT NULL DEFAULT 1 CHECK (in_service IN (0,1))
);

CREATE TABLE driver_documents (
  id INTEGER PRIMARY KEY,
  driver_id INTEGER NOT NULL REFERENCES drivers(id),
  doc_type TEXT NOT NULL CHECK (doc_type IN ('LICENSE','MEDICAL_CERT','MVR_REVIEW','PRE_EMPLOYMENT_TEST')),
  issued_on TEXT NOT NULL,
  expires_on TEXT,                       -- NULL = does not expire
  UNIQUE (driver_id, doc_type)
);

CREATE TABLE vehicle_documents (
  id INTEGER PRIMARY KEY,
  vehicle_id INTEGER NOT NULL REFERENCES vehicles(id),
  doc_type TEXT NOT NULL CHECK (doc_type IN ('ANNUAL_INSPECTION','REGISTRATION','INSURANCE')),
  issued_on TEXT NOT NULL,
  expires_on TEXT NOT NULL,
  UNIQUE (vehicle_id, doc_type)
);

-- On-duty hours per driver per day, entered for the demo (not an ELD).
CREATE TABLE duty_days (
  driver_id INTEGER NOT NULL REFERENCES drivers(id),
  day TEXT NOT NULL,
  on_duty_hours REAL NOT NULL CHECK (on_duty_hours BETWEEN 0 AND 24),
  PRIMARY KEY (driver_id, day)
);

CREATE TABLE loads (
  id INTEGER PRIMARY KEY,
  ref TEXT NOT NULL UNIQUE,
  customer_id INTEGER NOT NULL REFERENCES customers(id),
  origin TEXT NOT NULL,
  destination TEXT NOT NULL,
  miles INTEGER NOT NULL CHECK (miles > 0),
  weight_lb INTEGER NOT NULL CHECK (weight_lb > 0),
  commodity TEXT NOT NULL,
  pickup_on TEXT NOT NULL,
  due_on TEXT NOT NULL CHECK (due_on >= pickup_on),
  rate_usd REAL CHECK (rate_usd IS NULL OR rate_usd > 0),
  status TEXT NOT NULL CHECK (status IN
    ('REQUESTED','QUOTED','BOOKED','ASSIGNED','DISPATCHED','DELIVERED','INVOICED','CANCELLED')),
  driver_id INTEGER REFERENCES drivers(id),
  vehicle_id INTEGER REFERENCES vehicles(id),
  delivered_on TEXT,
  pod_ref TEXT
);
CREATE INDEX loads_status ON loads(status);

CREATE TABLE exceptions (
  id INTEGER PRIMARY KEY,
  load_id INTEGER REFERENCES loads(id),
  rule_code TEXT NOT NULL,
  severity TEXT NOT NULL CHECK (severity IN ('BLOCK','WARN')),
  message TEXT NOT NULL,
  owner_role TEXT NOT NULL,
  opened_on TEXT NOT NULL,
  due_on TEXT NOT NULL,
  escalation_level INTEGER NOT NULL DEFAULT 0,
  status TEXT NOT NULL DEFAULT 'OPEN' CHECK (status IN ('OPEN','RESOLVED','ACCEPTED')),
  resolution TEXT,
  closed_by TEXT,
  closed_on TEXT
);

CREATE TABLE invoices (
  id INTEGER PRIMARY KEY,
  load_id INTEGER NOT NULL UNIQUE REFERENCES loads(id),
  number TEXT NOT NULL UNIQUE,
  amount_usd REAL NOT NULL,
  issued_on TEXT NOT NULL,
  due_on TEXT NOT NULL
);

-- Append-only, hash-chained audit trail.
CREATE TABLE audit_events (
  id INTEGER PRIMARY KEY,
  at TEXT NOT NULL,
  actor TEXT NOT NULL,
  role TEXT NOT NULL,
  action TEXT NOT NULL,
  load_id INTEGER REFERENCES loads(id),
  detail TEXT NOT NULL,
  prev_hash TEXT NOT NULL,
  hash TEXT NOT NULL UNIQUE
);
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_events
BEGIN SELECT RAISE(ABORT, 'audit trail is append-only'); END;
CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_events
BEGIN SELECT RAISE(ABORT, 'audit trail is append-only'); END;

CREATE TABLE notifications (
  id INTEGER PRIMARY KEY,
  at TEXT NOT NULL,
  role TEXT NOT NULL,
  load_id INTEGER REFERENCES loads(id),
  message TEXT NOT NULL,
  dedupe_key TEXT UNIQUE
);

-- Outbox: written in the same transaction as the change, delivered afterwards.
CREATE TABLE webhook_outbox (
  id INTEGER PRIMARY KEY,
  event TEXT NOT NULL,
  payload TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'PENDING' CHECK (status IN ('PENDING','DELIVERED','FAILED')),
  attempts INTEGER NOT NULL DEFAULT 0,
  last_error TEXT
);
