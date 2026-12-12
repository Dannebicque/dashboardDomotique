<?php
namespace App\Infrastructure\Scenario;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class AutomationStore
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir) {}
    private function path(string $name): string { return $this->projectDir.'/var/integrations/'.$name.'.json'; }
    public function read(string $name = 'automations'): array
    {
        $path = $this->path($name);
        return is_file($path) ? json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR) : ($name === 'automations' ? ['revision'=>0,'rules'=>[]] : []);
    }
    public function mutate(string $name, callable $fn): array
    {
        $path = $this->path($name);
        $lock = fopen($path.'.lock', 'c');
        if (!$lock) throw new \RuntimeException('Lock unavailable');
        try {
            if (!flock($lock, LOCK_EX)) throw new \RuntimeException('Lock failed');
            $next = $fn($this->read($name));
            $tmp = tempnam(dirname($path), '.automation-');
            if ($tmp === false) throw new \RuntimeException('Temporary file unavailable');
            try {
                $json = json_encode($next, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
                if (file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $path)) throw new \RuntimeException('Write failed');
            } finally { if (is_file($tmp)) unlink($tmp); }
            return $next;
        } finally { fclose($lock); }
    }
    public function valid(array $rules): bool
    {
        if (!array_is_list($rules) || count($rules)>100) return false;
        $ids=[];
        foreach ($rules as $r) {
            if (!is_array($r) || !is_string($r['id']??null) || !preg_match('/^[a-zA-Z0-9-]{1,80}$/D',$r['id']) || isset($ids[$r['id']]) || !is_string($r['scenarioId']??null) || !preg_match('/^[a-zA-Z0-9-]{1,80}$/D',$r['scenarioId']) || !is_bool($r['enabled']??null) || !is_string($r['time']??null) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$r['time']) || !is_array($r['days']??null) || !array_is_list($r['days']) || !$r['days'] || count($r['days'])>7) return false;
            if (!in_array($r['trigger'] ?? 'time', ['time','sunrise','sunset','climate'], true) || (isset($r['offset']) && (!is_int($r['offset']) || abs($r['offset'])>120))) return false;
            if (($r['trigger']??'time')==='climate') {
                $c=$r['condition']??null;
                if (!is_array($c) || !is_string($c['sensorId']??null) || strlen($c['sensorId'])>128 || $c['sensorId']==='' || !in_array($c['metric']??null,['temperature','humidity','co2','pressure','wind','gust','rain','rain24h'],true) || !in_array($c['direction']??null,['above','below'],true)) return false;
                foreach (['threshold','hysteresis'] as $k) if ((!is_int($c[$k]??null) && !is_float($c[$k]??null)) || !is_finite($c[$k]) || abs($c[$k])>100000) return false;
                if ($c['hysteresis']<=0 || !is_int($c['cooldown']??null) || $c['cooldown']<5 || $c['cooldown']>1440) return false;
            }
            foreach ($r['days'] as $day) if (!is_int($day) || $day<1 || $day>7) return false;
            $ids[$r['id']]=true;
        }
        return true;
    }
}
