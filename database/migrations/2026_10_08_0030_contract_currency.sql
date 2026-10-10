-- Existing commercial records were denominated in EGP, the original base currency.
-- New contracts snapshot the configured base currency; signed history never follows later settings changes.
ALTER TABLE contracts ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'EGP' AFTER value;
