<?php

declare(strict_types=1);

namespace App\Http;

use Closure;

final class Route
{
    /** @param Closure(Request): Response $handler */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly Closure $handler,
        public readonly bool $requiresAuth,
    ) {
    }

    public function handle(Request $request): Response
    {
        return ($this->handler)($request);
    }
}
