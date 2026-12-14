#!/usr/bin/env python3
"""Prune old index versions from MongoDB and/or HDFS.

  .venv/bin/python scripts/prune_versions.py <corpus> [--keep 3] [--dry-run]
      [--include-scratch] [--hdfs-only|--mongo-only] [--protect VERSION]
"""
import argparse
import os
import re
import subprocess
import sys

NAME_RE = re.compile(r"^[A-Za-z0-9-]+$")
RELEASE_RE = re.compile(r"^v\d{12,14}$")

# Baseline versions that must never be pruned automatically:
# - kaggle:v20261203114540 is the baseline index used by scripts/fault_test.sh.
PROTECTED = {
    "kaggle": {"v20261203114540"},
}


def validate_name(name, label="name"):
    if not isinstance(name, str) or not NAME_RE.match(name):
        raise ValueError(f"invalid {label}: {name!r}")
    return name


def safe_part(name):
    return validate_name(name).replace("-", "_")


def version_collections(corpus, version):
    c = safe_part(corpus)
    v = safe_part(version)
    return [f"search_terms_{c}_{v}", f"search_docs_{c}_{v}", f"search_unaccent_{c}_{v}"]


def format_bytes(n):
    units = ("B", "KiB", "MiB", "GiB", "TiB")
    val = float(n)
    for unit in units[:-1]:
        if abs(val) < 1024.0:
            if unit == "B":
                return f"{int(val)} B"
            return f"{val:.2f} {unit}"
        val /= 1024.0
    return f"{val:.2f} {units[-1]}"


def plan(versions, current, keep, protected, include_scratch):
    """Decide which versions to keep vs prune with no I/O.

    Returns (keep_set, prune_list).
    """
    if isinstance(keep, bool) or not isinstance(keep, int) or keep < 0:
        raise ValueError(f"invalid keep count: {keep!r}")
    versions_set = {validate_name(v, "version") for v in versions}
    if current is not None:
        validate_name(current, "current")
    protected_set = {validate_name(v, "protected") for v in (protected or ())}

    releases = sorted((v for v in versions_set if RELEASE_RE.match(v)), reverse=True)
    keep_releases = set(releases[:keep])
    pinned = set(protected_set)
    if current is not None:
        pinned.add(current)

    keep_set = set()
    for v in versions_set:
        if v in pinned:
            keep_set.add(v)
        elif RELEASE_RE.match(v):
            if v in keep_releases:
                keep_set.add(v)
        elif not include_scratch:
            keep_set.add(v)

    prune_list = sorted(versions_set - keep_set)
    assert current is None or current not in prune_list
    assert not (protected_set & set(prune_list))
    return keep_set, prune_list


def extract_mongo_collection_versions(corpus, collection_names, other_corpora=()):
    """Map version -> matching search_(terms|docs|unaccent) collection names."""
    corpus_safe = safe_part(corpus)
    other_prefixes = []
    for other in other_corpora:
        if other != corpus and isinstance(other, str) and NAME_RE.match(other):
            other_safe = safe_part(other)
            if other_safe.startswith(corpus_safe + "_"):
                other_prefixes.append(other_safe + "_")

    coll_re = re.compile(
        rf"^search_(?:terms|docs|unaccent)_({re.escape(corpus_safe)}_([A-Za-z0-9_-]+))$"
    )
    found = {}
    for cname in collection_names:
        m = coll_re.match(cname)
        if not m:
            continue
        remainder = m.group(1)
        if any(remainder.startswith(prefix) for prefix in other_prefixes):
            continue
        ver = validate_name(m.group(2).replace("_", "-"), "version")
        found.setdefault(ver, set()).add(cname)
    return {ver: sorted(names) for ver, names in found.items()}


def parse_hdfs_ls(stdout, corpus):
    """Parse `hdfs dfs -ls /vf/<corpus>/index` output into version directory names."""
    validate_name(corpus, "corpus")
    prefix = f"/vf/{corpus}/index/"
    versions = set()
    for raw in stdout.splitlines():
        line = raw.strip()
        if not line.startswith("d"):
            continue
        parts = line.split()
        if len(parts) < 8:
            continue
        path = parts[-1].rstrip("/")
        if path.startswith(prefix):
            ver = path[len(prefix):]
            versions.add(validate_name(ver, "version"))
    return sorted(versions)


def parse_hdfs_du(stdout):
    """Parse `hdfs dfs -du -s` output into {path: (logical_bytes, disk_bytes)}."""
    sizes = {}
    for raw in stdout.splitlines():
        parts = raw.split()
        if len(parts) >= 3:
            sizes[parts[-1].rstrip("/")] = (int(parts[0]), int(parts[1]))
        elif len(parts) == 2:
            val = int(parts[0])
            sizes[parts[1].rstrip("/")] = (val, val)
    return sizes


def _open_db():
    service_dir = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "service")
    if service_dir not in sys.path:
        sys.path.insert(0, service_dir)
    from store import CURRENT, VERSIONS, get_db

    return get_db(), CURRENT, VERSIONS


def read_current(db, current_coll, corpus):
    doc = db[current_coll].find_one({"_id": corpus})
    return doc.get("version") if doc else None


def _coll_storage_bytes(db, cname):
    try:
        stats = db.command("collStats", cname)
        return int(stats.get("storageSize", 0))
    except Exception:
        return None


def prune_mongo(db, current_coll, versions_coll, corpus, current, keep, protected, include_scratch, dry_run):
    validate_name(corpus, "corpus")
    version_docs = {
        d["version"]: d["_id"]
        for d in db[versions_coll].find({"corpus": corpus}, {"version": 1})
        if "version" in d
    }
    other_corpora = set(db[versions_coll].distinct("corpus")) | set(db[current_coll].distinct("_id"))
    all_colls = set(db.list_collection_names())
    coll_map = extract_mongo_collection_versions(corpus, all_colls, other_corpora=other_corpora)

    candidates = sorted(set(version_docs.keys()) | set(coll_map.keys()))
    _, prune_list = plan(candidates, current, keep, protected, include_scratch)

    if current is not None and current in prune_list:
        sys.exit(f"refusing to prune current version {corpus}:{current}")

    live_colls = set()
    if current is not None:
        live_colls.update(version_collections(corpus, current))
    for doc in db[current_coll].find():
        cid, cver = doc.get("_id"), doc.get("version")
        if isinstance(cid, str) and isinstance(cver, str) and NAME_RE.match(cid) and NAME_RE.match(cver):
            live_colls.update(version_collections(cid, cver))

    dropped_colls = 0
    deleted_docs = 0
    freed_bytes = 0
    bytes_known = True
    prefix = "[dry-run] " if dry_run else ""

    for ver in prune_list:
        if ver == current:
            sys.exit(f"refusing to touch current version {corpus}:{ver}")
        target_colls = sorted((set(version_collections(corpus, ver)) | set(coll_map.get(ver, ()))) & all_colls)
        for cname in target_colls:
            assert cname.startswith("search_"), f"refusing to drop non-search collection: {cname!r}"
            if cname in live_colls:
                sys.exit(f"refusing to drop live collection: {cname}")

        for cname in target_colls:
            sz = _coll_storage_bytes(db, cname)
            if sz is None:
                bytes_known = False
            else:
                freed_bytes += sz
            size_note = f" ({format_bytes(sz)})" if sz is not None else ""
            if dry_run:
                print(f"{prefix}mongo: would drop collection {cname}{size_note}")
            else:
                db[cname].drop()
                print(f"mongo: dropped collection {cname}{size_note}")
            dropped_colls += 1

        vid = f"{corpus}:{ver}"
        has_doc = ver in version_docs or db[versions_coll].find_one({"_id": vid}, {"_id": 1}) is not None
        if has_doc:
            if dry_run:
                print(f"{prefix}mongo: would delete {versions_coll} _id={vid}")
            else:
                res = db[versions_coll].delete_one({"_id": vid})
                if res.deleted_count:
                    print(f"mongo: deleted {versions_coll} _id={vid}")
            deleted_docs += 1

    return {
        "versions": len(prune_list),
        "collections": dropped_colls,
        "version_docs": deleted_docs,
        "bytes": freed_bytes if bytes_known else None,
    }


def prune_hdfs(corpus, current, keep, protected, include_scratch, dry_run):
    validate_name(corpus, "corpus")
    container = os.environ.get("HADOOP_MASTER_CONTAINER") or "vfsearch-namenode"
    base = f"/vf/{corpus}/index"

    ls_proc = subprocess.run(
        ["docker", "exec", container, "hdfs", "dfs", "-ls", base],
        capture_output=True,
        text=True,
    )
    if ls_proc.returncode != 0:
        if "No such file or directory" in ls_proc.stderr:
            print(f"hdfs: {base} does not exist, nothing to prune")
            return {"versions": 0, "paths": 0, "logical_bytes": 0, "disk_bytes": 0}
        sys.stderr.write(ls_proc.stderr)
        sys.exit(ls_proc.returncode or 1)

    versions = parse_hdfs_ls(ls_proc.stdout, corpus)
    _, prune_list = plan(versions, current, keep, protected, include_scratch)
    if current is not None and current in prune_list:
        sys.exit(f"refusing to prune current HDFS version {corpus}:{current}")

    paths = []
    for ver in prune_list:
        validate_name(ver, "version")
        if ver == current:
            sys.exit(f"refusing to touch current HDFS version {corpus}:{ver}")
        paths.append(f"{base}/{ver}")

    if not paths:
        return {"versions": 0, "paths": 0, "logical_bytes": 0, "disk_bytes": 0}

    du_proc = subprocess.run(
        ["docker", "exec", container, "hdfs", "dfs", "-du", "-s", *paths],
        capture_output=True,
        text=True,
    )
    if du_proc.returncode != 0:
        sys.stderr.write(du_proc.stderr)
        sys.exit(du_proc.returncode or 1)
    sizes = parse_hdfs_du(du_proc.stdout)

    total_logical = 0
    total_disk = 0
    prefix = "[dry-run] " if dry_run else ""
    for path in paths:
        logical_b, disk_b = sizes.get(path, (0, 0))
        total_logical += logical_b
        total_disk += disk_b
        if dry_run:
            print(f"{prefix}hdfs: would remove {path} ({format_bytes(logical_b)} logical, {format_bytes(disk_b)} on HDFS)")
        else:
            rm_proc = subprocess.run(
                ["docker", "exec", container, "hdfs", "dfs", "-rm", "-r", "-skipTrash", path],
                capture_output=True,
                text=True,
            )
            if rm_proc.returncode != 0:
                sys.stderr.write(rm_proc.stderr)
                sys.exit(rm_proc.returncode or 1)
            print(f"hdfs: removed {path} ({format_bytes(logical_b)} logical, {format_bytes(disk_b)} on HDFS)")

    return {
        "versions": len(paths),
        "paths": len(paths),
        "logical_bytes": total_logical,
        "disk_bytes": total_disk,
    }


def main():
    ap = argparse.ArgumentParser(description="Prune old index versions from MongoDB and/or HDFS.")
    ap.add_argument("corpus", help="corpus name (e.g. vietfeed, kaggle)")
    ap.add_argument("--keep", type=int, default=3, help="number of newest release versions to keep (default: 3)")
    ap.add_argument("--dry-run", action="store_true", help="print what would be deleted without changing anything")
    ap.add_argument("--include-scratch", action="store_true", help="also prune non-release (scratch) versions")
    target = ap.add_mutually_exclusive_group()
    target.add_argument("--hdfs-only", action="store_true", help="only prune HDFS directories")
    target.add_argument("--mongo-only", action="store_true", help="only prune MongoDB collections and metadata")
    ap.add_argument("--protect", action="append", default=[], metavar="VERSION",
                    help="extra version to protect from pruning (repeatable)")
    args = ap.parse_args()

    try:
        validate_name(args.corpus, "corpus")
        if args.keep < 0:
            raise ValueError("--keep must be >= 0")
        for ver in args.protect:
            validate_name(ver, "protected version")
    except ValueError as exc:
        ap.error(str(exc))

    protected = set(PROTECTED.get(args.corpus, ())) | set(args.protect)

    db = current_coll = versions_coll = current = None
    if not args.hdfs_only:
        db, current_coll, versions_coll = _open_db()
        current = read_current(db, current_coll, args.corpus)
    else:
        try:
            db, current_coll, versions_coll = _open_db()
            current = read_current(db, current_coll, args.corpus)
        except Exception as exc:
            print(f"warning: could not read current pointer from MongoDB ({exc}); proceeding without it",
                  file=sys.stderr)

    mongo_res = None
    hdfs_res = None
    if not args.hdfs_only:
        mongo_res = prune_mongo(
            db, current_coll, versions_coll, args.corpus, current,
            args.keep, protected, args.include_scratch, args.dry_run,
        )
    if not args.mongo_only:
        hdfs_res = prune_hdfs(
            args.corpus, current, args.keep, protected, args.include_scratch, args.dry_run,
        )

    verb = "would free" if args.dry_run else "freed"
    parts = []
    total_bytes = 0
    if mongo_res is not None:
        parts.append(f"mongo: {mongo_res['collections']} collections, {mongo_res['version_docs']} version docs")
        if mongo_res["bytes"] is not None:
            total_bytes += mongo_res["bytes"]
    if hdfs_res is not None:
        parts.append(
            f"hdfs: {hdfs_res['paths']} paths ({format_bytes(hdfs_res['logical_bytes'])} logical, "
            f"{format_bytes(hdfs_res['disk_bytes'])} on HDFS)"
        )
        total_bytes += hdfs_res["disk_bytes"]

    prefix = "[dry-run] " if args.dry_run else ""
    print(f"{prefix}summary ({args.corpus}): {'; '.join(parts)}; total {verb}: {format_bytes(total_bytes)} ({total_bytes} B)")


if __name__ == "__main__":
    main()
