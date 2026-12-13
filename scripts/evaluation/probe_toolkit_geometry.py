"""Run the pinned loader's original bucket implementation on a deterministic image metadata batch."""

import argparse
import ast
import hashlib
import json
import math
import random
import runpy
from pathlib import Path
from types import SimpleNamespace
from typing import Dict, List
import numpy as np


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("upstream", type=Path)
    parser.add_argument("output", type=Path)
    args = parser.parse_args()
    root = args.upstream / "toolkit"
    expected = {
        "buckets.py": "0c690491050606fd0c3692f8b1bdb3cf20aba2f53de747358afdb656c185372f",
        "dataloader_mixins.py": "ac148860aaa8402b0c470487ed5741c70dbc751ecb66828ade2687e6e80aaa63",
    }
    for name, digest in expected.items():
        if hashlib.sha256((root / name).read_bytes()).hexdigest() != digest:
            raise ValueError(f"Unexpected trainer source: {name}")
    # Execute the original classes without loading unrelated audio encoders / diffusion weights.
    env = dict(
        runpy.run_path(str(root / "buckets.py")),
        np=np,
        math=math,
        random=random,
        List=List,
        Dict=Dict,
    )
    tree = ast.parse((root / "dataloader_mixins.py").read_text())
    tree.body = [
        node
        for node in tree.body
        if isinstance(node, ast.ClassDef) and node.name in {"Bucket", "BucketsMixin"}
    ]
    exec(compile(tree, "toolkit/dataloader_mixins.py", "exec"), env)
    sizes = [
        (480, 480),
        (512, 512),
        (913, 601),
        (601, 913),
        (481, 480),
        (19, 71),
        (960, 640),
        (16, 5000),
    ]
    n = len(sizes)
    cfg = SimpleNamespace(
        resolution=512, bucket_tolerance=16, square_crop=False, scale=1, random_crop=False
    )
    loader = env["BucketsMixin"]()
    loader.dataset_config = cfg
    loader.batch_size = 1
    loader.is_video = False
    loader.epoch_num = 0
    loader.file_list = SimpleNamespace(
        sources=[{"dataset_config": cfg}],
        order=np.arange(n),
        src=np.zeros(n, dtype=int),
        is_audio=np.zeros(n, dtype=bool),
        width=np.array([w for w, h in sizes]),
        height=np.array([h for w, h in sizes]),
        geometry=None,
    )
    loader.setup_buckets(quiet=True)
    args.output.write_text(
        json.dumps(
            [
                {"source": size, "geometry": row}
                for size, row in zip(sizes, loader.file_list.geometry.tolist())
            ],
            indent=2,
        )
        + "\n"
    )


if __name__ == "__main__":
    main()
