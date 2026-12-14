#!/usr/bin/env python3
import sys
for line in sys.stdin:
    for w in line.lower().split():
        print(f"{w}\t1")
