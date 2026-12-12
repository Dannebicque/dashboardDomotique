<?php
namespace App\Controller;
use App\Infrastructure\Scenario\AutomationStore;
use App\Infrastructure\Scenario\ScenarioStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/automations')]
final readonly class AutomationController
{
    public function __construct(private AutomationStore $store, private ScenarioStore $scenarios) {}
    #[Route('', methods:['GET'])]
    public function list(): JsonResponse { return new JsonResponse($this->store->read()); }
    #[Route('/history', methods:['GET'])]
    public function history(): JsonResponse { return new JsonResponse($this->store->read('automation-history')); }
    #[Route('', methods:['PUT'])]
    public function save(Request $request): JsonResponse
    {
        if (strlen($request->getContent())>262144) return new JsonResponse(['error'=>'Configuration trop volumineuse'],413);
        try { $data=$request->toArray(); } catch (\Exception) { return new JsonResponse(['error'=>'JSON invalide'],400); }
        if (!is_int($data['revision']??null) || !is_array($data['rules']??null) || !$this->store->valid($data['rules'])) return new JsonResponse(['error'=>'Règles invalides'],422);
        $ids=array_column($this->scenarios->read()['scenarios'],'id');
        foreach ($data['rules'] as $rule) if ($rule['enabled'] && !in_array($rule['scenarioId'],$ids,true)) return new JsonResponse(['error'=>'Scénario introuvable'],422);
        try {
            $saved=$this->store->mutate('automations', static function(array $current) use ($data): array {
                if ($current['revision']!==$data['revision']) throw new \DomainException('Conflict');
                return ['revision'=>$current['revision']+1,'rules'=>$data['rules']];
            });
        } catch (\DomainException) { return new JsonResponse(['error'=>'Actualisez les automatismes avant de modifier'],409); }
        return new JsonResponse($saved);
    }
}
