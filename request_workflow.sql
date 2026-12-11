ALTER TABLE requests
    ADD COLUMN IF NOT EXISTS user_id INT UNSIGNED NULL AFTER id,
    ADD COLUMN IF NOT EXISTS decline_reason TEXT NULL AFTER other_request,
    ADD COLUMN IF NOT EXISTS void_reason TEXT NULL AFTER decline_reason,
    ADD COLUMN IF NOT EXISTS released_at DATETIME NULL AFTER schedule_time,
    ADD INDEX IF NOT EXISTS idx_requests_user_id (user_id),
    ADD INDEX IF NOT EXISTS idx_requests_status_schedule (status, schedule_date, schedule_time);

ALTER TABLE request_history
    ADD COLUMN IF NOT EXISTS reason TEXT NULL AFTER action;

UPDATE requests AS request
INNER JOIN (
    SELECT student_id, MIN(id) AS user_id
    FROM students
    GROUP BY student_id
    HAVING COUNT(*) = 1
) AS student ON student.student_id = request.studentid
SET request.user_id = student.user_id
WHERE request.user_id IS NULL;
