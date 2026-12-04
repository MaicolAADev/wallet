<?php

declare(strict_types=1);

namespace Tests;

use Throwable;

/** Aserciones mínimas (el proyecto no usa Composer, así que no hay PHPUnit). */
abstract class TestCase
{
    protected function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        if ($expected !== $actual) {
            throw new AssertionFailed(trim($message . ' Se esperaba ' . var_export($expected, true)
                . ' y se obtuvo ' . var_export($actual, true) . '.'));
        }
    }

    protected function assertTrue(bool $condition, string $message = 'Se esperaba true.'): void
    {
        $this->assertSame(true, $condition, $message);
    }

    protected function assertFalse(bool $condition, string $message = 'Se esperaba false.'): void
    {
        $this->assertSame(false, $condition, $message);
    }

    /**
     * @param class-string<Throwable> $exceptionClass
     * @param callable(): mixed       $callback
     */
    protected function assertThrows(string $exceptionClass, callable $callback): void
    {
        try {
            $callback();
        } catch (Throwable $e) {
            if ($e instanceof $exceptionClass) {
                return;
            }
            throw new AssertionFailed("Se esperaba {$exceptionClass} y se lanzó " . $e::class . ': ' . $e->getMessage());
        }
        throw new AssertionFailed("Se esperaba {$exceptionClass} y no se lanzó ninguna excepción.");
    }
}
