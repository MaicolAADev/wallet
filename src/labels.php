<?php
/**
 * Textos de la aplicación: mensajes al usuario, nombres de estados y errores.
 *
 * Se leen con label('clave', ['param' => valor]); cada ":param" del texto se
 * reemplaza por su valor. Ejemplo:
 *   label('deposit.canceled', ['id' => 15])
 *   -> "Cancelaste el pago. La transacción #15 queda pendiente..."
 */

return [
    'app.env_missing'      => 'Falta el archivo .env. Copia .env.example como .env y completa los valores.',
    'app.config_missing'   => 'Falta la variable de configuración :key en .env',
    'app.unexpected_error' => 'Ocurrió un error inesperado',
    'app.session_expired'  => 'La sesión expiró. Vuelve atrás, recarga la página e intenta de nuevo.',

    'status.pending'    => 'Pendiente',
    'status.processing' => 'En proceso',
    'status.succeeded'  => 'Exitosa',
    'status.failed'     => 'Fallida',
    'status.canceled'   => 'Cancelada',
    'status.expired'    => 'Expirada',
    'status.paid'                    => 'Pagada',
    'status.no_payment_required'     => 'Sin cobro',
    'status.unpaid'                  => 'Sin pagar',
    'status.complete'                => 'Completa',
    'status.open'                    => 'Abierta',
    'status.requires_payment_method' => 'Requiere método de pago',
    'status.requires_action'         => 'Requiere autenticación',
    'status.requires_confirmation'   => 'Requiere confirmación',
    'status.requires_capture'        => 'Requiere captura',
    'status.unknown'                 => '—',

    'deposit.canceled'       => 'Cancelaste el pago. La transacción #:id queda pendiente hasta que la sesión de Stripe expire.',
    'deposit.invalid_user'   => 'Selecciona un usuario válido.',
    'deposit.invalid_amount' => 'Ingresa un monto válido, con máximo dos decimales.',
    'deposit.amount_range'   => 'El monto debe estar entre :min y :max.',
    'deposit.stripe_error'   => 'Stripe no pudo crear la sesión de pago: :error',

    'checkout.product_name' => 'Recarga de billetera',
    'checkout.description'  => 'Depósito #:id para :name',

    'lookup.invalid_id'       => 'El ID no tiene un formato válido. Debe empezar por pi_, cs_test_ o cs_live_, o ser un número de transacción.',
    'lookup.not_found'        => 'No existe la transacción #:id.',
    'lookup.no_stripe_id'     => 'La transacción #:id no tiene ID de Stripe: la sesión de pago no se llegó a crear.',
    'lookup.stripe_not_found' => 'Stripe no encontró ninguna transacción con ese ID.',
    'lookup.stripe_error'     => 'Stripe respondió con un error: :error',
    'lookup.foreign'          => 'Esta transacción de Stripe no corresponde a ningún depósito de la app.',
    'lookup.synced'           => 'Transacción #:id sincronizada. Estado actual: :status.',
    'lookup.synced_credited'  => 'Transacción #:id sincronizada. Estado actual: :status (abonada a la billetera).',

    'success.invalid_session' => 'Falta el ID de la sesión de pago o no es válido.',
    'success.stripe_error'    => 'No se pudo consultar el pago en Stripe: :error',

    'webhook.method_not_allowed'   => 'Método no permitido',
    'webhook.invalid_signature'    => 'Firma inválida',
    'webhook.processing_failed'    => 'No se pudo procesar el evento',
    'webhook.rejected_log'         => 'Webhook rechazado: :reason',
    'webhook.failed_log'           => 'Error procesando el webhook :id: :error',
    'webhook.signature_incomplete' => 'Header Stripe-Signature incompleto',
    'webhook.signature_expired'    => 'El timestamp de la firma está fuera de la tolerancia',
    'webhook.signature_mismatch'   => 'La firma no coincide',
    'webhook.invalid_event'        => 'El cuerpo del webhook no es un evento válido',

    'stripe.connection_failed' => 'No se pudo conectar con Stripe: :error',
    'stripe.invalid_response'  => 'Respuesta inválida de Stripe (HTTP :code)',
    'stripe.unknown_error'     => 'Error desconocido',

    'wallet.transaction_not_found' => 'La transacción #:id no existe',
];
