"""Local backup archives contain regular files and directories only."""

import hashlib
import json
import subprocess
import tarfile
from pathlib import Path


def run(args, **options):
    return subprocess.run(args, check=True, **options)


def digest(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def write_json(path, data):
    path.write_text(
        json.dumps(data, ensure_ascii=False, indent=2) + "\n", encoding="utf-8"
    )


def pack(target, source, roots, skip):
    with tarfile.open(target, "w:gz", compresslevel=1, dereference=True) as archive:

        def add(relative):
            if skip(relative):
                return
            path = source / relative
            if path.is_symlink() or not (path.is_dir() or path.is_file()):
                raise ValueError(f"Unsupported backup entry: {relative}")
            archive.add(path, arcname=relative.as_posix(), recursive=False)
            if path.is_dir():
                for child in sorted(path.iterdir()):
                    add(relative / child.name)

        for root in roots:
            add(Path(root))
