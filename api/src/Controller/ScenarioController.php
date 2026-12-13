<?php

namespace App\Controller;

use App\Infrastructure\Scenario\ScenarioStore;
use Symfony\Component\HttpFoundation\JsonResponse;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/scenarios')]
final readonly class ScenarioController
{
    public function __construct(private ScenarioStore $store, private LoggerInterface $logger, private \App\Infrastructure\Scenario\ScenarioRunner $runner) {}

    #[Route('', methods: ['GET'])]
    public function list(): JsonResponse
    {
        return new JsonResponse($this->store->read());
    }

    #[Route('/{id}/run', methods: ['POST'])]
    public function run(string $id): JsonResponse
    {
        try {
            $result = $this->runner->run($id);
            return new JsonResponse($result, match ($result['status']) {
                'busy' => 409, 'missing' => 404, 'invalid' => 422, default => 200,
            });
        } catch (\Throwable $e) {
            $this->logger->error('Scenario execution unavailable', ['exception_type' => $e::class]);
            return new JsonResponse(['error' => 'Exécution indisponible.'], 500);
        }
    }

    #[Route('', methods: ['PUT'])]
    public function replace(Request $request): JsonResponse
    {
        if (strlen($request->getContent()) > 524288) return new JsonResponse(['error' => 'Configuration trop volumineuse.'], 413);
        try { $data = $request->toArray(); }
        catch (\Exception) { return new JsonResponse(['error' => 'JSON invalide.'], 400); }
        if (!is_int($data['revision'] ?? null) || !is_array($data['scenarios'] ?? null) || !$this->store->validate($data['scenarios'])) {
            return new JsonResponse(['error' => 'Scénarios invalides.'], 422);
        }
        try {
            $saved = $this->store->replace($data['revision'], $data['scenarios']);
        } catch (\Throwable $e) {
            $this->logger->error('Scenario storage write failed', ['exception' => $e]);
            return new JsonResponse(['error' => 'Écriture des scénarios impossible. Vérifiez les permissions du volume integrations.'], 500);
        }
        return null === $saved ? new JsonResponse(['error' => 'Les scénarios ont changé sur un autre appareil. Actualisez avant de modifier.'], 409) : new JsonResponse($saved);
    }
}
