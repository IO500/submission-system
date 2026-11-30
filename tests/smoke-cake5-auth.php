<?php
/**
 * Cake 5 auth-stack smoke check — no database, no writes.
 *
 * Covers the things the 4.5 -> 5.3 / cakedc-users 9 -> 16 jump breaks silently:
 *   1. the OTP (2FA) stack still constructs and a code round-trips
 *   2. EncryptedEmailOrmResolver still overrides the resolver (signature-compatible)
 *   3. the App UsersTable override survives CakeDC's plugin bootstrap (PII encryption)
 *   4. v16 features needing columns this schema lacks stay switched off
 *   5. no config key points at a class that no longer exists
 *
 * Run: php tests/smoke-cake5-auth.php   (exit 0 = pass, 1 = fail)
 *
 * Deliberately avoids PHP's assert(): this host sets zend.assertions=-1 in php.ini,
 * which compiles those calls away, so every check would silently pass.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';

// This checkout's tmp/cache belongs to the web server; writing it as another user leaves
// files www-data cannot overwrite, so it warns on every request.
Cake\Cache\Cache::disable();

$app = new App\Application($root . '/config');
$app->bootstrap();
$app->pluginBootstrap();

use App\Authentication\Resolver\EncryptedEmailOrmResolver;
use Cake\Core\Configure;
use Cake\ORM\TableRegistry;
use RobThree\Auth\TwoFactorAuth;

$failures = [];
$check = function (bool $ok, string $what) use (&$failures): void {
    if (!$ok) {
        $failures[] = $what;
    }
};

// 1. OTP stack: the same construction CakeDC's component does.
$tfa = new TwoFactorAuth(
    qrcodeprovider: Configure::read('OneTimePasswordAuthenticator.qrcodeprovider'),
    issuer: Configure::read('OneTimePasswordAuthenticator.issuer'),
    digits: Configure::read('OneTimePasswordAuthenticator.digits'),
    period: Configure::read('OneTimePasswordAuthenticator.period'),
    algorithm: Configure::read('OneTimePasswordAuthenticator.algorithm'),
    rngprovider: Configure::read('OneTimePasswordAuthenticator.rngprovider')
);
$secret = $tfa->createSecret();
$check($tfa->verifyCode($secret, $tfa->getCode($secret)) === true, 'TOTP code did not verify');
$check(
    str_starts_with($tfa->getQRCodeImageAsDataUri('io500', $secret), 'data:image/'),
    'QR code provider produced no image'
);

// 2. The email-hash resolver is still in place and still overrides find().
$check(
    (new ReflectionMethod(EncryptedEmailOrmResolver::class, 'find'))->getDeclaringClass()->getName()
        === EncryptedEmailOrmResolver::class,
    'EncryptedEmailOrmResolver no longer declares find()'
);
$check(
    Configure::read('Auth.Identifiers.Password.resolver.className') === EncryptedEmailOrmResolver::class,
    'Password identifier lost the encrypted-email resolver'
);

// 3. The PII-encrypting UsersTable wins over the plugin's own.
foreach (['Users', 'CakeDC/Users.Users'] as $alias) {
    $class = TableRegistry::getTableLocator()->get($alias)::class;
    $check($class === App\Model\Table\UsersTable::class, "alias $alias resolved to $class");
}

// 4. v16 features that need columns this schema does not have stay off.
$check(Configure::read('Users.Login.updateLastLogin') === false, 'users.last_login write is back on');
$check(Configure::read('Auth.Authenticators.OneTimeToken') === null, 'OneTimeToken authenticator is back');

// 4b. The Form authenticator must not fall back to v16's own identifier: it resolves
// users by plaintext email with Authentication.Orm, which matches nothing here.
$formIdentifier = Configure::read('Auth.Authenticators.Form.identifier');
$check(
    ($formIdentifier['Authentication.Password']['resolver']['className'] ?? null) === EncryptedEmailOrmResolver::class,
    'Form authenticator is not using the encrypted-email resolver'
);
$check(
    ($formIdentifier['Authentication.Password']['fields']['username'] ?? null) === ['email'],
    'Form authenticator identifier looks users up by something other than email'
);

// 5. No config key points at a class that no longer exists.
$missing = [];
$configTree = [Configure::read('Auth'), Configure::read('Users'), Configure::read('TwoFactorProcessors')];
array_walk_recursive($configTree, function ($v, $k) use (&$missing): void {
    if (
        is_string($v) && str_contains($v, '\\') && preg_match('/^\\\\?[A-Za-z_][\w\\\\]*$/', $v)
        && !class_exists($v) && !interface_exists($v)
    ) {
        $missing[] = "$k => $v";
    }
});
$check($missing === [], 'config references missing classes: ' . implode(', ', $missing));

if ($failures !== []) {
    fwrite(STDERR, "cake5 auth smoke: FAILED\n - " . implode("\n - ", $failures) . "\n");
    exit(1);
}

echo "cake5 auth smoke: OK\n";
