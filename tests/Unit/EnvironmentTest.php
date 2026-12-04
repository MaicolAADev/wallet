<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\Config;
use App\Config\Environment;
use App\Exceptions\ConfigurationException;
use Tests\TestCase;

final class EnvironmentTest extends TestCase
{
    public function testParsesQuotesAndInlineComments(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($file, implode(PHP_EOL, [
            '# comentario',
            'WALLET_TEST_PLAIN=valor # comentario al final',
            'WALLET_TEST_QUOTED="con # numeral"',
            "WALLET_TEST_SINGLE='simple'",
            'WALLET_TEST_EMPTY=',
            'línea inválida',
        ]));

        try {
            $env = Environment::load($file);
            $this->assertSame('valor', $env->get('WALLET_TEST_PLAIN'));
            $this->assertSame('con # numeral', $env->get('WALLET_TEST_QUOTED'));
            $this->assertSame('simple', $env->get('WALLET_TEST_SINGLE'));
            $this->assertSame('por defecto', $env->get('WALLET_TEST_EMPTY', 'por defecto'));
        } finally {
            unlink($file);
        }
    }

    public function testRequiredVariablesFailWhenEmpty(): void
    {
        $env = Environment::fromArray(['EMPTY' => '']);
        $this->assertThrows(ConfigurationException::class, fn () => $env->require('EMPTY'));
        $this->assertThrows(ConfigurationException::class, fn () => $env->require('MISSING'));
    }

    public function testBuildsTypedConfig(): void
    {
        $config = Config::fromEnvironment(Environment::fromArray(self::validValues()));

        $this->assertSame('http://localhost:8000', $config->app->url);
        $this->assertSame(5433, $config->database->port);
        $this->assertTrue($config->app->debug);
        $this->assertFalse($config->app->isHttps());
    }

    public function testAdminPasswordIsMandatory(): void
    {
        $values = self::validValues();
        $values['ADMIN_PASSWORD'] = '';
        $this->assertThrows(ConfigurationException::class, fn () => Config::fromEnvironment(Environment::fromArray($values)));
    }

    public function testRejectsInvalidUrlAndTimezone(): void
    {
        foreach (['APP_URL' => 'no-es-url', 'APP_TIMEZONE' => 'Marte/Base'] as $key => $value) {
            $values = self::validValues();
            $values[$key] = $value;
            $this->assertThrows(ConfigurationException::class, fn () => Config::fromEnvironment(Environment::fromArray($values)));
        }
    }

    /** @return array<string, string> */
    private static function validValues(): array
    {
        return [
            'APP_URL' => 'http://localhost:8000/',
            'APP_DEBUG' => 'true',
            'DB_PORT' => '5433',
            'DB_NAME' => 'stripe_wallet',
            'DB_USER' => 'postgres',
            'STRIPE_SECRET_KEY' => 'sk_test_abc',
            'ADMIN_USER' => 'admin',
            'ADMIN_PASSWORD' => 'secreto',
        ];
    }
}
