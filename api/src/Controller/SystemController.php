<?php
namespace App\Controller;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SystemController
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private string $projectDir, private HttpClientInterface $http) {}
    #[Route('/api/system',methods:['GET'])]
    public function status(): JsonResponse
    {
        $dir=$this->projectDir.'/var/integrations';
        $heartbeat=static function(string $name,int $limit) use ($dir): array {
            $raw=@file_get_contents($dir.'/'.$name.'-health');
            if (!$raw || !preg_match('/^(\d+) (\d+)\s*$/D',$raw,$m)) return ['status'=>'unknown','at'=>null];
            $at=(int)$m[1];
            return ['status'=>time()-$at>$limit?'stale':((int)$m[2]===0?'ok':'error'),'at'=>$at];
        };
        $hue=['status'=>'unavailable','connected'=>false];
        try {
            $data=$this->http->request('GET','http://hue-events:8090/health',['timeout'=>1,'max_duration'=>2])->toArray();
            $hue=['status'=>'ok','connected'=>($data['connected']??false)===true,'clients'=>(int)($data['clients']??0)];
        } catch (\Throwable) {}
        $bytes=0;$files=0;
        if (is_dir($dir)) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir,\FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->isFile() && !$file->isLink()) {$bytes+=$file->getSize();++$files;}
            }
        }
        $history=json_decode(@file_get_contents($dir.'/automation-history.json')?:'[]',true);
        $recent=[];
        foreach (array_slice(is_array($history)?$history:[],0,10) as $entry) {
            $recent[]=['at'=>$entry['at']??null,'scenarioId'=>$entry['scenarioId']??null,'status'=>$entry['result']['status']??'unknown'];
        }
        $cache=json_decode(@file_get_contents($dir.'/netatmo-cache.json')?:'null',true);
        $backup=@file_get_contents($dir.'/backup-health');
        return new JsonResponse(['at'=>time(),'php'=>PHP_VERSION,'version'=>getenv('APP_VERSION')?:null,'scheduler'=>$heartbeat('scheduler',120),'climate'=>$heartbeat('climate',420),'hue'=>$hue,'netatmoAt'=>$cache['at']??null,'storage'=>['bytes'=>$bytes,'files'=>$files,'free'=>is_dir($dir)?(disk_free_space($dir)?:null):null],'backupAt'=>$backup && ctype_digit(trim($backup))?(int)trim($backup):null,'recent'=>$recent],200,['Cache-Control'=>'no-store']);
    }
}
