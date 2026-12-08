"""Provision or restore only the managed Reverb settings under the Staging deployment lock."""
import argparse
import datetime
import fcntl
import os
from pathlib import Path
import re
import secrets
import tempfile

SETTINGS = {
    "BROADCAST_CONNECTION": "reverb",
    "REVERB_SERVER_HOST": "0.0.0.0",
    "REVERB_SERVER_PORT": "8080",
    "REVERB_HOST": "reverb",
    "REVERB_PORT": "8080",
    "REVERB_SCHEME": "http",
}
CREDENTIALS = {"REVERB_APP_ID": 12, "REVERB_APP_KEY": 16, "REVERB_APP_SECRET": 32}
MANAGED = set(SETTINGS) | set(CREDENTIALS)
ASSIGN = re.compile(rb"^\s*(?:export[ \t]+)?([A-Za-z_][A-Za-z_0-9]*)[ \t]*=")


def split_settings(content):
    keep, settings = [], {}
    for line in content.splitlines(keepends=True):
        match = ASSIGN.match(line)
        key = match[1].decode() if match else None
        if key in MANAGED:
            if key in settings:
                raise SystemExit(f"Duplicate managed variable {key}. Resolve before provisioning.")
            settings[key] = line
        else:
            keep.append(line)
    return b"".join(keep), settings


def provision(existing):
    values = {}
    for key in CREDENTIALS:
        if key in existing:
            raw = existing[key].split(b"=", 1)[1].strip()
            if raw not in (b"", b"''", b'""'):
                values[key] = raw
    if values and values.keys() != CREDENTIALS.keys():
        raise SystemExit("Partial credentials. Reconcile with the Staging secret store first.")
    if values and any(not re.fullmatch(rb"[A-Za-z0-9_-]+", v) for v in values.values()):
        raise SystemExit("Existing credential format requires manual review. No values changed.")
    if not values:
        values = {k: secrets.token_hex(n).encode() for k, n in CREDENTIALS.items()}
    for key, value in SETTINGS.items():
        values[key] = value.encode()
    return {key: key.encode() + b"=" + value + b"\n" for key, value in values.items()}


def update(directory, restore):
    env = directory / ".env"
    if env.is_symlink() or not env.is_file():
        raise SystemExit("Expected a regular Staging .env file.")
    os.umask(0o077)
    with (directory / ".deploy.lock").open("a") as lock:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        current = env.read_bytes()
        keep, existing = split_settings(current)
        desired = split_settings(restore.read_bytes())[1] if restore else provision(existing)
        if existing == desired:
            print("Managed settings already match.")
            return
        backup_dir = directory / "backups"
        backup_dir.mkdir(mode=0o700, exist_ok=True)
        stamp = datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")
        with tempfile.NamedTemporaryFile(prefix=f"pre-reverb-{stamp}-", dir=backup_dir, delete=False) as backup:
            backup.write(current)
            backup.flush()
            os.fsync(backup.fileno())
        stat = env.stat()
        with tempfile.NamedTemporaryFile(dir=directory, delete=False) as temp:
            path = Path(temp.name)
        try:
            with path.open("wb") as target:
                target.write(keep)
                if keep and not keep.endswith(b"\n"):
                    target.write(b"\n")
                for line in desired.values():
                    target.write(line.rstrip(b"\r\n") + b"\n")
                os.fchown(target.fileno(), stat.st_uid, stat.st_gid)
                target.flush()
                os.fsync(target.fileno())
            os.replace(path, env)
        finally:
            path.unlink(missing_ok=True)
        print(f"Private backup: {backup.name}")


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--restore-managed-from", type=Path)
    args = parser.parse_args()
    update(Path("/opt/royal-travel/staging"), args.restore_managed_from)
