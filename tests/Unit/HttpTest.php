<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config\AdminConfig;
use App\Exceptions\HttpException;
use App\Http\BasicAuthGuard;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Http\UrlGenerator;
use Tests\TestCase;

final class HttpTest extends TestCase
{
    public function testRouterMatchesMethodAndPath(): void
    {
        $router = new Router();
        $router->get('/deposits/new', fn (Request $r) => Response::html('form'));
        $router->post('/webhooks/stripe', fn (Request $r) => Response::json([]), requiresAuth: false);

        $this->assertSame('form', $router->match('GET', '/deposits/new')->handle(self::request())->body());
        $this->assertFalse($router->match('POST', '/webhooks/stripe')->requiresAuth);
        $this->assertThrows(HttpException::class, fn () => $router->match('GET', '/no-existe'));
        $this->assertThrows(HttpException::class, fn () => $router->match('GET', '/webhooks/stripe'));
    }

    public function testRequestReturnsTypedValues(): void
    {
        $request = self::request(query: ['user_id' => '7', 'bad' => ['array'], 'big' => '99999999999']);

        $this->assertSame(7, $request->queryInt('user_id'));
        $this->assertSame('', $request->query('bad'));
        $this->assertSame(null, $request->queryInt('big'));
        $this->assertSame(null, $request->queryInt('missing'));
    }

    public function testBasicAuthGuard(): void
    {
        $guard = new BasicAuthGuard(new AdminConfig('admin', 'secreto'));

        $this->assertTrue($guard->check(self::request(server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'secreto'])));
        $this->assertTrue($guard->check(self::request(server: ['HTTP_AUTHORIZATION' => 'Basic ' . base64_encode('admin:secreto')])));
        $this->assertFalse($guard->check(self::request(server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'otra'])));
        $this->assertFalse($guard->check(self::request()));
        $this->assertSame(401, $guard->challenge()->status());
    }

    public function testUrlGeneratorSupportsSubfolder(): void
    {
        $urls = new UrlGenerator('https://example.com/wallet/');

        $this->assertSame('/wallet/payments/status?id=15', $urls->path('/payments/status', ['id' => 15]));
        $this->assertSame('https://example.com/wallet/deposits/success', $urls->absolute('/deposits/success'));
        $this->assertSame('/deposits/new', $urls->routePath('/wallet/deposits/new'));
        $this->assertSame('/', $urls->routePath('/wallet/'));
        $this->assertSame('/wallet/', $urls->cookiePath());
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, mixed> $server
     */
    private static function request(array $query = [], array $server = []): Request
    {
        return new Request('GET', '/', $query, [], $server, '');
    }
}
