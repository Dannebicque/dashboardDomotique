<?php
namespace App\Command;
use App\Infrastructure\Scenario\AutomationStore;
use App\Infrastructure\Scenario\ScenarioRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name:'app:automation:tick')]
final class AutomationTickCommand extends Command
{
    public function __construct(private readonly AutomationStore $store, private readonly ScenarioRunner $runner, private readonly \App\Infrastructure\Netatmo\ClimateHistory $climate, #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:WEATHER_LATITUDE)%')] private readonly string $latitude, #[\Symfony\Component\DependencyInjection\Attribute\Autowire('%env(string:WEATHER_LONGITUDE)%')] private readonly string $longitude) { parent::__construct(); }
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now=new \DateTimeImmutable('now',new \DateTimeZone('Europe/Paris'));
        $date=$now->format('Y-m-d');
        $points=null;
        foreach ($this->store->read()['rules'] as $rule) {
            if (!$rule['enabled'] || !in_array((int)$now->format('N'),$rule['days'],true)) continue;
            $time=$rule['time'];
            $trigger=$rule['trigger'] ?? 'time';
            if ($trigger === 'climate') {
                $points ??= $this->climate->read(1);
                if (!$this->claimClimate($rule,$points,$now->getTimestamp())) continue;
            } elseif ($trigger !== 'time') {
                if (!is_numeric($this->latitude) || !is_numeric($this->longitude) || abs((float)$this->latitude)>90 || abs((float)$this->longitude)>180) continue;
                $solar=date_sun_info($now->setTime(12,0)->getTimestamp(),(float)$this->latitude,(float)$this->longitude);
                $stamp=$solar[$trigger] ?? false;
                if (!is_int($stamp)) continue;
                $event=$now->setTimestamp($stamp+60*($rule['offset']??0));
                if ($event->format('Y-m-d')!==$date) continue;
                $time=$event->format('H:i');
            }
            if ($trigger !== 'climate' && (!$rule['enabled'] || $time!==$now->format('H:i') || !in_array((int)$now->format('N'),$rule['days'],true))) continue;
            $key=$rule['id'].':'.$date.':'.$time;
            $claimed=false;
            $this->store->mutate('automation-claims',static function(array $claims) use ($key,$date,&$claimed): array {
                $claims=array_filter($claims,static fn($day)=>$day >= (new \DateTimeImmutable($date))->modify('-2 days')->format('Y-m-d'));
                if (!isset($claims[$key])) { $claims[$key]=$date; $claimed=true; }
                return $claims;
            });
            if (!$claimed && $trigger !== 'climate') continue;
            try { $result=$this->runner->run($rule['scenarioId']); }
            catch (\Throwable) { $result=['status'=>'failed','error'=>'Execution unavailable']; }
            $entry=['ruleId'=>$rule['id'],'scenarioId'=>$rule['scenarioId'],'at'=>$now->format(DATE_ATOM),'result'=>$result];
            $this->store->mutate('automation-history',static fn(array $history)=>array_slice([$entry,...$history],0,200));
            $output->writeln(json_encode($entry,JSON_THROW_ON_ERROR));
        }
        return Command::SUCCESS;
    }
    private function claimClimate(array $rule,array $points,int $now): bool
    {
        $c=$rule['condition'];
        $point=null;
        foreach ($points as $p) if ($p['id']===$c['sensorId'] && isset($p['values'][$c['metric']])) $point=$p;
        if (!$point || $point['at']<$now-900 || $point['at']>$now+60) return false;
        $value=$point['values'][$c['metric']];
        $above=$c['direction']==='above';
        $crossed=$above?$value>=$c['threshold']:$value<=$c['threshold'];
        $reset=$above?$value<=$c['threshold']-$c['hysteresis']:$value>=$c['threshold']+$c['hysteresis'];
        $fire=false;
        $signature=hash('sha256',json_encode($c,JSON_THROW_ON_ERROR));
        $this->store->mutate('climate-rule-state',static function(array $state) use ($rule,$point,$now,$c,$crossed,$reset,$signature,&$fire): array {
            $id=$rule['id'];
            $s=$state[$id]??[];
            if (($s['signature']??null)!==$signature) $s=['signature'=>$signature,'armed'=>!$crossed,'last'=>0,'seen'=>0];
            if ($point['at']<=($s['seen']??0)) return $state;
            $s['seen']=$point['at'];
            if ($reset) $s['armed']=true;
            if ($crossed && $s['armed']) {
                $s['armed']=false;
                if ($now-$s['last'] >= $c['cooldown']*60) { $s['last']=$now; $fire=true; }
            }
            $state[$id]=$s;
            return $state;
        });
        return $fire;
    }
}
