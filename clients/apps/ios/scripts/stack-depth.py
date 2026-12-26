"""stack-depth.py <App.app/App, a Release build for arm64> [limit in KB] [how many to list]

How much of the main thread's stack each view's `body` takes, with everything it calls
in the app itself. A phone gives that thread 1 MB, and a page is built inside its parents'
frames: 0.14.0 closed on opening (2026-12-26), which no simulator with its 8 MB showed.
Ends with an error when a body is over the limit: box its sections (`part { }`).
"""
import re
import struct
import sys

binary = open(sys.argv[1], "rb").read()
limit = int(sys.argv[2]) if len(sys.argv) > 2 else 64
listed = int(sys.argv[3]) if len(sys.argv) > 3 else 25
u32 = lambda at: struct.unpack_from("<I", binary, at)[0]

base = starts_at = names_at = text = None
at = 32
for _ in range(u32(16)):
    command, length = struct.unpack_from("<II", binary, at)
    if command == 0x19 and binary[at + 8:at + 24].rstrip(b"\0") == b"__TEXT":
        base = struct.unpack_from("<Q", binary, at + 24)[0]
        for i in range(u32(at + 64)):
            section = at + 72 + 80 * i
            if binary[section:section + 16].rstrip(b"\0") == b"__text":
                text = struct.unpack_from("<QQI", binary, section + 32)
    if command == 0x26:
        starts_at = struct.unpack_from("<II", binary, at + 8)
    if command == 0x02:
        names_at = struct.unpack_from("<IIII", binary, at + 8)
    at += length

names = {}
table, count, strings, _ = names_at
for i in range(count):
    name, kind, _, _, value = struct.unpack_from("<IBBHQ", binary, table + 16 * i)
    if kind & 0x0E == 0x0E and not kind & 0xE0:
        names[value] = binary[strings + name:binary.index(b"\0", strings + name)].decode()

# Every function's first address, as steps from the one before.
starts, address = [], base
at, end = starts_at[0], sum(starts_at)
while at < end:
    step = shift = 0
    while True:
        byte = binary[at]
        at += 1
        step |= (byte & 127) << shift
        shift += 7
        if not byte & 128:
            break
    if not step:
        break
    address += step
    starts.append(address)
first, size, offset = text
starts = [s for s in starts if first <= s < first + size] + [first + size]

frame, calls = {}, {}
known = set(starts)
for start, stop in zip(starts, starts[1:]):
    taken, targets = 0, set()
    for pc in range(start, stop, 4):
        word = u32(offset + pc - first)
        if pc < start + 400 and word & 0xFF8003FF == 0xD10003FF:  # sub sp, sp, #n
            taken += ((word >> 10) & 0xFFF) << (12 if word >> 22 & 1 else 0)
        if word >> 26 in (0x25, 0x05):  # bl, b
            jump = word & 0x3FFFFFF
            jump -= 0x4000000 if jump & 0x2000000 else 0
            if pc + 4 * jump in known and pc + 4 * jump != start:
                targets.add(pc + 4 * jump)
    frame[start], calls[start] = taken + 96, targets

sys.setrecursionlimit(100000)
deepest = {}


def deep(start, above=()):
    if start in deepest:
        return deepest[start]
    if start in above or len(above) > 80:
        return 0, ()
    best = max((deep(t, above + (start,)) for t in calls[start]), default=(0, ()))
    deepest[start] = frame[start] + best[0], (start,) + best[1]
    return deepest[start]


def short(start):
    return ".".join(re.findall(r"\d+([A-Za-z][A-Za-z]{2,40})", names.get(start, "?"))[:3])[:60]


bodies = sorted(((*deep(s), s) for s in starts[:-1] if names.get(s, "").endswith("V4bodyQrvg")), reverse=True)
print(f"{len(bodies)} bodies; the deepest, in KB:")
for total, chain, start in bodies[:listed]:
    print(f"{total / 1024:6.0f}  {short(start)}: " + " > ".join(f"{short(s)} {frame[s] // 1024}" for s in chain[1:] if frame[s] > 3000))
over = [short(s) for total, _, s in bodies if total > limit * 1024]
if over:
    print(f"::error::Over {limit} KB of stack in one body: {', '.join(over)}. Box their sections with part {{ }}.")
    sys.exit(1)
