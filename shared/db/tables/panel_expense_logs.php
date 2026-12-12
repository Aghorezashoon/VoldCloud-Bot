<?php

return [
    'create' => <<<SQL
        id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        panel_id INT(11) UNSIGNED NOT NULL,
        expense_id INT(11) UNSIGNED NULL,
        action VARCHAR(32) NOT NULL,
        old_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        new_data TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        admin_user VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_panel_log_created (panel_id, created_at)
        SQL,
    'columns' => [
        ['expense_id', null, 'INT(11) UNSIGNED NULL'],
        ['action', '', 'VARCHAR(32) NOT NULL'],
        ['old_data', null, 'TEXT NULL'],
        ['new_data', null, 'TEXT NULL'],
        ['admin_user', null, 'VARCHAR(100) NULL'],
    ],
];
