<?php
// api/config.example.php — Copy to api/config.php and populate local secrets by running 
// php -r "echo password_hash('TheActualSecurePassword', PASSWORD_DEFAULT) . PHP_EOL;"   
// and replacing the REPLACE_WITH_PASSWORD_HASH placeholders below with the output. Do not commit api/config.php to Git!!
return [
    'admin_password_hash' => 'REPLACE_WITH_PASSWORD_HASH',
    'stats_password_hash' => 'REPLACE_WITH_PASSWORD_HASH',
];