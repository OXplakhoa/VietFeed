#!/usr/bin/env python3
import sys
cur, n = None, 0
for line in sys.stdin:
    w, c = line.rstrip("\n").split("\t", 1)
    if w != cur:
        if cur is not None:
            print(f"{cur}\t{n}")
        cur, n = w, 0
    n += int(c)
if cur is not None:
    print(f"{cur}\t{n}")
