"""Validate one private bzip2 asset and create its bounded raw fallback.

No archive extraction, path interpretation or asset code execution occurs.
"""
import bz2
import hashlib
import json
import os
import resource
import signal
import stat
import sys

LIMIT = 500 * 1024 * 1024
resource.setrlimit(resource.RLIMIT_CPU, (48, 48))
resource.setrlimit(resource.RLIMIT_AS, (128 * 1024 * 1024, 128 * 1024 * 1024))
resource.setrlimit(resource.RLIMIT_FSIZE, (LIMIT, LIMIT))
signal.alarm(50)
source, destination = sys.argv[1:]
fd = os.open(source, os.O_RDONLY | os.O_NOFOLLOW)
with os.fdopen(fd, 'rb') as stream:
    info = os.fstat(stream.fileno())
    if not stat.S_ISREG(info.st_mode) or info.st_nlink != 1 or not 0 < info.st_size <= LIMIT:
        raise ValueError('Invalid compressed asset')
    out = os.open(destination, os.O_WRONLY | os.O_CREAT | os.O_EXCL | os.O_NOFOLLOW, 0o600)
    compressed_hash, raw_hash = hashlib.sha256(), hashlib.sha256()
    raw_bytes = compressed_bytes = 0
    decoder = bz2.BZ2Decompressor()
    with os.fdopen(out, 'wb') as target:
        while not decoder.eof:
            chunk = stream.read(65536) if decoder.needs_input else b''
            if not chunk and decoder.needs_input:
                raise ValueError('Truncated bzip2 stream')
            compressed_hash.update(chunk); compressed_bytes += len(chunk)
            raw = decoder.decompress(chunk, max_length=min(1048576, LIMIT + 1 - raw_bytes))
            raw_bytes += len(raw)
            if raw_bytes > LIMIT:
                raise ValueError('Expanded asset exceeds 500 MiB')
            raw_hash.update(raw); target.write(raw)
        if decoder.unused_data or stream.read(1):
            raise ValueError('Trailing data or multiple streams are not supported')
    print(json.dumps({'bytes': raw_bytes, 'sha256': raw_hash.hexdigest(), 'compressedBytes': compressed_bytes,
                      'compressedSha256': compressed_hash.hexdigest()}))
