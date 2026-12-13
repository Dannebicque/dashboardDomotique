<?php

namespace App\Infrastructure\Scenario;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ScenarioStore
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir) {}

    private function path(): string
    {
        return $this->projectDir.'/var/integrations/scenarios.json';
    }

    public function read(): array
    {
        if (!is_file($this->path())) return ['revision' => 0, 'scenarios' => []];
        $raw = file_get_contents($this->path());
        if (false === $raw) throw new \RuntimeException('Cannot read scenarios.');
        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    public function replace(int $revision, array $scenarios): ?array
    {
        $path = $this->path();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0700, true) && !is_dir($dir)) throw new \RuntimeException('Scenario directory unavailable.');
        if (!is_writable($dir)) throw new \RuntimeException('Scenario directory not writable.');
        $lock = @fopen($path.'.lock', 'c');
        if (!$lock) throw new \RuntimeException('Cannot open scenario lock.');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock scenarios.');
            $current = $this->read();
            if ($current['revision'] !== $revision) return null;
            $next = ['revision' => $revision + 1, 'scenarios' => $scenarios];
            $tmp = tempnam(dirname($path), '.scenarios-');
            if (false === $tmp) throw new \RuntimeException('Cannot create temporary file.');
            try {
                $json = json_encode($next, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) throw new \RuntimeException('Cannot save scenarios.');
            } finally { if (is_file($tmp)) unlink($tmp); }
            return $next;
        } finally { fclose($lock); }
    }

    public function validate(array $items): bool
    {
        if (!array_is_list($items) || count($items) > 100) return false;
        $ids = [];
        foreach ($items as $s) {
            if (!is_array($s) || !is_string($s['id'] ?? null) || !preg_match('/^[a-zA-Z0-9-]{1,80}$/D', $s['id']) || isset($ids[$s['id']]) || !is_string($s['name'] ?? null) || trim($s['name']) === '' || strlen($s['name']) > 240 || !is_bool($s['pinned'] ?? null) || !is_array($s['actions'] ?? null) || !array_is_list($s['actions']) || count($s['actions']) < 1 || count($s['actions']) > 30) return false;
            if (isset($s['icon']) && !in_array($s['icon'], ['zap', 'moon', 'sunrise', 'cinema', 'departure', 'music', 'light', 'home'], true)) return false;
            if (isset($s['color']) && !in_array($s['color'], ['#9ecb7d', '#e5c080', '#a4addc', '#c1a0d8', '#79c5c0', '#e4a29b'], true)) return false;
            $ids[$s['id']] = true;
            foreach ($s['actions'] as $a) {
                if (!is_array($a)) return false;
                $kind = $a['kind'] ?? null;
                if (isset($a['deviceId']) && (!is_string($a['deviceId']) || strlen($a['deviceId'])>256 || $a['deviceId']==='')) return false;
                if ($kind === 'shuffle') { if (!is_bool($a['enabled']??null)) return false; continue; }
                if ($kind === 'repeat') { if (!in_array($a['state']??null,['off','context','track'],true)) return false; continue; }
                if ($kind === 'music') {
                    if (!in_array($a['command'] ?? null, ['play', 'pause'], true)) return false;
                    continue;
                }
                if ($kind === 'all_off') continue;
                if ($kind === 'volume') {
                    if (!is_int($a['volume'] ?? null) || $a['volume'] < 0 || $a['volume'] > 100) return false;
                    continue;
                }
                if ($kind === 'playlist') {
                    if (!is_string($a['uri'] ?? null) || !preg_match('/^spotify:(playlist|album):[a-zA-Z0-9]+$/D', $a['uri']) || !is_string($a['label'] ?? null) || strlen($a['label']) > 500) return false;
                    continue;
                }
                if (!in_array($kind, ['light', 'scene', 'room'], true) || !is_string($a['id'] ?? null) || !preg_match('/^[a-zA-Z0-9-]{1,80}$/D', $a['id']) || !is_string($a['label'] ?? null) || strlen($a['label']) > 240) return false;
                if (in_array($kind, ['light', 'room'], true) && (!is_bool($a['on'] ?? null) || (array_key_exists('brightness', $a) && (!is_int($a['brightness']) || $a['brightness'] < 1 || $a['brightness'] > 100)))) return false;
            }
        }
        return true;
    }
}
