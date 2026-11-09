-- Phase 7.7: a store may be limited to one material category (and its sub-categories) and may belong to a project.
ALTER TABLE warehouses ADD COLUMN category_id INT UNSIGNED NULL, ADD COLUMN project_id INT UNSIGNED NULL,
 ADD CONSTRAINT fk_warehouses_category FOREIGN KEY (category_id) REFERENCES material_categories(id),
 ADD CONSTRAINT fk_warehouses_project FOREIGN KEY (project_id) REFERENCES projects(id);
