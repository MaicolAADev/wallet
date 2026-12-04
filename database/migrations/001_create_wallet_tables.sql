-- Todos los montos se guardan en la unidad menor de la moneda (centavos
-- para USD), igual que los maneja Stripe, para evitar errores de redondeo.

CREATE OR REPLACE FUNCTION set_updated_at() RETURNS trigger AS $$
BEGIN
    NEW.updated_at = now();
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TABLE users (
    id          SERIAL       PRIMARY KEY,
    name        VARCHAR(100) NOT NULL,
    email       VARCHAR(150) NOT NULL UNIQUE,
    created_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

-- Una billetera por usuario. El saldo puede quedar negativo si se
-- reembolsa o se pierde una disputa de dinero que ya se gastó (deuda).
CREATE TABLE wallets (
    user_id     INT          PRIMARY KEY REFERENCES users(id) ON DELETE CASCADE,
    balance     BIGINT       NOT NULL DEFAULT 0,
    currency    VARCHAR(3)   NOT NULL CHECK (currency IN ('usd', 'eur', 'jpy')),
    updated_at  TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE TRIGGER wallets_set_updated_at BEFORE UPDATE ON wallets
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Cada intento de depósito.
CREATE TABLE transactions (
    id                        SERIAL       PRIMARY KEY,
    user_id                   INT          NOT NULL REFERENCES users(id),
    amount                    BIGINT       NOT NULL CHECK (amount > 0),
    currency                  VARCHAR(3)   NOT NULL,
    status                    VARCHAR(20)  NOT NULL DEFAULT 'pending'
                              CHECK (status IN ('pending', 'processing', 'succeeded', 'failed', 'canceled', 'expired', 'refunded')),
    -- Token del formulario: evita crear dos depósitos por doble clic o reenvío.
    idempotency_key           VARCHAR(64)  NOT NULL UNIQUE,
    stripe_session_id         VARCHAR(255) UNIQUE,
    stripe_payment_intent_id  VARCHAR(255) UNIQUE,
    failure_message           TEXT,
    refunded_amount           BIGINT       NOT NULL DEFAULT 0
                              CHECK (refunded_amount >= 0 AND refunded_amount <= amount),
    credited_at               TIMESTAMPTZ,
    created_at                TIMESTAMPTZ  NOT NULL DEFAULT now(),
    updated_at                TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX transactions_user_id_idx ON transactions (user_id);

CREATE TRIGGER transactions_set_updated_at BEFORE UPDATE ON transactions
    FOR EACH ROW EXECUTE FUNCTION set_updated_at();

-- Libro de movimientos: todo cambio de saldo queda aquí. La referencia
-- única ("deposit:15", "refund:ch_...:500") impide aplicar dos veces el
-- mismo movimiento. SUM(amount) por usuario = saldo de la billetera.
CREATE TABLE wallet_movements (
    id              BIGSERIAL    PRIMARY KEY,
    user_id         INT          NOT NULL REFERENCES wallets(user_id),
    transaction_id  INT          REFERENCES transactions(id),
    type            VARCHAR(30)  NOT NULL
                    CHECK (type IN ('deposit', 'refund', 'dispute_opened', 'dispute_won')),
    amount          BIGINT       NOT NULL CHECK (amount <> 0),
    currency        VARCHAR(3)   NOT NULL,
    reference       VARCHAR(255) NOT NULL UNIQUE,
    created_at      TIMESTAMPTZ  NOT NULL DEFAULT now()
);

CREATE INDEX wallet_movements_user_id_idx ON wallet_movements (user_id);
CREATE INDEX wallet_movements_transaction_id_idx ON wallet_movements (transaction_id);

-- Webhooks recibidos. La llave primaria (evt_...) evita procesar dos veces
-- el mismo evento.
CREATE TABLE webhook_events (
    id            VARCHAR(255) PRIMARY KEY,
    type          VARCHAR(100) NOT NULL,
    payload       JSONB        NOT NULL,
    error         TEXT,
    received_at   TIMESTAMPTZ  NOT NULL DEFAULT now(),
    processed_at  TIMESTAMPTZ
);
