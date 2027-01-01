CREATE TABLE IF NOT EXISTS rq_sessions (
    token_hash CHAR(64) NOT NULL PRIMARY KEY,
    rider_hash CHAR(64) NOT NULL,
    expires BIGINT UNSIGNED NOT NULL,
    INDEX rq_expiry (expires)
) ENGINE=InnoDB DEFAULT CHARSET=ascii COLLATE=ascii_bin;
