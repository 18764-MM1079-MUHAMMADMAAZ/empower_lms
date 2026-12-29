<?php

namespace App\Modules\Notifications\Data;

use App\Modules\Companies\Enums\Portal;

/** What the bell shows. It keeps the name of the page, not its address, which can change. */
final readonly class Notice
{
    /**
     * @param  array<string, int|string>  $parameters  of the route
     * @param  int|null  $companyId  the practice in which the page must be opened
     */
    public function __construct(
        public string $title,
        public string $message,
        public Portal $portal,
        public string $route,
        public array $parameters = [],
        public ?int $companyId = null,
    ) {}

    /** @return array{title: string, message: string, portal: string, route: string, parameters: array<string, int|string>, company_id: int|null} */
    public function toArray(): array
    {
        return ['title' => $this->title, 'message' => $this->message, 'portal' => $this->portal->value, 'route' => $this->route, 'parameters' => $this->parameters, 'company_id' => $this->companyId];
    }
}
