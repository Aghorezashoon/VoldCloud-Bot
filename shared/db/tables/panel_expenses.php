<?php

return [
    'create' => <<<SQL
        id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        panel_id INT(11) UNSIGNED NOT NULL,
        expense_type VARCHAR(32) NOT NULL DEFAULT 'other',
        title VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL,
        amount BIGINT NOT NULL DEFAULT 0,
        expense_date DATE NOT NULL,
        note TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL,
        created_by VARCHAR(100) NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_panel_expense_date (panel_id, expense_date)
        SQL,
    'columns' => [
        ['expense_type', 'other', "VARCHAR(32) NOT NULL DEFAULT 'other'"],
        ['title', '', 'VARCHAR(255) NOT NULL'],
        ['amount', '0', 'BIGINT NOT NULL DEFAULT 0'],
        ['expense_date', null, 'DATE NOT NULL'],
        ['note', null, 'TEXT NULL'],
        ['created_by', null, 'VARCHAR(100) NULL'],
    ],
];
