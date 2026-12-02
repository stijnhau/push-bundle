<?php

declare(strict_types=1);

namespace Stijnhau\PushBundle;

/**
 * What one notification shows, already in the recipient's language. Serialized
 * to JSON as the push payload; the bundle's service worker reads it.
 */
final readonly class PushMessage implements \JsonSerializable
{
    public function __construct(
        public string $title,
        public string $body,
        /** Where a click goes: a path or a URL on this site (the service worker ignores anything off-site). */
        public string $url = '/',
        /** Notifications with the same tag replace each other instead of piling up. */
        public ?string $tag = null,
    ) {
    }

    /**
     * @return array{title: string, body: string, url: string, tag: ?string}
     */
    public function jsonSerialize(): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'url' => $this->url, 'tag' => $this->tag];
    }
}
