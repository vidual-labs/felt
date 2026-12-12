<?php

declare(strict_types=1);

namespace App\Connectors\Data;

final readonly class CrawledPage
{
    /**
     * @param  list<string>  $headings
     */
    public function __construct(
        public string $url,
        public string $title,
        public string $description,
        public array $headings,
        public string $text,
    ) {}

    /**
     * @return array{url: string, title: string, description: string, headings: list<string>, text: string}
     */
    public function toArray(int $maxText = 3000): array
    {
        return [
            'url' => $this->url,
            'title' => $this->title,
            'description' => $this->description,
            'headings' => array_slice($this->headings, 0, 15),
            'text' => mb_substr($this->text, 0, $maxText),
        ];
    }
}
