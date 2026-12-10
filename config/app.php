<?php

declare(strict_types=1);

return [
    'env'           => $_ENV['APP_ENV'] ?? 'production',
    'name'          => $_ENV['APP_NAME'] ?? 'TallyHo',
    'domain'        => $_ENV['APP_DOMAIN'] ?? 'tallyho.internal',
    'base_url'      => rtrim($_ENV['APP_BASE_URL'] ?? 'http://localhost:8080', '/'),
    'secret'        => $_ENV['APP_SECRET'] ?? 'dev-only-change-in-production',
    'host_passcode' => $_ENV['HOST_ADMIN_PASSCODE'] ?? 'change-me-in-production',
    'sso_enabled'   => filter_var($_ENV['SSO_ENABLED'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
    'sso_header'    => $_ENV['SSO_HEADER'] ?? 'HTTP_X_FORWARDED_USER',
];
