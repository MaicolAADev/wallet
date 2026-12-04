<?php

declare(strict_types=1);

namespace App\View;

use App\Enums\TransactionStatus;
use App\Http\Response;
use App\Http\Session;
use App\Http\UrlGenerator;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Throwable;

/**
 * Renderiza las plantillas de views/ dentro del layout común.
 * Dentro de una plantilla, $this es esta clase y da acceso a los helpers
 * (e(), url(), csrfField(), date(), statusBadge()).
 */
final class View
{
    private const LAYOUT = 'layout';

    public function __construct(
        private readonly string $templatesDir,
        private readonly Session $session,
        private readonly UrlGenerator $urls,
    ) {
    }

    /**
     * @param string               $activeNav ruta del menú que se marca como activa (Paths::*)
     * @param array<string, mixed> $params    variables de la plantilla
     */
    public function render(string $template, string $title, string $activeNav, array $params = [], int $status = 200): Response
    {
        $content = $this->capture($template, $params);
        $page = $this->capture(self::LAYOUT, [
            'title' => $title,
            'activeNav' => $activeNav,
            'content' => $content,
            'flashes' => $this->session->pullFlashes(),
        ]);

        return Response::html($page, $status);
    }

    public function error(int $status, string $message): Response
    {
        return $this->render('errors/error', 'Error', '', ['status' => $status, 'message' => $message], $status);
    }

    // -----------------------------------------------------------------
    // Helpers para las plantillas
    // -----------------------------------------------------------------

    /** Escapa texto para HTML. */
    public function e(string|int|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, string|int> $query */
    public function url(string $path, array $query = []): string
    {
        return $this->e($this->urls->path($path, $query));
    }

    public function csrfField(): string
    {
        return '<input type="hidden" name="csrf" value="' . $this->e($this->session->csrfToken()) . '">';
    }

    /** Fecha en la zona horaria de la app. Acepta DateTimeImmutable o timestamp Unix (Stripe). */
    public function date(DateTimeImmutable|int $value, string $format = 'Y-m-d H:i'): string
    {
        $date = is_int($value) ? new DateTimeImmutable('@' . $value) : $value;
        return $this->e($date->setTimezone(new DateTimeZone(date_default_timezone_get()))->format($format));
    }

    public function statusBadge(TransactionStatus $status): string
    {
        return '<span class="badge text-bg-' . $status->color() . '">' . $this->e($status->label()) . '</span>';
    }

    /** Estado tal como lo reporta Stripe (texto libre). */
    public function stripeBadge(string $status): string
    {
        return '<span class="badge text-bg-light border font-monospace">' . $this->e($status) . '</span>';
    }

    /** @param array<string, mixed> $params */
    private function capture(string $template, array $params): string
    {
        $file = $this->templatesDir . '/' . $template . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("No existe la plantilla {$template}.");
        }

        extract($params, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
