"""Stage exactly the frozen PNG/caption pairs in a revision-specific trainer directory."""
import argparse
import hashlib
import json
import re
import shutil
from pathlib import Path


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("cache_root", type=Path)
    args = parser.parse_args()
    export = Path(__file__).resolve().parent
    manifest = json.loads((export / "manifest.json").read_text(encoding="utf-8"))
    digest = manifest["snapshot_hash"]
    if not re.fullmatch(r"[a-f0-9]{64}", digest):
        parser.error("Invalid snapshot hash")
    work = (args.cache_root / digest).resolve()
    if work.is_relative_to(export):
        parser.error("Choose a cache directory outside the exported dataset")
    images = work / "images"
    images.mkdir(parents=True, exist_ok=True)
    pairs = {}
    for item in manifest["items"]:
        name = item["export_basename"]
        if not re.fullmatch(r"[a-zA-Z0-9_-]+", name):
            parser.error("Invalid export basename")
        for suffix, key in [(".png", "sha256"), (".txt", "caption_sha256")]:
            source = export / (name + suffix)
            if hashlib.sha256(source.read_bytes()).hexdigest() != item[key]:
                parser.error(f"Changed export file: {source.name}")
            shutil.copyfile(source, images / source.name)
        pairs[(images / (name + ".png")).as_posix()] = {"caption": (images / (name + ".txt")).read_text(encoding="utf-8")}
    (work / "pairs.json").write_text(json.dumps(pairs, ensure_ascii=False), encoding="utf-8")
    print(work.as_posix())


if __name__ == "__main__":
    main()
