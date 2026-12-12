<?php

namespace App\Infrastructure\Scenario;

use App\Infrastructure\Hue\HueClient;
use App\Infrastructure\Hue\HueSceneProvider;
use App\Infrastructure\Spotify\SpotifyClient;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class ScenarioRunner
{
    public function __construct(
        private ScenarioStore $store,
        private HueClient $hue,
        private HueSceneProvider $scenes,
        private SpotifyClient $spotify,
        private LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%')] private string $projectDir,
    ) {}

    public function run(string $id): array
    {
        $lock = fopen($this->projectDir.'/var/integrations/scenario-run.lock', 'c');
        if (!$lock) throw new \RuntimeException('Scenario lock unavailable.');
        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) return ['status' => 'busy', 'completed' => 0, 'total' => 0];
            $scenario = null;
            foreach ($this->store->read()['scenarios'] as $item) {
                if ($item['id'] === $id) { $scenario = $item; break; }
            }
            if ($scenario === null) return ['status' => 'missing', 'completed' => 0, 'total' => 0];
            if (!$this->store->validate([$scenario])) return ['status' => 'invalid', 'completed' => 0, 'total' => 0];
            $completed = 0;
            $total = count($scenario['actions']);
            $deadline = microtime(true) + 35;
            foreach ($scenario['actions'] as $action) {
                if (microtime(true) >= $deadline) return ['status' => 'failed', 'completed' => $completed, 'total' => $total, 'error' => 'Durée maximale atteinte.'];
                try {
                    switch ($action['kind']) {
                        case 'light':
                            $payload = ['on' => ['on' => $action['on']]];
                            if ($action['on'] && isset($action['brightness'])) $payload['dimming'] = ['brightness' => $action['brightness']];
                            $this->hue->put('light/'.$action['id'], $payload);
                            break;
                        case 'scene':
                            $this->scenes->recall($action['id']);
                            break;
                        case 'music':
                            $this->spotify->command($action['command']);
                            break;
                        default:
                            throw new \InvalidArgumentException('Unsupported action.');
                    }
                    ++$completed;
                } catch (\Throwable $e) {
                    $this->logger->warning('Scenario action failed', ['scenario' => $id, 'index' => $completed, 'exception_type' => $e::class]);
                    return ['status' => 'failed', 'completed' => $completed, 'total' => $total, 'error' => 'Action '.($completed + 1).' ('.$action['kind'].') refusée ou équipement indisponible.'];
                }
            }
            return ['status' => 'ok', 'completed' => $completed, 'total' => $total];
        } finally { fclose($lock); }
    }
}
