<?php
/**
 * Arranque común de las páginas de public/: constantes, configuración,
 * autoload, manejo de errores, sesión y helpers.
 */

declare(strict_types=1);

require_once __DIR__ . '/constants.php';
require_once __DIR__ . '/Config.php';

spl_autoload_register(function (string $class): void {
    foreach (AUTOLOAD_FOLDERS as $folder) {
        $file = __DIR__ . "/{$folder}/{$class}.php";
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

/**
 * Devuelve un texto de labels.php reemplazando sus parámetros (:id, :name...).
 *
 * @param string                    $key    Clave del texto, por ejemplo 'lookup.not_found'.
 * @param array<string, string|int> $params Valores de los parámetros.
 * @return string Texto final, o la clave si no existe.
 */
function label(string $key, array $params = []): string
{
    static $labels = null;
    $labels ??= require __DIR__ . '/labels.php';

    $replacements = [];
    foreach ($params as $name => $value) {
        $replacements[":{$name}"] = $value;
    }
    return strtr($labels[$key] ?? $key, $replacements);
}

$envFile = __DIR__ . '/../.env';
if (!is_file($envFile)) {
    http_response_code(500);
    exit(label('app.env_missing'));
}

Config::load($envFile);
date_default_timezone_set(Config::timezone());

set_exception_handler(function (Throwable $e): void {
    error_log($e->__toString());
    if (!headers_sent()) {
        http_response_code(500);
    }
    $detail = Config::debug() ? '<pre>' . e($e->getMessage()) . '</pre>' : '';
    echo '<h1>' . e(label('app.unexpected_error')) . '</h1>' . $detail;
});

if (!defined('SKIP_SESSION')) {
    session_start();
}

/**
 * Conexión a PostgreSQL, compartida durante toda la petición.
 *
 * @return PDO
 */
function db(): PDO
{
    static $pdo = null;
    return $pdo ??= new PDO(Config::dbDsn(), Config::dbUser(), Config::dbPassword(), [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
}

/**
 * Cliente de la API de Stripe.
 *
 * @return StripeClient
 */
function stripe(): StripeClient
{
    static $client = null;
    return $client ??= new StripeClient(Config::stripeSecretKey(), Config::curlCaBundle());
}

/**
 * Repositorio de usuarios y billeteras.
 *
 * @return UserRepository
 */
function userRepository(): UserRepository
{
    static $repository = null;
    return $repository ??= new UserRepository(db());
}

/**
 * Repositorio de transacciones.
 *
 * @return TransactionRepository
 */
function transactionRepository(): TransactionRepository
{
    static $repository = null;
    return $repository ??= new TransactionRepository(db());
}

/**
 * Repositorio de eventos de webhook.
 *
 * @return WebhookEventRepository
 */
function webhookEventRepository(): WebhookEventRepository
{
    static $repository = null;
    return $repository ??= new WebhookEventRepository(db());
}

/**
 * Servicio de depósitos y billeteras.
 *
 * @return WalletService
 */
function walletService(): WalletService
{
    static $service = null;
    return $service ??= new WalletService(transactionRepository(), userRepository(), stripe(), Config::appUrl());
}

/**
 * Servicio que procesa los webhooks de Stripe.
 *
 * @return WebhookService
 */
function webhookService(): WebhookService
{
    static $service = null;
    return $service ??= new WebhookService(webhookEventRepository(), walletService(), Config::stripeWebhookSecret());
}

/**
 * Muestra una vista de view/. Cada clave de $data queda como variable en la vista.
 *
 * @param string               $view Nombre de la vista sin extensión.
 * @param array<string, mixed> $data Variables para la vista.
 * @return void
 */
function render(string $view, array $data = []): void
{
    extract($data);
    require __DIR__ . '/../view/' . $view . '.php';
}

/**
 * Texto enviado por POST o GET, sin espacios a los lados.
 *
 * @param string $name Nombre del campo.
 * @return string Valor del campo, o '' si no viene o no es texto.
 */
function input_string(string $name): string
{
    $value = $_POST[$name] ?? $_GET[$name] ?? '';
    return is_string($value) ? trim($value) : '';
}

/**
 * Entero positivo enviado por POST o GET.
 *
 * @param string $name Nombre del campo.
 * @return int|null Valor del campo, o null si no viene o no es un ID válido.
 */
function input_int(string $name): ?int
{
    return positive_int(input_string($name));
}

/**
 * Valida un ID entero entre 1 y el máximo de una columna INTEGER de PostgreSQL.
 * Acepta texto ("15"), como llega de un formulario o de la metadata de Stripe.
 *
 * @param mixed $value
 * @return int|null El entero, o null si no es un ID válido.
 */
function positive_int(mixed $value): ?int
{
    $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => MAX_DB_INT]]);
    return $int === false ? null : $int;
}

/**
 * Escapa un texto para imprimirlo en HTML.
 *
 * @param string|null $value
 * @return string
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
}

/**
 * Formatea un monto en centavos: 1250, 'usd' -> "$12.50 USD".
 *
 * @param int    $cents    Monto en centavos.
 * @param string $currency Código de la moneda.
 * @return string
 */
function money(int $cents, string $currency): string
{
    $symbol = CURRENCY_SYMBOLS[strtolower($currency)] ?? '';
    return $symbol . number_format($cents / 100, 2) . ' ' . strtoupper($currency);
}

/**
 * Badge de Bootstrap para un estado interno o de Stripe.
 *
 * @param string|null $status
 * @return string HTML del badge.
 */
function status_badge(?string $status): string
{
    $known = $status !== null && isset(STATUS_COLORS[$status]);
    $color = $known ? STATUS_COLORS[$status] : STATUS_UNKNOWN_COLOR;
    $text = $known ? label("status.{$status}") : ($status ?? label('status.unknown'));
    return '<span class="badge text-bg-' . $color . '">' . e($text) . '</span>';
}

/**
 * Redirige con 303 y termina la petición.
 *
 * @param string $path URL de destino.
 * @return never
 */
function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/**
 * Guarda un mensaje para mostrarlo en la siguiente página.
 *
 * @param string $type    Tipo de alerta de Bootstrap (success, warning, danger...).
 * @param string $message
 * @return void
 */
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Devuelve y borra los mensajes flash pendientes.
 *
 * @return array<int, array{type: string, message: string}>
 */
function pull_flash(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/**
 * Token CSRF de la sesión; se crea la primera vez.
 *
 * @return string
 */
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/**
 * Campo oculto con el token CSRF para los formularios.
 *
 * @return string HTML del campo.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/**
 * Termina la petición con 419 si el token del formulario no coincide con el de la sesión.
 *
 * @return void
 */
function csrf_check(): void
{
    if (!hash_equals(csrf_token(), input_string('csrf'))) {
        http_response_code(419);
        exit(label('app.session_expired'));
    }
}
