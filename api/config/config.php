<?php

return [
    'db' => [
        'host' => '127.0.0.1',
        'port' => 3320,
        'name' => 'perchten',
        'user' => 'perchten',
        'pass' => 'pt_local_dev',
        'charset' => 'utf8mb4',
    ],
    'app' => [
        'env' => 'local',
        'token_secret' => 'local-dev-secret',
        // Skaliert Werkstatt-/Trainingszeiten und Event-Rhythmus (höher = schneller), siehe
        // starforge/api/config/config.php - vor Produktivbetrieb auf 1 setzen.
        'game_speed' => 20,
    ],
];
