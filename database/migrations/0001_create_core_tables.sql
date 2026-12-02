CREATE TABLE users (
    id {{ID}},
    email {{STR}} NOT NULL,
    password_hash {{TEXT}} NOT NULL,
    name {{STR}} NOT NULL,
    role {{STR}} NOT NULL DEFAULT 'merchant',
    status {{STR}} NOT NULL DEFAULT 'active',
    timezone {{STR}} NOT NULL DEFAULT 'Asia/Kolkata',
    last_login_at {{DATETIME}} NULL,
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_users_email ON users (email);

CREATE TABLE merchants (
    id {{ID}},
    user_id {{FK}} NOT NULL,
    business_name {{STR}} NOT NULL,
    payee_name {{STR}} NOT NULL,
    upi_id {{STR}} NULL,
    logo_path {{STR}} NULL,
    verifier {{STR}} NOT NULL DEFAULT 'manual',
    paytm_mid {{STR}} NULL,
    paytm_key_encrypted {{TEXT}} NULL,
    paytm_website {{STR}} NULL DEFAULT 'DEFAULT',
    paytm_status_url {{STR}} NULL,
    webhook_url {{STR}} NULL,
    manual_auto_approve {{BOOL}} NOT NULL DEFAULT 0,
    order_ttl_seconds {{INT}} NOT NULL DEFAULT 300,
    min_amount_paise {{BIGINT}} NOT NULL DEFAULT 100,
    max_amount_paise {{BIGINT}} NOT NULL DEFAULT 10000000,
    status {{STR}} NOT NULL DEFAULT 'active',
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_merchants_user ON merchants (user_id);

CREATE TABLE api_keys (
    id {{ID}},
    merchant_id {{FK}} NOT NULL,
    label {{STR}} NOT NULL DEFAULT 'Default key',
    prefix {{STR}} NOT NULL,
    key_hash {{TEXT}} NOT NULL,
    key_lookup {{STR}} NOT NULL,
    webhook_secret_encrypted {{TEXT}} NOT NULL,
    last_used_at {{DATETIME}} NULL,
    revoked_at {{DATETIME}} NULL,
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_api_keys_lookup ON api_keys (key_lookup);
CREATE INDEX idx_api_keys_merchant ON api_keys (merchant_id);

CREATE TABLE orders (
    id {{ID}},
    order_id {{STR}} NOT NULL,
    merchant_id {{FK}} NOT NULL,
    api_key_id {{FK}} NULL,
    amount_paise {{BIGINT}} NOT NULL,
    currency {{STR}} NOT NULL DEFAULT 'INR',
    customer_name {{STR}} NULL,
    customer_email {{STR}} NULL,
    customer_phone {{STR}} NULL,
    note {{STR}} NULL,
    status {{STR}} NOT NULL DEFAULT 'pending',
    source {{STR}} NOT NULL DEFAULT 'api',
    link_type {{STR}} NOT NULL DEFAULT 'one_time',
    verifier {{STR}} NOT NULL DEFAULT 'manual',
    utr {{STR}} NULL,
    provider_txn_id {{STR}} NULL,
    provider_response {{TEXT}} NULL,
    webhook_url {{STR}} NULL,
    idempotency_key {{STR}} NULL,
    metadata {{TEXT}} NULL,
    last_checked_at {{DATETIME}} NULL,
    paid_at {{DATETIME}} NULL,
    expires_at {{DATETIME}} NOT NULL,
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_orders_order_id ON orders (order_id);
CREATE INDEX idx_orders_merchant_status ON orders (merchant_id, status);
CREATE INDEX idx_orders_created ON orders (created_at);
CREATE UNIQUE INDEX idx_orders_idempotency ON orders (merchant_id, idempotency_key);

CREATE TABLE payment_attempts (
    id {{ID}},
    order_id {{FK}} NOT NULL,
    merchant_id {{FK}} NOT NULL,
    utr {{STR}} NOT NULL,
    payer_note {{STR}} NULL,
    status {{STR}} NOT NULL DEFAULT 'pending',
    reviewed_by {{FK}} NULL,
    reviewed_at {{DATETIME}} NULL,
    review_note {{STR}} NULL,
    ip {{STR}} NULL,
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE INDEX idx_attempts_order ON payment_attempts (order_id);
CREATE INDEX idx_attempts_status ON payment_attempts (merchant_id, status);
CREATE UNIQUE INDEX idx_attempts_utr ON payment_attempts (merchant_id, utr);

CREATE TABLE webhook_deliveries (
    id {{ID}},
    merchant_id {{FK}} NOT NULL,
    order_id {{FK}} NOT NULL,
    event {{STR}} NOT NULL,
    url {{TEXT}} NOT NULL,
    payload {{TEXT}} NOT NULL,
    status {{STR}} NOT NULL DEFAULT 'pending',
    attempts {{INT}} NOT NULL DEFAULT 0,
    max_attempts {{INT}} NOT NULL DEFAULT 6,
    response_code {{INT}} NULL,
    response_body {{TEXT}} NULL,
    error {{TEXT}} NULL,
    next_attempt_at {{DATETIME}} NULL,
    delivered_at {{DATETIME}} NULL,
    created_at {{DATETIME}} NOT NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE INDEX idx_webhooks_pending ON webhook_deliveries (status, next_attempt_at);
CREATE INDEX idx_webhooks_order ON webhook_deliveries (order_id);

CREATE TABLE settings (
    id {{ID}},
    key_name {{STR}} NOT NULL,
    value {{TEXT}} NULL,
    updated_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_settings_key ON settings (key_name);

CREATE TABLE audit_logs (
    id {{ID}},
    user_id {{FK}} NULL,
    merchant_id {{FK}} NULL,
    action {{STR}} NOT NULL,
    target_type {{STR}} NULL,
    target_id {{STR}} NULL,
    metadata {{TEXT}} NULL,
    ip {{STR}} NULL,
    user_agent {{TEXT}} NULL,
    created_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE INDEX idx_audit_created ON audit_logs (created_at);
CREATE INDEX idx_audit_user ON audit_logs (user_id);

CREATE TABLE rate_limits (
    id {{ID}},
    bucket {{STR}} NOT NULL,
    hits {{INT}} NOT NULL DEFAULT 0,
    reset_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE UNIQUE INDEX idx_rate_bucket ON rate_limits (bucket);

CREATE TABLE password_resets (
    id {{ID}},
    user_id {{FK}} NOT NULL,
    token_hash {{STR}} NOT NULL,
    expires_at {{DATETIME}} NOT NULL,
    used_at {{DATETIME}} NULL,
    created_at {{DATETIME}} NOT NULL
) {{ENGINE}};

CREATE INDEX idx_resets_token ON password_resets (token_hash);
