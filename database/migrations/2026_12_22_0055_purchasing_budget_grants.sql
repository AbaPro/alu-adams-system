-- The Budgets manifest grants Purchasing budget view/export/consume, but these permissions existed before
-- Purchasing was added to them, and Permission::sync only grants roles on new permissions. Without them
-- Purchasing sees no approved budget lines on purchase requests and cannot submit them. On a fresh
-- install the permissions do not exist yet; sync then creates them with the declared roles.
INSERT IGNORE INTO role_permissions (role_id, permission_id, scope)
SELECT r.id, p.id, 'all'
FROM roles r
JOIN permissions p ON p.`key` IN ('projects.budget.view', 'projects.budget.export', 'projects.budget.consume')
WHERE r.slug = 'purchasing';
