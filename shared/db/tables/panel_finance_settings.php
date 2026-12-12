<?php

return [
    'create' => <<<SQL
        id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        panel_id INT(11) UNSIGNED NOT NULL UNIQUE,
        code_panel VARCHAR(100) NULL,
        start_date DATE NOT NULL,
        initial_cost BIGINT NOT NULL DEFAULT 0,
        notes TEXT NULL,
        updated_by VARCHAR(100) NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        SQL,
    'columns' => [
        ['code_panel', null, 'VARCHAR(100) NULL'],
        ['start_date', null, 'DATE NOT NULL'],
        ['initial_cost', '0', 'BIGINT NOT NULL DEFAULT 0'],
        ['notes', null, 'TEXT NULL'],
        ['updated_by', null, 'VARCHAR(100) NULL'],
    ],
];
