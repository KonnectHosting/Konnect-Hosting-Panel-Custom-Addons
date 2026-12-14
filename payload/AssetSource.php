<?php
declare(strict_types=1);

namespace Pterodactyl\Addons\GmodToolkit;

use Pterodactyl\Models\Server;
use Pterodactyl\Repositories\Wings\DaemonFileRepository;
use RuntimeException;

class AssetSource
{
    public const ROOT = '/fastdl';

    private ?float $deadline = null;

    public function __construct(private DaemonFileRepository $files) {}

    private function rows(Server $server, string $path): array
    {
        $timeout = min(5.0, ($this->deadline ?? (microtime(true) + 5)) - microtime(true));
        if ($timeout < 0.1) { throw new RuntimeException('Asset inspection exceeded its time limit.'); }
        $response = $this->files->setServer($server)->getHttpClient()->get('/api/servers/' . $server->uuid . '/files/list-directory', [
            'query' => ['directory' => $path], 'stream' => true, 'timeout' => $timeout, 'read_timeout' => $timeout,
        ]);
        $bytes = ''; $body = $response->getBody();
        try {
            while (!$body->eof()) {
                $bytes .= $body->read(65536);
                if (strlen($bytes) > 4194304 || ($this->deadline !== null && microtime(true) > $this->deadline)) { throw new RuntimeException('Asset directory listing exceeds the size/time limit.'); }
            }
        } finally { $body->close(); }
        $rows = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 10000) { throw new RuntimeException('Invalid or oversized asset directory.'); }
        return $rows;
    }

    private function parent(Server $server, string $relative): void
    {
        if ($relative !== '' && (!preg_match('#^[A-Za-z0-9_+-][A-Za-z0-9_+./-]*$#D', $relative)
            || in_array('..', explode('/', $relative), true) || in_array('.', explode('/', $relative), true)
            || in_array('', explode('/', $relative), true) || strlen($relative) > 220)) {
            throw new RuntimeException('Invalid FastDL folder path.');
        }
        $current = '/';
        foreach (explode('/', ltrim(self::ROOT, '/') . ($relative === '' ? '' : '/' . $relative)) as $part) {
            $found = null;
            foreach ($this->rows($server, $current) as $row) {
                if (($row['name'] ?? '') === $part) { $found = $row; break; }
            }
            if (!$found || !AssetPolicy::ordinary($found, true)) { throw new RuntimeException('FastDL folder is missing or is not an ordinary directory. Use Prepare upload folders, then upload assets into /fastdl.'); }
            $current = rtrim($current, '/') . '/' . $part;
        }
    }

    private function create(Server $server, string $parent, string $name): void
    {
        $found = null;
        foreach ($this->rows($server, $parent) as $row) { if (($row['name'] ?? '') === $name) { $found = $row; break; } }
        if ($found === null) {
            $this->files->setServer($server)->createDirectory($name, $parent);
            foreach ($this->rows($server, $parent) as $row) { if (($row['name'] ?? '') === $name) { $found = $row; break; } }
        }
        if (!$found || !AssetPolicy::ordinary($found, true)) { throw new RuntimeException('FastDL upload folders must be ordinary directories without symbolic links.'); }
    }

    public function prepare(Server $server): array
    {
        $this->create($server, '/', ltrim(self::ROOT, '/'));
        foreach (array_keys(AssetPolicy::TYPES) as $folder) {
            $this->parent($server, '');
            $this->create($server, self::ROOT, $folder);
        }
        $this->parent($server, 'resource');
        $this->create($server, self::ROOT . '/resource', 'fonts');
        return ['root' => self::ROOT, 'message' => 'FastDL upload folders are ready. Upload your extracted assets into /fastdl.'];
    }

    public function listing(Server $server, string $relative): array
    {
        $this->parent($server, $relative);
        return $this->rows($server, self::ROOT . ($relative === '' ? '' : '/' . $relative));
    }

    public function copy(Server $server, string $relative, array $expected, string $target): array
    {
        $this->deadline = microtime(true) + 50;
        try { return $this->copyAsset($server, $relative, $expected, $target); }
        finally { $this->deadline = null; }
    }

    private function copyAsset(Server $server, string $relative, array $expected, string $target): array
    {
        if (AssetPolicy::upload($relative) === null || !is_int($expected['bytes']) || $expected['bytes'] < 0 || $expected['bytes'] > AssetPolicy::MAX_FILE) { throw new RuntimeException('Forbidden asset path.'); }
        $rows = $this->listing($server, dirname($relative)); $found = null;
        foreach ($rows as $row) { if (($row['name'] ?? '') === basename($relative)) { $found = $row; break; } }
        if (!$found || !AssetPolicy::ordinary($found) || ($found['size'] ?? -1) !== $expected['bytes']
            || ($found['modified'] ?? null) !== $expected['modified']) { throw new RuntimeException('An asset changed during preview. Preview again.'); }
        $remaining = min(45.0, $this->deadline - microtime(true));
        if ($remaining < 0.1) { throw new RuntimeException('Asset transfer exceeded its time limit.'); }
        $response = $this->files->setServer($server)->getHttpClient()->get('/api/servers/' . $server->uuid . '/files/contents', [
            'query' => ['file' => self::ROOT . '/' . $relative], 'stream' => true, 'timeout' => $remaining, 'read_timeout' => min(10.0, $remaining),
        ]);
        $fd = fopen($target, 'xb');
        if (!$fd) { throw new RuntimeException('Cannot write private asset snapshot.'); }
        chmod($target, 0600);
        $hash = hash_init('sha256'); $bytes = 0; $deadline = $this->deadline;
        try {
            $body = $response->getBody();
            while (!$body->eof()) {
                $chunk = $body->read(65536); $bytes += strlen($chunk);
                if ($bytes > $expected['bytes'] || $bytes > AssetPolicy::MAX_FILE || microtime(true) > $deadline) {
                    throw new RuntimeException('Asset transfer exceeded its preview size/time limit.');
                }
                hash_update($hash, $chunk);
                if (fwrite($fd, $chunk) !== strlen($chunk)) { throw new RuntimeException('Asset snapshot write failed.'); }
            }
            if ($bytes !== $expected['bytes']) { throw new RuntimeException('Asset changed during transfer.'); }
        } finally { fclose($fd); $body->close(); }
        $rows = $this->listing($server, dirname($relative)); $after = null;
        foreach ($rows as $row) { if (($row['name'] ?? '') === basename($relative)) { $after = $row; break; } }
        if (!$after || !AssetPolicy::ordinary($after) || $after['size'] !== $found['size'] || ($after['modified'] ?? null) !== ($found['modified'] ?? null)) {
            throw new RuntimeException('An asset changed during transfer. Preview again.');
        }
        return ['bytes' => $bytes, 'sha256' => hash_final($hash), 'object' => hash('sha256', $relative)];
    }
}
