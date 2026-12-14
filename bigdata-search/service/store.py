"""MongoDB naming and connection, shared by the loader and the search service.

Collections (all prefixed `search_`, version as suffix):
  search_terms_<corpus>_<version>     {_id: term, df, idf, d: int32[] doc ordinals, tf: int32[] (BSON binary)}
  search_docs_<corpus>_<version>      {_id: doc_id, i: ordinal, dl, norm, top: [terms], title, url, topic, published_at}
  search_unaccent_<corpus>_<version>  {_id: unaccented_key, v: [[term, df], ...]}
  search_versions                     {_id: "<corpus>:<version>", corpus, version, N, avgdl, terms, status, ...}
  search_current                      {_id: <corpus>, version}   <- the pointer the service follows
Config comes from the environment only (MONGO_URI, or MONGO_HOST/PORT/DB/USER/PASSWORD/AUTH_DB).
"""
import os
import re
import threading
from urllib.parse import quote_plus

from pymongo import MongoClient

PREFIX = "search_"
NAME_RE = re.compile(r"^[A-Za-z0-9-]+$")

_client = None
_client_uri = None
_client_lock = threading.Lock()


def _check(name):
    if not NAME_RE.match(name):
        raise ValueError(f"invalid corpus/version name: {name!r}")
    return name.replace("-", "_")


def terms_coll(corpus, version):
    return f"{PREFIX}terms_{_check(corpus)}_{_check(version)}"


def docs_coll(corpus, version):
    return f"{PREFIX}docs_{_check(corpus)}_{_check(version)}"


def unaccent_coll(corpus, version):
    return f"{PREFIX}unaccent_{_check(corpus)}_{_check(version)}"


VERSIONS = PREFIX + "versions"
CURRENT = PREFIX + "current"


def mongo_uri():
    if os.environ.get("MONGO_URI"):
        return os.environ["MONGO_URI"]
    host = os.environ.get("MONGO_HOST", "127.0.0.1")
    port = os.environ.get("MONGO_PORT", "27018")
    user, pw = os.environ.get("MONGO_USER"), os.environ.get("MONGO_PASSWORD")
    auth = f"{quote_plus(user)}:{quote_plus(pw or '')}@" if user else ""
    src = f"?authSource={os.environ.get('MONGO_AUTH_DB', 'admin')}" if user else ""
    return f"mongodb://{auth}{host}:{port}/{src}"


def get_client():
    global _client, _client_uri
    uri = mongo_uri()
    if _client is None or _client_uri != uri:
        with _client_lock:
            if _client is None or _client_uri != uri:
                _client = MongoClient(uri, serverSelectionTimeoutMS=3000, appname="vietfeed-search")
                _client_uri = uri
    return _client


def get_db(name=None):
    return get_client()[name or os.environ.get("MONGO_DB", "vietfeed")]
