#!/usr/bin/env python3
"""Offline compression regression tests. No game files or code are executed."""
import bz2
import hashlib
import json
import os
from pathlib import Path
import subprocess
import tempfile
import unittest

PAYLOAD = Path(__file__).resolve().parents[1] / 'addon/payload'
LIMIT = 2 * 1024 ** 3


class BzipAssets(unittest.TestCase):
    def helper(self, data, success=True):
        with tempfile.TemporaryDirectory() as directory:
            source, target = Path(directory) / 'input', Path(directory) / 'output'
            source.write_bytes(data)
            process = subprocess.run(['/usr/bin/python3', '-I', str(PAYLOAD / 'unpack.py'), str(source), str(target)], capture_output=True, timeout=56)
            self.assertEqual(success, process.returncode == 0, process.stderr.decode()[:400])
            if success:
                return json.loads(process.stdout), target.read_bytes()

    def test_valid_compressed_map_is_unpacked_and_hashes_both_representations(self):
        raw = b'VBSP' + b'asset fixture\0' * 10000
        compressed = bz2.compress(raw)
        info, decoded = self.helper(compressed)
        self.assertEqual(raw, decoded)
        self.assertEqual({'bytes': len(raw), 'sha256': hashlib.sha256(raw).hexdigest(), 'compressedBytes': len(compressed), 'compressedSha256': hashlib.sha256(compressed).hexdigest()}, info)

    def test_invalid_truncated_crc_and_trailing_data_are_rejected(self):
        data = bz2.compress(b'VBSP map fixture')
        for invalid in [b'', b'not bzip2', data[:-1], data + b'trailing', data + data, data[:12] + b'bad crc' + data[19:]]:
            self.helper(invalid, False)

    def test_2_gib_boundary_for_raw_compression_and_expanded_validation(self):
        with tempfile.TemporaryDirectory() as directory:
            source, compressed, expanded = [Path(directory) / name for name in ['raw', 'compressed', 'expanded']]
            with source.open('wb') as stream:
                stream.write(b'VBSP'); stream.truncate(LIMIT)
            process = subprocess.run(['/usr/bin/python3', '-I', str(PAYLOAD / 'compress.py'), str(source), str(compressed)], capture_output=True, timeout=56)
            self.assertEqual(0, process.returncode, process.stderr.decode()[:400])
            process = subprocess.run(['/usr/bin/python3', '-I', str(PAYLOAD / 'unpack.py'), str(compressed), str(expanded)], capture_output=True, timeout=56)
            self.assertEqual(0, process.returncode, process.stderr.decode()[:400])
            self.assertEqual(LIMIT, json.loads(process.stdout)['bytes'])
            self.assertEqual(LIMIT, expanded.stat().st_size)
            self.assertEqual(0o600, expanded.stat().st_mode & 0o777)
            # An extra expanded byte must fail even though the compressed input is tiny.
            oversized = Path(directory) / 'too-big.bz2'
            compressor = bz2.BZ2Compressor(1)
            with oversized.open('wb') as output:
                chunk = bytes(1024 * 1024)
                for _ in range(LIMIT // len(chunk)): output.write(compressor.compress(chunk))
                output.write(compressor.compress(b'x')); output.write(compressor.flush())
            expanded.unlink()
            process = subprocess.run(['/usr/bin/python3', '-I', str(PAYLOAD / 'unpack.py'), str(oversized), str(expanded)], capture_output=True, timeout=56)
            self.assertNotEqual(0, process.returncode)

    def test_symlinks_and_oversized_compressed_sources_are_rejected(self):
        with tempfile.TemporaryDirectory() as directory:
            source, target, link = [Path(directory) / name for name in ['source', 'target', 'link']]
            source.write_bytes(bz2.compress(b'VBSP'))
            link.symlink_to(source)
            for path in [link, source]:
                if path == source:
                    with source.open('r+b') as stream: stream.truncate(LIMIT + 1)
                process = subprocess.run(['/usr/bin/python3', '-I', str(PAYLOAD / 'unpack.py'), str(path), str(target)], capture_output=True, timeout=5)
                self.assertNotEqual(0, process.returncode)
                self.assertFalse(target.exists())


if __name__ == '__main__': unittest.main(verbosity=2)
