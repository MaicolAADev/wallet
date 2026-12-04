<?php
/**
 * Punto de arranque común: lo incluyen todas las páginas de public/.
 *
 * - Carga la configuración desde .env
 * - Registra un manejador de errores
 * - Inicia la sesión (para CSRF y mensajes flash)
 * - Expone helpers pequeños: db(), repo(), stripe(), wallet(), e(), money(), etc.
 */

declare(strict_types=1);

require_once __DIR__ . '/StripeClient.php';
require_once __DIR__ . '/WalletRepository.php';
require_once __DIR__ . '/WalletService.php';

// ---------------------------------------------------------------------
// Configuración (.env)
// ---------------------------------------------------------------------

$envFile = __DIR__ . '/../.env';
if (!is_file($envFile)) {
    http_response_code(500);
    exit('Falta el archivo .env. Copia .env.example como .env y completa los valores.');
}

foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = array_map('trim', explode('=', $line, 2));
    $_ENV[$key] = trim($value, "\"'");
}

/** Lee una variable de configuración. Falla si es obligatoria y no existe. */
function env(string $key, ?string $default = null): string
{
    $value = $_ENV[$key] ?? $default;
    if ($value === null) {
        throw new RuntimeException("Falta la variable de configuración {$key} en .env");
    }
    return $value;
}

// Las fechas se muestran en la hora local, no en UTC.
date_default_timezone_set(env('APP_TIMEZONE', 'America/Bogota'));

// ---------------------------------------------------------------------
// Errores
// ---------------------------------------------------------------------

set_exception_handler(function (Throwable $e): void {
    error_log((string) $e);
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detail = env('APP_DEBUG', 'false') === 'true' ? '<pre>' . e($e->getMessage()) . '</pre>' : '';
    echo '<h1>Ocurrió un error inesperado</h1>' . $detail;
});

// El webhook no necesita sesión ni cookies.
if (!defined('SKIP_SESSION')) {
    session_start();
}

// ---------------------------------------------------------------------
// Servicios (se crean una sola vez por petición)
// ---------------------------------------------------------------------

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'pgsql:host=%s;port=%s;dbname=%s',
            env('DB_HOST', '127.0.0.1'),
            env('DB_PORT', '5432'),
            env('DB_NAME')
        );
        $pdo = new PDO($dsn, env('DB_USER'), env('DB_PASSWORD', ''), [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}

function stripe(): StripeClient
{
    static $client = null;
    return $client ??= new StripeClient(env('STRIPE_SECRET_KEY'), env('CURL_CA_BUNDLE', ''));
}

/** Repositorio con todas las consultas SQL. */
function repo(): WalletRepository
{
    static $repository = null;
    return $repository ??= new WalletRepository(db());
}

/** Lógica de negocio (sincronizar con Stripe, abonar saldo). */
function wallet(): WalletService
{
    static $service = null;
    return $service ??= new WalletService(repo());
}

// ---------------------------------------------------------------------
// Helpers de vista
// ---------------------------------------------------------------------

/**
 * Muestra una vista de la carpeta view/ (cada vista es una página HTML completa).
 * Cada clave de $data queda disponible como variable en la vista:
 * render('status', ['local' => $tx]) crea $local.
 */
function render(string $view, array $data = []): void
{
    extract($data);
    require __DIR__ . '/../view/' . $view . '.php';
}

/** Escapa texto para imprimirlo en HTML. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Convierte centavos a texto: 1250, 'usd' -> "$12.50 USD". */
function money(int $cents, string $currency): string
{
    return '$' . number_format($cents / 100, 2) . ' ' . strtoupper($currency);
}

/** URL absoluta dentro de la app, p. ej. app_url('success.php'). */
function app_url(string $path = ''): string
{
    return rtrim(env('APP_URL'), '/') . '/' . ltrim($path, '/');
}

/** Badge de Bootstrap para un estado (interno o de Stripe). */
function status_badge(?string $status): string
{
    $map = [
        // estados internos
        'pending'    => ['warning', 'Pendiente'],
        'processing' => ['info', 'En proceso'],
        'succeeded'  => ['success', 'Exitosa'],
        'failed'     => ['danger', 'Fallida'],
        'canceled'   => ['secondary', 'Cancelada'],
        'expired'    => ['secondary', 'Expirada'],
        // estados propios de Stripe
        'paid'                    => ['success', 'paid'],
        'unpaid'                  => ['warning', 'unpaid'],
        'complete'                => ['success', 'complete'],
        'open'                    => ['warning', 'open'],
        'requires_payment_method' => ['warning', 'requires_payment_method'],
        'requires_action'         => ['warning', 'requires_action'],
        'requires_confirmation'   => ['warning', 'requires_confirmation'],
    ];
    [$color, $label] = $map[$status] ?? ['light text-dark', $status ?? '—'];
    return '<span class="badge text-bg-' . $color . '">' . e($label) . '</span>';
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** Guarda un mensaje para mostrarlo en la siguiente página (patrón PRG). */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** Devuelve y borra los mensajes flash pendientes. */
function pull_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

// ---------------------------------------------------------------------
// CSRF
// ---------------------------------------------------------------------

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Corta la petición si el token del formulario no coincide con el de la sesión. */
function csrf_check(): void
{
    if (!hash_equals(csrf_token(), (string) ($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('La sesión expiró. Vuelve atrás, recarga la página e intenta de nuevo.');
    }
}
