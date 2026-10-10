-- Starting roles (docs/05-PERMISSIONS.md §3) and departments. Admins can edit them in the UI.
INSERT IGNORE INTO departments (name) VALUES
('Administration'), ('Commercial'), ('Technical Office'), ('Operations'), ('Supply Chain'), ('Warehouse'),
('Production'), ('Projects'), ('Finance'), ('HR');

INSERT IGNORE INTO roles (slug, name, description, is_super, is_system) VALUES
('ceo', 'CEO', 'Full access to everything, final approvals', 1, 1),
('system_admin', 'System Admin', 'Users, roles, settings, IP whitelist, system tools', 0, 1),
('commercial_director', 'Commercial Director', 'Leads, quotations, contracts, clients, progress billings', 0, 0),
('sales', 'Sales', 'Leads and own clients', 0, 0),
('estimation', 'Estimation', 'Quotations and pricing', 0, 0),
('operation_manager', 'Operation Manager', 'Technical office, MTO and work order approval, project stages', 0, 0),
('technical_office', 'Technical Office Engineer', 'Submittals, MTO, work orders, cutting lists for assigned projects', 0, 0),
('supply_chain_manager', 'Supply Chain Manager', 'Purchasing, vendors, materials, warehouse oversight', 0, 0),
('purchasing', 'Purchasing', 'Purchase requests, RFQs, purchase orders', 0, 0),
('storekeeper', 'Storekeeper', 'Receiving, stock, material issues (no prices)', 0, 0),
('production_manager', 'Production Manager', 'Work orders, production, labels, delivery notes', 0, 0),
('production_supervisor', 'Production Supervisor', 'Production logs and labels for assigned work orders', 0, 0),
('project_manager', 'Project Manager', 'Assigned projects, budget view, site, installation, handover', 0, 0),
('site_engineer', 'Site Engineer', 'Site receiving and installation', 0, 0),
('finance_manager', 'Finance Manager', 'All finance and approvals, reports', 0, 0),
('accountant', 'Accountant', 'Finance data entry without approvals', 0, 0),
('hr', 'HR', 'Employees, contracts, resignations; read-only view of all activity', 0, 0),
('data_entry', 'Data Entry', 'Create and edit drafts; no approve, delete or export', 0, 0);
