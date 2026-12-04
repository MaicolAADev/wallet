-- =====================================================================

--  Uso:
--    createdb -U postgres stripe_wallet
--    psql -U postgres -d stripe_wallet -f database/schema.sql
--
--  Todos los montos se guardan en la unidad menor de la moneda
--  (centavos para USD), igual que los maneja Stripe. Así se evitan
--  los errores de redondeo de los números de punto flotante.
-- =====================================================================

CREATE TABLE IF NOT EXISTS users (
    id          SERIAL PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL UNIQUE
);

-- Una billetera por usuario.
CREATE TABLE IF NOT EXISTS wallets (
    user_id     INT          PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    balance     BIGINT       NOT NULL DEFAULT 0 CHECK (balance >= 0),
    currency    VARCHAR(3)   NOT NULL DEFAULT 'usd'
);

-- Cada intento de depósito. El estado se actualiza con los webhooks de
-- Stripe o con la sincronización manual desde la pantalla de consulta.
CREATE TABLE IF NOT EXISTS transactions (
    id                        SERIAL PRIMARY KEY,
    user_id                   INT          NOT NULL REFERENCES users(id),
    amount                    BIGINT       NOT NULL CHECK (amount > 0),
    currency                  VARCHAR(3)   NOT NULL,
    status                    VARCHAR(20)  NOT NULL DEFAULT 'pending'
                              CHECK (status IN ('pending', 'processing', 'succeeded', 'failed', 'canceled', 'expired')),
    stripe_session_id         VARCHAR(255) UNIQUE,
    stripe_payment_intent_id  VARCHAR(255) UNIQUE,
    failure_message           TEXT,
    credited_at               TIMESTAMPTZ,
    created_at                TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at                TIMESTAMPTZ  NOT NULL DEFAULT now()
);


-- Registro de los eventos recibidos. Stripe puede enviar el mismo evento
-- más de una vez; la llave primaria (evt_...) evita procesarlo dos veces.
CREATE TABLE IF NOT EXISTS webhook_events (
    id            VARCHAR(255) PRIMARY KEY,
    type          VARCHAR(100) NOT NULL,
    payload       JSONB        NOT NULL,
    error         TEXT,
    received_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    processed_at  TIMESTAMPTZ
);

-- Datos de prueba
INSERT INTO users (name, email) VALUES
    ('Ana Gómez',   'ana@example.com'),
    ('Carlos Ruiz', 'carlos@example.com')
ON CONFLICT (email) DO NOTHING;

INSERT INTO wallets (user_id, currency)
SELECT id, 'usd' FROM users
ON CONFLICT (user_id) DO NOTHING;
