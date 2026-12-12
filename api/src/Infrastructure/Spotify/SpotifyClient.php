<?php

namespace App\Infrastructure\Spotify;

use App\Infrastructure\OAuth\RefreshTokenStore;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class SpotifyClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private RefreshTokenStore $tokens,
        #[Autowire('%env(string:SPOTIFY_CLIENT_ID)%')] private string $clientId,
        #[Autowire('%env(string:SPOTIFY_CLIENT_SECRET)%')] private string $clientSecret,
    ) {}

    public function isConfigured(): bool
    {
        return '' !== $this->clientId && '' !== $this->clientSecret && null !== $this->tokens->get('spotify');
    }

    public function exchangeCode(string $code, string $redirectUri): void
    {
        $data = $this->httpClient->request('POST', 'https://accounts.spotify.com/api/token', [
            'auth_basic' => [$this->clientId, $this->clientSecret],
            'timeout' => 5, 'max_duration' => 8,
            'body' => ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUri],
        ])->toArray();

        $this->tokens->put('spotify', (string) $data['refresh_token']);
    }

    public function playback(): ?array
    {
        $response = $this->request('GET', '/v1/me/player');
        return [] === $response ? null : $response;
    }

    public function command(string $command): void
    {
        $method = in_array($command, ['play', 'pause'], true) ? 'PUT' : 'POST';
        $path = match ($command) {
            'play' => '/v1/me/player/play',
            'pause' => '/v1/me/player/pause',
            'next' => '/v1/me/player/next',
            'previous' => '/v1/me/player/previous',
            default => throw new \InvalidArgumentException('Unsupported Spotify command.'),
        };

        $deviceId = $this->playback()['device']['id'] ?? null;
        $query = is_string($deviceId) && '' !== $deviceId ? '?device_id='.rawurlencode($deviceId) : '';
        $this->request($method, $path.$query);
    }

    public function queue(): array
    {
        return $this->request('GET', '/v1/me/player/queue');
    }

    public function devices(): array
    {
        return $this->request('GET', '/v1/me/player/devices');
    }

    public function setVolume(int $volume): void
    {
        $this->request('PUT', '/v1/me/player/volume?volume_percent='.max(0, min(100, $volume)));
    }

    public function setShuffle(bool $enabled): void
    {
        $this->request('PUT', '/v1/me/player/shuffle?state='.($enabled ? 'true' : 'false'));
    }

    public function setRepeat(string $state): void
    {
        if (!in_array($state, ['off', 'context', 'track'], true)) {
            throw new \InvalidArgumentException('Unsupported repeat state.');
        }
        $this->request('PUT', '/v1/me/player/repeat?state='.$state);
    }

    public function transfer(string $deviceId): void
    {
        $this->request('PUT', '/v1/me/player', ['device_ids' => [$deviceId], 'play' => true]);
    }

    public function search(string $query, string $type): array
    {
        return $this->request('GET', '/v1/search?'.http_build_query(['q' => $query, 'type' => $type, 'limit' => 5]));
    }

    public function playUri(string $uri, string $deviceId): void
    {
        $body = str_starts_with($uri, 'spotify:track:') ? ['uris' => [$uri]] : ['context_uri' => $uri];
        $this->request('PUT', '/v1/me/player/play?device_id='.rawurlencode($deviceId), $body);
    }

    public function enqueue(string $uri, string $deviceId): void
    {
        $this->request('POST', '/v1/me/player/queue?'.http_build_query(['uri' => $uri, 'device_id' => $deviceId]));
    }

    public function library(string $kind): array
    {
        $path = match ($kind) {
            'playlists' => '/v1/me/playlists?limit=20',
            'favorites' => '/v1/me/tracks?limit=20',
            'recent' => '/v1/me/player/recently-played?limit=20',
            default => throw new \InvalidArgumentException('Unsupported library category.'),
        };
        return $this->request('GET', $path);
    }

    private function request(string $method, string $path, ?array $json = null): array
    {
        $refreshToken = $this->tokens->get('spotify');
        if (null === $refreshToken) throw new \RuntimeException('Spotify is not connected.');

        $data = $this->httpClient->request('POST', 'https://accounts.spotify.com/api/token', [
            'auth_basic' => [$this->clientId, $this->clientSecret],
            'timeout' => 5, 'max_duration' => 8,
            'body' => ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken],
        ])->toArray();

        if (isset($data['refresh_token'])) $this->tokens->put('spotify', (string) $data['refresh_token']);

        $options = ['auth_bearer' => (string) $data['access_token'], 'timeout' => 5, 'max_duration' => 8];
        if (null !== $json) $options['json'] = $json;
        $response = $this->httpClient->request($method, 'https://api.spotify.com'.$path, $options);
        $status = $response->getStatusCode();
        $content = $response->getContent(false);

        if ($status >= 400) {
            $error = json_decode($content, true);
            $message = $error['error']['message'] ?? $error['error_description'] ?? $content ?: 'Spotify API error.';
            throw new \RuntimeException(sprintf('Spotify API %d: %s', $status, $message));
        }

        if ('' === trim($content) || 'null' === trim($content)) {
            return [];
        }

        $decoded = json_decode($content, true);

        // Spotify control endpoints may return a successful 2xx response
        // without a JSON object/array payload. The HTTP status is authoritative.
        return is_array($decoded) ? $decoded : [];
    }
}
