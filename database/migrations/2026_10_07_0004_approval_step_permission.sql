-- Approval steps can target "anyone holding permission X", and approvals keep a link to the record.
ALTER TABLE approval_steps ADD COLUMN approver_permission VARCHAR(120) NULL AFTER approver_user_id;
ALTER TABLE approval_steps ADD COLUMN label VARCHAR(120) NULL AFTER step_no;
ALTER TABLE approvals ADD COLUMN url VARCHAR(500) NULL AFTER title;
