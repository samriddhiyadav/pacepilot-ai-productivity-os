USE pacepilot;

-- Insert dummy tasks
INSERT INTO tasks (user_id, title, description, duration, priority, due_date, completed) VALUES
(1, 'Finish project report', 'Complete the quarterly project report for review', 110, 'high', DATE_ADD(NOW(), INTERVAL 2 DAY), FALSE),
(1, 'Buy groceries', 'Milk, eggs, bread, and vegetables', 30, 'medium', DATE_ADD(NOW(), INTERVAL 1 DAY), FALSE),
(1, 'Morning meditation', '10 minute meditation session', 10, 'low', DATE_ADD(NOW(), INTERVAL 1 HOUR), FALSE),
(1, 'Schedule team meeting', 'Plan agenda for next sprint', 45, 'high', DATE_ADD(NOW(), INTERVAL 3 DAY), FALSE),
(1, 'Read Atomic Habits', 'Read chapter 3', 30, 'medium', DATE_ADD(NOW(), INTERVAL 1 DAY), TRUE),
(1, 'Setup development environment', 'Install PHP, MySQL, and VS Code', 60, 'high', NOW(), TRUE),
(1, 'Learn React basics', 'Complete first 3 chapters of tutorial', 90, 'medium', DATE_ADD(NOW(), INTERVAL 5 DAY), FALSE);

-- Insert dummy habits
INSERT INTO habits (user_id, name, description, streak, frequency, last_completed) VALUES
(1, 'Morning jog', '30 minute jog around the park', 7, 'daily', DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
(1, 'Read before bed', 'Read at least 10 pages', 14, 'daily', DATE_SUB(CURDATE(), INTERVAL 1 DAY)),
(1, 'Weekly review', 'Review goals and progress', 0, 'weekly', NULL),
(1, 'Meditation', '10 minute meditation session', 21, 'daily', CURDATE()),
(1, 'Drink water', '8 glasses of water daily', 5, 'daily', CURDATE());

-- Insert dummy goals
INSERT INTO goals (user_id, title, description, target_date, completed) VALUES
(1, 'Learn PHP', 'Become proficient in PHP development', DATE_ADD(CURDATE(), INTERVAL 1 MONTH), FALSE),
(1, 'Run marathon', 'Train for and complete a marathon', DATE_ADD(CURDATE(), INTERVAL 6 MONTH), FALSE),
(1, 'Read 12 books', 'Read one book per month', DATE_ADD(CURDATE(), INTERVAL 1 YEAR), FALSE),
(1, 'Build PacePilot', 'Complete development of PacePilot app', DATE_ADD(CURDATE(), INTERVAL 2 MONTH), FALSE),
(1, 'Lose 10 pounds', 'Healthy weight loss through diet and exercise', DATE_ADD(CURDATE(), INTERVAL 1 MONTH), FALSE);

-- Insert dummy goal tasks
INSERT INTO goal_tasks (goal_id, description, completed, due_date) VALUES
(1, 'Complete basic PHP tutorial', TRUE, DATE_SUB(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Build small project with PHP/MySQL', FALSE, DATE_ADD(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Learn PHP frameworks (Laravel)', FALSE, DATE_ADD(CURDATE(), INTERVAL 6 WEEK)),
(1, 'Run 3 times per week', FALSE, DATE_ADD(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Increase running distance by 10% weekly', FALSE, DATE_ADD(CURDATE(), INTERVAL 2 WEEK)),
(1, 'Read "Atomic Habits"', TRUE, DATE_SUB(CURDATE(), INTERVAL 2 WEEK)),
(1, 'Read "Deep Work"', FALSE, DATE_ADD(CURDATE(), INTERVAL 2 WEEK)),
(1, 'Design database schema', TRUE, DATE_SUB(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Implement user authentication', FALSE, DATE_ADD(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Build task management module', FALSE, DATE_ADD(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Track daily calorie intake', FALSE, DATE_ADD(CURDATE(), INTERVAL 1 WEEK)),
(1, 'Join gym', TRUE, DATE_SUB(CURDATE(), INTERVAL 1 WEEK));