# Stripe Wallet

Aplicación en **PHP puro** (sin framework ni Composer) que integra **Stripe** como pasarela de pago para recargar la billetera de los usuarios de una plataforma.

- Los usuarios depositan con **Stripe Checkout** (página de pago hospedada por Stripe).
- Un **webhook** recibe los cambios de estado de cada pago y, cuando un pago se confirma, abona el monto a la billetera.
- Una pantalla de **consulta** busca el estado de cualquier transacción en la API de Stripe a partir de su ID.

Frontend con Bootstrap 5 y base de datos PostgreSQL.

---

## Requisitos

| Requisito | Versión | Notas |
|---|---|---|
| PHP | 8.1 o superior | Extensiones `curl` y `pdo_pgsql` activas en `php.ini` |
| PostgreSQL | 13 o superior | |
| Cuenta de Stripe | modo test |
| Stripe CLI | última | Para recibir webhooks en `localhost` |


## Instalación

### 1. Configuración

```bash
cp .env.example .env
```

Edita `.env`:

| Variable | Descripción |
|---|---|
| `APP_URL` | URL donde corre la app. Stripe vuelve a ella después del pago. |
| `APP_CURRENCY` | Moneda de las billeteras (`usd`). |
| `APP_TIMEZONE` | Zona horaria para mostrar las fechas (`America/Bogota`). |
| `APP_DEBUG` | `true` muestra el detalle de los errores. Usa `false` en producción. |
| `DB_*` | Conexión a PostgreSQL. |
| `STRIPE_SECRET_KEY` | Llave secreta de prueba (`sk_test_...`), en [Dashboard → Developers → API keys](https://dashboard.stripe.com/test/apikeys). |
| `STRIPE_WEBHOOK_SECRET` | Secreto de firma de los webhooks (`whsec_...`). Ver el paso 4. |


> `.env` contiene secretos: no se sube al repositorio y está fuera de `public/`, así que el servidor web nunca lo expone.

### 2. Base de datos

```bash
createdb -U postgres stripe_wallet
psql -U postgres -d stripe_wallet -f database/schema.sql
```

El script crea las tablas y dos usuarios de prueba con su billetera en cero. Se puede ejecutar de nuevo sin perder datos.

### 3. Servidor

```bash
php -S localhost:8000 -t public
```

Abre <http://localhost:8000>.

La carpeta pública es `public/`. Con Apache o Nginx, el *document root* debe apuntar ahí y no a la raíz del proyecto.

### 4. Webhooks en local (Stripe CLI)

Stripe solo puede enviar webhooks a una URL pública. En desarrollo, Stripe CLI recibe los eventos y los reenvía a `localhost`:

```bash
stripe login
stripe listen --forward-to localhost:8000/webhook.php
```

`stripe listen` muestra `Your webhook signing secret is whsec_...`. Copia ese valor en `STRIPE_WEBHOOK_SECRET`. No hace falta reiniciar el servidor, porque `.env` se lee en cada petición. Deja la terminal abierta mientras pruebas.

Instalación de Stripe CLI: <https://docs.stripe.com/stripe-cli>. En Windows puedes usar `scoop install stripe`.

---

## Cómo probar

1. Ve a **Depositar**, elige un usuario y un monto (por ejemplo `25.00`) y pulsa **Ir a pagar**.
2. En la página de Stripe usa una tarjeta de prueba, cualquier fecha futura y cualquier CVC:

   | Tarjeta | Resultado |
   |---|---|
   | `4242 4242 4242 4242` | Pago exitoso |
   | `4000 0000 0000 0002` | Pago rechazado |
   | `4000 0025 0000 3155` | Pide autenticación 3D Secure |

3. Stripe te devuelve a `success.php`. En la terminal de `stripe listen` aparecen los eventos (`checkout.session.completed`, `payment_intent.succeeded`, …) con respuesta `200`.
4. En **Billeteras** el saldo aumentó y la transacción aparece como *Exitosa*.
5. En **Consultar estado**, pega el ID (`pi_...` o `cs_test_...`, que también se puede abrir desde la tabla) o el número de la transacción.

**Si el webhook no llega:** detén `stripe listen`, haz un pago y abre la transacción en **Consultar estado**. Verás que Stripe dice *succeeded* y el registro local sigue *Pendiente*. El botón **Sincronizar con Stripe** aplica el estado y abona la billetera una sola vez.

---

## Estructura

```
stripe-wallet/
├─ public/               ← document root: solo lógica, sin HTML
│  ├─ index.php          saldos y últimas transacciones
│  ├─ deposit.php        valida el depósito → crea la sesión de Checkout
│  ├─ success.php        retorno desde Stripe (solo informa)
│  ├─ status.php         consulta de estado en la API + sincronización
│  └─ webhook.php        notificaciones de Stripe (responde JSON)
├─ view/                 ← páginas HTML completas con Bootstrap (fuera de public/)
│  ├─ index.php
│  ├─ deposit.php
│  ├─ success.php
│  └─ status.php
├─ src/
│  ├─ bootstrap.php      .env, conexión PDO, sesión, render() y helpers
│  ├─ StripeClient.php   llamadas a la API con cURL y verificación de firma
│  ├─ WalletRepository.php  todas las consultas SQL (usuarios, transacciones, eventos)
│  └─ WalletService.php  lógica de negocio: estados de Stripe y abono a billeteras
├─ database/schema.sql
└─ .env.example
```

El SQL está solo en `WalletRepository` (`repo()`). `WalletService` (`wallet()`) tiene las reglas de negocio y usa el repositorio para leer y guardar. Las páginas usan `repo()` para consultas simples y `wallet()` para sincronizar con Stripe.


---

## Flujo

```
Usuario            App (PHP)                         Stripe
  │  Depositar $25   │                                  │
  ├─────────────────►│ INSERT transaction (pending)     │
  │                  ├─ POST /v1/checkout/sessions ────►│
  │◄── 303 redirect ─┤                                  │
  ├──────────── paga con tarjeta ──────────────────────►│
  │◄──────────── redirect a success.php ────────────────┤
  │                  │◄── POST webhook.php (firmado) ───┤ checkout.session.completed
  │                  │  verifica firma                  │ payment_intent.succeeded
  │                  │  status = succeeded              │
  │                  │  balance += 2500 (una sola vez)  │
  │                  ├── 200 ──────────────────────────►│
  │  Consultar pi_…  │                                  │
  ├─────────────────►├─ GET /v1/payment_intents/pi_… ──►│
  │◄── estado ───────┤                                  │
```

### Estados

| Interno | Viene de Stripe cuando… |
|---|---|
| `pending` | La sesión está abierta o el PaymentIntent espera un método de pago. |
| `processing` | El pago se envió pero el método es asíncrono y aún no confirma. |
| `succeeded` | Sesión `complete` + `paid`, o PaymentIntent `succeeded`. **Solo aquí se abona.** |
| `failed` | El último intento de cobro fue rechazado. El usuario puede reintentar en la misma sesión. |
| `canceled` | PaymentIntent cancelado. |
| `expired` | La sesión de Checkout expiró sin pago (24 h por defecto). |


