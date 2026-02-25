ALTER TABLE users 
ADD COLUMN course_id INT DEFAULT NULL,
MODIFY COLUMN department INT DEFAULT NULL;

-- Add foreign key constraints (optional but recommended)
ALTER TABLE users 
ADD CONSTRAINT fk_users_department 
FOREIGN KEY (department) REFERENCES departments(id),
ADD CONSTRAINT fk_users_course 
FOREIGN KEY (course_id) REFERENCES courses(id);