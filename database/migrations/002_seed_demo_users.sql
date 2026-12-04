-- Usuarios de prueba con su billetera en cero.

INSERT INTO users (name, email) VALUES
    ('Ana Gómez',   'ana@example.com'),
    ('Carlos Ruiz', 'carlos@example.com')
ON CONFLICT (email) DO NOTHING;

INSERT INTO wallets (user_id, currency)
SELECT id, 'usd' FROM users
ON CONFLICT (user_id) DO NOTHING;
