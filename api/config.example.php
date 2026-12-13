<?php
// ==========================================================================
// api/config.example.php — Secret Configuration Template (Commit Safe)
// ==========================================================================
// SETUP:
//   1. Copy this file to api/config.php (which is gitignored).
//   2. Generate a bcrypt/Argon2 password hash from your terminal:
//      php -r "echo password_hash('YourSecurePassword', PASSWORD_DEFAULT) . PHP_EOL;"
//   3. Paste the resulting hash into 'admin_password_hash' below.
//
// WARNING: Never commit api/config.php or plaintext passwords to Git.
// ==========================================================================

return [
    'admin_password_hash' => 'REPLACE_WITH_PASSWORD_HASH',
];