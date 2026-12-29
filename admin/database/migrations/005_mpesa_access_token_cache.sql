CREATE TABLE IF NOT EXISTS mpesa_access_tokens (
  environment VARCHAR(12) NOT NULL,
  access_token TEXT NOT NULL,
  expires_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (environment),
  KEY mpesa_access_token_expiry (expires_at)
) ENGINE=InnoDB;
