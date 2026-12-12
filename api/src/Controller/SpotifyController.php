<?php

namespace App\Controller;

use App\Infrastructure\OAuth\RefreshTokenStore;
use App\Infrastructure\Spotify\SpotifyClient;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/integrations/spotify')]
final readonly class SpotifyController
{
    public function __construct(
        private SpotifyClient $spotify,
        private RefreshTokenStore $tokens,
        #[Autowire('%env(string:SPOTIFY_CLIENT_ID)%')] private string $clientId,
        #[Autowire('%env(string:SPOTIFY_REDIRECT_URI)%')] private string $redirectUri,
        #[Autowire('%env(string:FRONTEND_URL)%')] private string $frontendUrl,
    ) {}

    #[Route('', methods: ['GET'])]
    public function status(): JsonResponse
    {
        return new JsonResponse(['provider' => 'spotify', 'configured' => $this->spotify->isConfigured(), 'playback' => $this->spotify->isConfigured() ? $this->spotify->playback() : null]);
    }

    #[Route('/connect', methods: ['GET'])]
    public function connect(Request $request): RedirectResponse
    {
        $state = bin2hex(random_bytes(24));
        $request->getSession()->set('spotify_oauth_state', $state);
        $query = http_build_query([
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'redirect_uri' => $this->redirectUri,
            'scope' => 'user-read-playback-state user-modify-playback-state playlist-read-private playlist-read-collaborative user-library-read user-read-recently-played',
            'state' => $state,
        ]);
        return new RedirectResponse('https://accounts.spotify.com/authorize?'.$query);
    }

    #[Route('/callback', methods: ['GET'])]
    public function callback(Request $request): JsonResponse|RedirectResponse
    {
        $expected = $request->getSession()->remove('spotify_oauth_state');
        if (!is_string($expected) || $expected === '' || !hash_equals($expected, $request->query->getString('state')) || $request->query->getString('code') === '') {
            return new JsonResponse(['error' => 'Invalid OAuth state.'], 400);
        }
        $this->spotify->exchangeCode((string) $request->query->get('code'), $this->redirectUri);
        return new RedirectResponse(rtrim($this->frontendUrl, '/').'/reglages?spotify=connected');
    }

    #[Route('', methods: ['DELETE'])]
    public function disconnect(): JsonResponse
    {
        $this->tokens->remove('spotify');
        return new JsonResponse(null, 204);
    }

    #[Route('/library/{kind}', requirements: ['kind' => 'playlists|favorites|recent'], methods: ['GET'])]
    public function library(string $kind): JsonResponse
    {
        try {
            return new JsonResponse($this->spotify->library($kind));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => 'Bibliothèque Spotify indisponible. Vérifiez les autorisations dans Réglages.'], 502);
        }
    }

    #[Route('/search', methods: ['GET'])]
    public function search(Request $request): JsonResponse
    {
        $query = trim($request->query->getString('q'));
        $type = $request->query->getString('type', 'track,artist,album,playlist');
        if (strlen($query) < 3 || strlen($query) > 200 || !in_array($type, ['track,artist,album,playlist', 'playlist,album', 'track', 'artist', 'album', 'playlist'], true)) {
            return new JsonResponse(['error' => 'Recherche invalide.'], 400);
        }
        try {
            return new JsonResponse($this->spotify->search($query, $type));
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => 'Recherche Spotify indisponible.'], 502);
        }
    }

    #[Route('/play', methods: ['PUT'])]
    #[Route('/queue', methods: ['POST'])]
    public function playUri(Request $request): JsonResponse
    {
        $data = $request->toArray();
        $uri = $data['uri'] ?? '';
        $device = $data['deviceId'] ?? '';
        $queue = $request->isMethod('POST');
        if (!is_string($uri) || !preg_match('/^spotify:(track|album|artist|playlist):[a-zA-Z0-9]+$/D', $uri) || !is_string($device) || $device === '' || ($queue && !str_starts_with($uri, 'spotify:track:'))) {
            return new JsonResponse(['error' => 'Contenu ou appareil invalide.'], 400);
        }
        try {
            if ($queue) $this->spotify->enqueue($uri, $device);
            else $this->spotify->playUri($uri, $device);
            return new JsonResponse(null, 204);
        } catch (\RuntimeException $e) {
            return new JsonResponse(['error' => 'Commande Spotify refusée ou appareil indisponible.'], 502);
        }
    }

    #[Route('/player', methods: ['GET'])]
    public function player(): JsonResponse
    {
        return new JsonResponse($this->spotify->playback());
    }

    #[Route('/queue', methods: ['GET'])]
    public function queue(): JsonResponse
    {
        return new JsonResponse($this->spotify->queue());
    }

    #[Route('/preferred-device', methods: ['GET','PUT'])]
    public function preferredDevice(Request $request): JsonResponse
    {
        if ($request->isMethod('PUT')) {
            $id=$request->toArray()['deviceId']??null;
            if (!is_string($id) || strlen($id)>256) return new JsonResponse(['error'=>'Appareil invalide'],422);
            try { $this->spotify->savePreferredDevice($id); }
            catch (\Throwable) { return new JsonResponse(['error'=>'Appareil Spotify indisponible'],409); }
        }
        return new JsonResponse(['deviceId'=>$this->spotify->preferredDevice()]);
    }

    #[Route('/devices', methods: ['GET'])]
    public function devices(): JsonResponse
    {
        return new JsonResponse($this->spotify->devices());
    }

    #[Route('/volume', methods: ['PUT'])]
    public function volume(Request $request): JsonResponse
    {
        $this->spotify->setVolume((int) ($request->toArray()['volume'] ?? 0));
        return new JsonResponse(null, 204);
    }

    #[Route('/shuffle', methods: ['PUT'])]
    public function shuffle(Request $request): JsonResponse
    {
        $this->spotify->setShuffle((bool) ($request->toArray()['enabled'] ?? false));
        return new JsonResponse(null, 204);
    }

    #[Route('/repeat', methods: ['PUT'])]
    public function repeat(Request $request): JsonResponse
    {
        $this->spotify->setRepeat((string) ($request->toArray()['state'] ?? 'off'));
        return new JsonResponse(null, 204);
    }

    #[Route('/device', methods: ['PUT'])]
    public function device(Request $request): JsonResponse
    {
        $this->spotify->transfer((string) ($request->toArray()['deviceId'] ?? ''));
        return new JsonResponse(null, 204);
    }

    #[Route('/player/{command}', requirements: ['command' => 'play|pause|next|previous'], methods: ['POST'])]
    public function command(string $command): JsonResponse
    {
        $this->spotify->command($command);
        return new JsonResponse(null, 204);
    }
}
