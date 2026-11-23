ALTER TABLE custodies ADD funding_cheque_id INT UNSIGNED NULL,
 ADD funding_reversed_at DATETIME NULL,
 ADD active_funding_cheque INT UNSIGNED GENERATED ALWAYS AS
 (CASE WHEN deleted_at IS NULL AND funding_reversed_at IS NULL THEN funding_cheque_id ELSE NULL END) STORED,
 ADD UNIQUE(active_funding_cheque), ADD FOREIGN KEY(funding_cheque_id) REFERENCES cheques(id);
