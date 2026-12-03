#!/usr/bin/python3
import sys
import json
import re
import os
import subprocess

MYSQL = "/usr/bin/mysql"
AUTH = "/etc/mysql/debian.cnf"
CONFIG = "/etc/yazid-db-helper.json"
Q = chr(96)

def fail(message):
    print("ERROR: " + message, file=sys.stderr)
    sys.exit(1)

def run_sql(sql):
    result = subprocess.run(
        [MYSQL, "--defaults-file=" + AUTH, "--protocol=socket", "--batch", "--skip-column-names"],
        input=sql, text=True, capture_output=True, timeout=30
    )
    if result.returncode != 0:
        raise RuntimeError("MySQL operation failed")
    return result.stdout.strip()

if os.geteuid() != 0 or len(sys.argv) != 1:
    fail("Unauthorized execution")

try:
    raw = sys.stdin.read(4096)
    request = json.loads(raw)
    if not isinstance(request, dict):
        fail("Invalid request")

    with open(CONFIG, "r", encoding="utf-8") as handle:
        cfg = json.load(handle)
    parent_db = str(cfg.get("parent_db", ""))
    if not re.fullmatch(r"[A-Za-z0-9_]{1,64}", parent_db):
        fail("Invalid parent database configuration")

    action = request.get("action")
    if action == "healthcheck":
        if set(request) != {"action"}:
            fail("Invalid healthcheck fields")
        if run_sql("SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE schema_name='" + parent_db + "'") != "1":
            fail("Parent database is missing")
        if run_sql("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='" + parent_db + "' AND TABLE_NAME='yazid_bot_instances'") != "1":
            fail("Factory lifecycle table is missing")
        print("YAZID_DB_HEALTH_OK")
        sys.exit(0)

    bot_id = str(request.get("bot_id", ""))
    if not re.fullmatch(r"[1-9][0-9]{4,14}", bot_id):
        fail("Invalid bot ID")

    db = "yazid_bot_" + bot_id
    user = "yzb_" + bot_id
    account = "'" + user + "'@'localhost'"

    # A matching lifecycle row is mandatory for BOTH provisioning and deletion.
    registered = run_sql(
        "SELECT status FROM " + Q + parent_db + Q + ".yazid_bot_instances "
        "WHERE bot_id=" + bot_id + " AND db_name='" + db + "' LIMIT 1"
    )
    if action == "create" and registered != "provisioning":
        fail("Provisioning state required")
    if action == "delete" and registered != "deleting":
        fail("Deleting state required")
    if action == "rollback" and registered != "provisioning":
        fail("Provisioning rollback state required")

    if action == "create":
        if set(request) != {"action", "bot_id", "password"}:
            fail("Invalid create fields")
        password = request["password"]
        if not isinstance(password, str) or not re.fullmatch(r"[a-fA-F0-9]{64}", password):
            fail("Invalid password")

        if run_sql("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name='" + db + "'") != "0":
            fail("Database already exists")
        if run_sql("SELECT COUNT(*) FROM mysql.user WHERE user='" + user + "' AND host='localhost'") != "0":
            fail("Database user already exists")

        db_created = False
        user_created = False
        try:
            run_sql("CREATE DATABASE " + Q + db + Q + " CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")
            db_created = True
            run_sql("CREATE USER " + account + " IDENTIFIED BY '" + password + "'")
            user_created = True
            run_sql("GRANT ALL PRIVILEGES ON " + Q + db + Q + ".* TO " + account)
        except Exception:
            if user_created:
                try: run_sql("DROP USER " + account)
                except Exception: pass
            if db_created:
                try: run_sql("DROP DATABASE " + Q + db + Q)
                except Exception: pass
            raise
        print("YAZID_DB_CREATE_OK")

    elif action in ("delete", "rollback"):
        if set(request) != {"action", "bot_id"}:
            fail("Invalid delete fields")
        run_sql("DROP DATABASE IF EXISTS " + Q + db + Q)
        run_sql("DROP USER IF EXISTS " + account)
        print("YAZID_DB_DELETE_OK")
    else:
        fail("Unsupported action")
except Exception:
    fail("Database helper operation failed")
