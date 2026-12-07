import sys, os

args = sys.argv[1:]
path = os.path.expanduser(args[0]) if args else \
       "/data/data/com.termux/files/home/Download/wrish_result_dupli.txt"
MIN = int(args[1]) if len(args) > 1 else 5

data = open(path, "rb").read().splitlines()
n = len(data)
print(f"{path}: {n} lines, min block = {MIN}\n")

# 1. For each shift d, how many lines match at that offset?
hits = []
for d in range(1, n):
    c = sum(1 for i in range(n - d) if data[i] == data[i + d])
    if c >= MIN:
        hits.append((c, d))
hits.sort(reverse=True)

print("Top shifts (d = distance between duplicate regions):")
for c, d in hits[:10]:
    print(f"  d={d:5d}   matching lines = {c}")

# 2. For interesting shifts, run-length-encode the equality pattern
#    so each maximal block is printed once.
print("\nMaximal repeated blocks per interesting shift:")
for c, d in hits[:5]:
    print(f"\n-- shift d={d}  ({c} matching lines) --")
    i = 0
    while i < n - d:
        if data[i] == data[i + d]:
            k = 1
            while i + k < n - d and data[i + k] == data[i + k + d]:
                k += 1
            if k >= MIN:
                print(f"  [{i+1:5d}..{i+k:5d}]  ==  [{i+d+1:5d}..{i+d+k:5d}]   len={k}")
            i += k
        else:
            i += 1
