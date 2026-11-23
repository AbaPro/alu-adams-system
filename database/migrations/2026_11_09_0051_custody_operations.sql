ALTER TABLE custodies MODIFY user_id INT UNSIGNED NULL, ADD party_id INT UNSIGNED NULL,
 ADD transfer_source_id INT UNSIGNED NULL UNIQUE,
 ADD FOREIGN KEY(party_id) REFERENCES finance_parties(id);
ALTER TABLE custody_settlements ADD target_user_id INT UNSIGNED NULL, ADD target_party_id INT UNSIGNED NULL,
 ADD vendor_bill_id INT UNSIGNED NULL,
 ADD FOREIGN KEY(target_user_id) REFERENCES users(id), ADD FOREIGN KEY(target_party_id) REFERENCES finance_parties(id),
 ADD FOREIGN KEY(vendor_bill_id) REFERENCES vendor_bills(id);
ALTER TABLE custodies ADD FOREIGN KEY(transfer_source_id) REFERENCES custody_settlements(id);
