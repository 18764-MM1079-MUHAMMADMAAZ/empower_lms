<?php

namespace App\Modules\Courses\Data;

/** A video at an approved host. The pasted address is never used itself, only the ID found in it. */
final readonly class VideoLink
{
    /** Where the player pages come from; the content security policy allows only these. */
    public const PLAYER_ORIGINS = ['https://www.youtube-nocookie.com', 'https://player.vimeo.com'];

    private function __construct(public string $host, public string $id, public ?string $key) {}

    /** Null when the address is not a video at YouTube or Vimeo. */
    public static function fromUrl(string $url): ?self
    {
        $parts = parse_url(trim($url));

        if (! is_array($parts) || ! in_array($parts['scheme'] ?? '', ['https', 'http'], true)) {
            return null;
        }

        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        return match (strtolower($parts['host'] ?? '')) {
            'youtu.be' => self::youTube(ltrim($path, '/')),
            'youtube.com', 'www.youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com' => $path === '/watch'
                ? self::youTube($query['v'] ?? null)
                : (preg_match('~\A/(?:embed|shorts|live)/([^/]+)/?\z~', $path, $match) === 1 ? self::youTube($match[1]) : null),
            'vimeo.com', 'www.vimeo.com' => preg_match('~\A/(\d+)(?:/([^/]+))?/?\z~', $path, $match) === 1 ? self::vimeo($match[1], $match[2] ?? $query['h'] ?? null) : null,
            'player.vimeo.com' => preg_match('~\A/video/(\d+)/?\z~', $path, $match) === 1 ? self::vimeo($match[1], $query['h'] ?? null) : null,
            default => null,
        };
    }

    public static function stored(string $host, string $id, ?string $key): self
    {
        return new self($host, $id, $key);
    }

    public function playerUrl(): string
    {
        return $this->host === 'youtube'
            ? 'https://www.youtube-nocookie.com/embed/'.$this->id.'?rel=0'
            : 'https://player.vimeo.com/video/'.$this->id.'?dnt=1'.($this->key === null ? '' : '&h='.$this->key);
    }

    /** The address shown again in the edit form. */
    public function pageUrl(): string
    {
        return $this->host === 'youtube'
            ? 'https://www.youtube.com/watch?v='.$this->id
            : 'https://vimeo.com/'.$this->id.($this->key === null ? '' : '/'.$this->key);
    }

    private static function youTube(mixed $id): ?self
    {
        return is_string($id) && preg_match('/\A[A-Za-z0-9_-]{11}\z/', $id) === 1 ? new self('youtube', $id, null) : null;
    }

    private static function vimeo(string $id, mixed $key): ?self
    {
        if (strlen($id) > 20 || ($key !== null && (! is_string($key) || preg_match('/\A[a-f0-9]{6,40}\z/', $key) !== 1))) {
            return null;
        }

        return new self('vimeo', $id, $key);
    }
}
