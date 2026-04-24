<?php

if (!function_exists('direct_donation_completion_column_exists')) {
    function direct_donation_completion_column_exists($conn, $columnName)
    {
        $columnName = (string) $columnName;
        $result = $conn->query("SHOW COLUMNS FROM direct_donations LIKE '" . $conn->real_escape_string($columnName) . "'");
        if ($result instanceof mysqli_result) {
            $exists = $result->num_rows > 0;
            $result->free();
            return $exists;
        }

        return false;
    }
}

if (!function_exists('direct_donation_completion_ensure_schema')) {
    function direct_donation_completion_ensure_schema($conn)
    {
        $createSql = "
            CREATE TABLE IF NOT EXISTS direct_donations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                request_id INT NOT NULL,
                donor_user_id INT NOT NULL,
                recipient_user_id INT NOT NULL,
                donor_confirmed TINYINT(1) NOT NULL DEFAULT 0,
                recipient_confirmed TINYINT(1) NOT NULL DEFAULT 0,
                donor_completion_confirmed TINYINT(1) NOT NULL DEFAULT 0,
                recipient_completion_confirmed TINYINT(1) NOT NULL DEFAULT 0,
                status ENUM('got_donor','completed','cancelled') NOT NULL DEFAULT 'got_donor',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                completed_at DATETIME DEFAULT NULL,
                UNIQUE KEY uniq_direct_donations_request_id (request_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
        ";

        if (!$conn->query($createSql)) {
            return false;
        }

        $columns = [
            'donor_completion_confirmed' => "ALTER TABLE direct_donations ADD COLUMN donor_completion_confirmed TINYINT(1) NOT NULL DEFAULT 0",
            'recipient_completion_confirmed' => "ALTER TABLE direct_donations ADD COLUMN recipient_completion_confirmed TINYINT(1) NOT NULL DEFAULT 0",
            'completed_at' => "ALTER TABLE direct_donations ADD COLUMN completed_at DATETIME DEFAULT NULL",
        ];

        foreach ($columns as $columnName => $alterSql) {
            if (!direct_donation_completion_column_exists($conn, $columnName) && !$conn->query($alterSql)) {
                return false;
            }
        }

        $conn->query("
            UPDATE direct_donations
            SET
                donor_completion_confirmed = 1,
                recipient_completion_confirmed = 1,
                completed_at = COALESCE(completed_at, updated_at)
            WHERE status = 'completed'
        ");

        return true;
    }
}
