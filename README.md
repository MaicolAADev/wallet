# Stripe Wallet

Aplicación en **PHP puro** (sin framework ni Composer) que integra **Stripe** como pasarela de pago para recargar la billetera de los usuarios de una plataforma.

- Los usuarios depositan con **Stripe Checkout** (página de pago hospedada por Stripe).
- Un **webhook** recibe los cambios de estado de cada pago y, cuando un pago se confirma, abona el monto a la billetera.
- Los **reembolsos** y **disputas** hechos en Stripe se descuentan de la billetera.
- Una pantalla de **consulta** busca el estado de cualquier transacción en la API de Stripe a partir de su ID.

Frontend con Bootstrap 5 y base de datos PostgreSQL.

---

## Requisitos

| Requisito | Versión | Notas |
|---|---|---|
| PHP | 8.1 o superior | Extensiones `curl` y `pdo_pgsql` activas en `php.ini` |
| PostgreSQL | 13 o superior | |
| Cuenta de Stripe | modo test | |
| Stripe CLI | última | Para recibir webhooks en `localhost` |

## Instalación

### 1. Configuración

```bash
cp .env.example .env
```

| Variable | Descripción |
|---|---|
| `APP_URL` | URL donde corre la app. Stripe vuelve a ella después del pago. Puede incluir subcarpeta. |
| `APP_TIMEZONE` | Zona horaria para mostrar las fechas (`America/Bogota`). |
| `APP_DEBUG` | `true` muestra el mensaje de los errores. Usa `false` en producción. |
| `ADMIN_USER` / `ADMIN_PASSWORD` | Acceso al panel (HTTP Basic). **Obligatorios.** |
| `DB_*` | Conexión a PostgreSQL. |
| `STRIPE_SECRET_KEY` | Llave secreta de prueba (`sk_test_...`), en [Dashboard → Developers → API keys](https://dashboard.stripe.com/test/apikeys). |
| `STRIPE_WEBHOOK_SECRET` | Secreto de firma de los webhooks (`whsec_...`). Ver el paso 4. |
| `CURL_CA_BUNDLE` | Opcional. Bundle de certificados si cURL no encuentra los de la CA (XAMPP en Windows). |

> Las variables reales del entorno tienen prioridad sobre `.env`. `.env` no se sube al repositorio y está fuera de `public/`.

### 2. Base de datos

```bash
createdb -U postgres stripe_wallet
php bin/migrate.php
```

Aplica las migraciones de `database/migrations/` que falten (las registra en `schema_migrations`) y crea dos usuarios de prueba con su billetera en cero.

> Si venías de la versión anterior (`database/schema.sql`), recrea la base: `dropdb stripe_wallet && createdb stripe_wallet && php bin/migrate.php`.

### 3. Servidor

```bash
php -S localhost:8000 -t public public/index.php
```

Abre <http://localhost:8000> e ingresa con `ADMIN_USER` / `ADMIN_PASSWORD`.

Todas las peticiones entran por `public/index.php` (front controller). Con Apache, el `public/.htaccess` incluido hace el rewrite; con Nginx usa `try_files $uri /index.php?$query_string;`. El *document root* debe ser `public/`.

### 4. Webhooks en local (Stripe CLI)

```bash
stripe login
stripe listen --forward-to localhost:8000/webhooks/stripe
```

Copia el `whsec_...` que imprime `stripe listen` en `STRIPE_WEBHOOK_SECRET`. Mientras no esté configurado, el webhook responde 500 y Stripe reintenta más tarde. No hace falta reiniciar el servidor: la configuración se lee en cada petición.

### 5. Pruebas

```bash
php tests/run.php
```

---

## Cómo probar el flujo

1. Ve a **Depositar**, elige un usuario y un monto (por ejemplo `25.00`) y pulsa **Ir a pagar**.
2. En la página de Stripe usa una tarjeta de prueba, cualquier fecha futura y cualquier CVC:

   | Tarjeta | Resultado |
   |---|---|
   | `4242 4242 4242 4242` | Pago exitoso |
   | `4000 0000 0000 0002` | Pago rechazado |
   | `4000 0025 0000 3155` | Pide autenticación 3D Secure |

3. Stripe te devuelve a `/deposits/success`. Esa página consulta la sesión en la API y ya abona el saldo, sin esperar el webhook.
4. En **Billeteras** el saldo aumentó y la transacción aparece como *Exitosa*.
5. En **Consultar estado**, pega el ID (`pi_...` o `cs_test_...`) o el número de la transacción.
6. Haz un reembolso desde el Dashboard de Stripe: llega `charge.refunded` y el saldo baja.

**Si el webhook no llega:** detén `stripe listen`, haz un pago, cierra la pestaña antes de volver a la app y abre la transacción en **Consultar estado**. El botón **Sincronizar con Stripe** aplica el estado y abona la billetera una sola vez.

**Doble clic / reenvío:** el formulario lleva un token que se usa como llave de idempotencia en la BD y en Stripe, así que enviarlo dos veces no crea dos depósitos.

---

## Estructura

```
├─ public/
│  ├─ index.php              front controller (único archivo público)
│  └─ .htaccess
├─ src/
│  ├─ Config/                Config tipada (AppConfig, DatabaseConfig, ...), Environment (.env) y Constants
│  ├─ Enums/                 Currency, TransactionStatus (máquina de estados), WalletMovementType, ...
│  ├─ Models/                Money, User, Wallet, Transaction
│  ├─ Repositories/          todo el SQL: WalletRepository, TransactionRepository, WebhookEventRepository
│  ├─ Services/              lógica de negocio
│  │  ├─ DepositService        crear el pago, regreso desde Stripe, cancelación
│  │  ├─ PaymentSyncService    aplica estados de Stripe y mueve saldo (único que lo hace)
│  │  ├─ PaymentLookupService  consulta y sincronización manual
│  │  ├─ StripeWebhookService  firma + deduplicación + despacho por tipo de evento
│  │  └─ Dto/                  objetos de resultado
│  ├─ Stripe/                cliente HTTP, verificación de firma y objetos tipados de la API
│  ├─ Http/                  Kernel, Router, Request, Response, Session, BasicAuthGuard, Controllers/
│  ├─ View/                  renderizador con layout
│  ├─ Database/              conexión PDO, transacciones y Migrator
│  ├─ Support/               Logger, ErrorHandler
│  └─ Container.php          raíz de composición (inyección de dependencias)
├─ views/                    plantillas: layout.php + una por página
├─ database/migrations/      SQL versionado
├─ bin/migrate.php
└─ tests/                    runner propio + pruebas unitarias
```

Reglas de diseño:

- **Ningún array cruza capas.** Las filas de la BD se convierten en modelos dentro de los repositorios y el JSON de Stripe en objetos tipados (`Stripe/Objects`) mediante `Payload`, que exige declarar si cada campo es obligatorio u opcional.
- **La configuración solo se lee en `Config`.** El resto del código recibe objetos tipados; los valores fijos están en `Config/Constants`.
- **Dependencias por constructor.** `Container` arma el grafo y ninguna clase lo conoce.

---

## Flujo

```
Usuario            App (PHP)                              Stripe
  │  Depositar $25   │                                       │
  ├─────────────────►│ INSERT transaction (pending, token)   │
  │                  ├─ POST /v1/checkout/sessions ─────────►│  (Idempotency-Key = token)
  │◄── 303 redirect ─┤                                       │
  ├──────────── paga con tarjeta ───────────────────────────►│
  │◄──────────── redirect a /deposits/success ───────────────┤
  │                  ├─ GET /v1/checkout/sessions/cs_… ─────►│  sincroniza al volver
  │                  │◄── POST /webhooks/stripe (firmado) ───┤  checkout.session.completed
  │                  │  verifica firma, bloquea el evento    │  payment_intent.succeeded
  │                  │  valida monto, moneda e IDs           │
  │                  │  movimiento "deposit:N" (una vez)     │
  │                  ├── 200 ───────────────────────────────►│
```

### Estados

| Interno | Viene de Stripe cuando… | Puede pasar a |
|---|---|---|
| `pending` | La sesión está abierta o el PaymentIntent espera un método de pago. | cualquiera menos `refunded` |
| `processing` | El método de pago es asíncrono y aún no confirma. | `succeeded`, `failed`, `canceled` |
| `failed` | El último intento fue rechazado. Se puede reintentar en la misma sesión. | `processing`, `succeeded`, `canceled`, `expired` |
| `succeeded` | Sesión `complete` + `paid`, o PaymentIntent `succeeded`. **Solo aquí se abona.** | `refunded` |
| `canceled` | El usuario volvió sin pagar o el PaymentIntent se canceló. | — |
| `expired` | La sesión expiró sin pago (24 h por defecto). | — |
| `refunded` | Se reembolsó el total en Stripe. | — |

Stripe no garantiza el orden de los webhooks. Un evento que pida una transición no permitida (por ejemplo `failed → processing` por un evento atrasado) se registra y se ignora.

### Garantías del saldo

- Todo cambio de saldo es una fila en `wallet_movements` con referencia única (`deposit:15`, `refund:ch_…:500`, `dispute:dp_…:opened`). El mismo movimiento nunca se aplica dos veces y `SUM(amount)` por usuario es igual al saldo.
- Antes de abonar se verifica que el monto cobrado, la moneda y los IDs de Stripe coincidan con el depósito. Si no coinciden, no se abona y el evento queda registrado con el error.
- Los reembolsos descuentan solo la diferencia con lo ya reembolsado, así un evento repetido no descuenta dos veces. Las disputas retienen el monto y lo devuelven si se ganan.
