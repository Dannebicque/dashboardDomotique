<?php
namespace App\Controller;
use App\Infrastructure\Netatmo\ClimateHistory;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final readonly class ClimateHistoryController
{
    #[Route('/api/climate/history', methods:['GET'])]
    public function history(Request $request, ClimateHistory $history): JsonResponse
    {
        $hours=$request->query->getInt('hours',24);
        if (!in_array($hours,[24,168,720],true)) return new JsonResponse(['error'=>'Période invalide'],422);
        return new JsonResponse($history->read($hours));
    }
}
