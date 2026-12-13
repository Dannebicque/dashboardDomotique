<?php
namespace App\Infrastructure\Netatmo;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ClimateHistory
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir) {}
    private function dir(): string { return $this->projectDir.'/var/integrations/climate-history'; }
    public function collect(array $data): void
    {
        $dir=$this->dir();
        if (!is_dir($dir) && !@mkdir($dir,0700,true) && !is_dir($dir)) throw new \RuntimeException('History directory unavailable.');
        $lock=fopen($dir.'/collect.lock','c');
        if (!$lock) throw new \RuntimeException('History lock unavailable.');
        try {
            if (!flock($lock,LOCK_EX)) throw new \RuntimeException('History lock failed.');
            $now=time();
            $points=[];
            foreach ($data['body']['devices'] ?? [] as $device) {
                foreach ([$device,...($device['modules']??[])] as $module) {
                    $d=$module['dashboard_data']??[];
                    $at=$d['time_utc']??null;
                    if (!is_int($at) || $at<$now-900 || $at>$now+60 || empty($module['_id']) || ($module['reachable']??true)===false) continue;
                    $values=[];
                    foreach (['Temperature'=>'temperature','Humidity'=>'humidity','CO2'=>'co2','Pressure'=>'pressure','WindStrength'=>'wind','GustStrength'=>'gust','Rain'=>'rain','sum_rain_24'=>'rain24h'] as $source=>$target) {
                        if (is_numeric($d[$source]??null)) $values[$target]=(float)$d[$source];
                    }
                    if ($values) $points[gmdate('Y-m-d',$at)][]=['id'=>$module['_id'],'name'=>$module['module_name']??$module['station_name']??'Capteur','at'=>$at,'values'=>$values];
                }
            }
            foreach ($points as $day=>$items) {
                $path=$dir.'/'.$day.'.json';
                $old=is_file($path)?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):[];
                $indexed=[];
                foreach ([...$old,...$items] as $p) $indexed[$p['id'].':'.$p['at']]=$p;
                $tmp=tempnam($dir,'.history-');
                if ($tmp===false) throw new \RuntimeException('History temporary file unavailable.');
                try {
                    $json=json_encode(array_values($indexed),JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
                    if (file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path)) throw new \RuntimeException('History write failed.');
                } finally { if (is_file($tmp)) unlink($tmp); }
            }
            $cutoff=gmdate('Y-m-d',$now-30*86400);
            foreach (glob($dir.'/*.json')?:[] as $path) if (preg_match('/^\d{4}-\d{2}-\d{2}\.json$/D',basename($path)) && basename($path,'.json')<$cutoff) unlink($path);
        } finally { fclose($lock); }
    }
    public function read(int $hours): array
    {
        $since=time()-$hours*3600;
        $points=[];
        foreach (glob($this->dir().'/*.json')?:[] as $path) {
            if (basename($path,'.json')<gmdate('Y-m-d',$since)) continue;
            foreach (json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR) as $p) if ($p['at'] >= $since) $points[]=$p;
        }
        usort($points,static fn($a,$b)=>$a['at']<=>$b['at']);
        return $points;
    }
}
