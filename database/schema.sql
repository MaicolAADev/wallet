CREATE TABLE IF NOT EXISTS users (
    id          SERIAL PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL UNIQUE
);

CREATE TABLE IF NOT EXISTS wallets (
    user_id     INT          PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    balance     BIGINT       NOT NULL DEFAULT 0 CHECK (balance >= 0),
    currency    VARCHAR(3)   NOT NULL DEFAULT 'usd'
);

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

CREATE TABLE IF NOT EXISTS webhook_events (
    id            VARCHAR(255) PRIMARY KEY,
    type          VARCHAR(100) NOT NULL,
    payload       JSONB        NOT NULL,
    error         TEXT,
    received_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    processed_at  TIMESTAMPTZ
);

COMMENT ON TABLE wallets IS 'Billetera de cada usuario (una por usuario)';
COMMENT ON COLUMN wallets.balance IS 'Saldo en centavos';
COMMENT ON TABLE transactions IS 'Depósitos hechos con Stripe Checkout';
COMMENT ON COLUMN transactions.amount IS 'Monto en centavos';
COMMENT ON COLUMN transactions.credited_at IS 'Fecha en que el monto se sumó a la billetera';
COMMENT ON TABLE webhook_events IS 'Eventos recibidos de Stripe; el id evt_... evita procesar uno dos veces';

INSERT INTO users (name, email) VALUES
    ('Ana Gómez',   'ana@example.com'),
    ('Carlos Ruiz', 'carlos@example.com')
ON CONFLICT (email) DO NOTHING;

INSERT INTO wallets (user_id, currency)
SELECT id, 'usd' FROM users
ON CONFLICT (user_id) DO NOTHING;
