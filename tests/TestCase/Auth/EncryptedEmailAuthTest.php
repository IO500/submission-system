<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * The PII path: `users.email` is AES-encrypted at rest and looked up through the HMAC
 * `email_hash`, by an App UsersTable and an App resolver that both override cakedc/users
 * internals. A plugin upgrade can silently disable either half - writing plaintext email,
 * or breaking every login - so both directions are asserted here.
 *
 * Each test issues a GET first: the CakeDC plugin config (and with it the App UsersTable
 * override) is only loaded once the application has bootstrapped for a request.
 */
class EncryptedEmailAuthTest extends TestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    protected array $fixtures = ['app.Users'];

    private const EMAIL = 'migration-check@example.org';
    private const PASSWORD = 'Str0ng-Passw0rd!';

    private function createUser(string $username): \Cake\Datasource\EntityInterface
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $user = $users->newEntity([
            'username' => $username,
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'first_name' => 'Migration',
            'last_name' => 'Check',
            'active' => true,
            'is_superuser' => false,
            'role' => 'user',
            'role_id' => 1,
        ], ['validate' => false]);

        return $users->saveOrFail($user);
    }

    /**
     * Saving a user must store ciphertext in `email`/`first_name` and the HMAC in
     * `email_hash`, and the ORM must hand the address back in plain text.
     */
    public function testUserSaveWritesEncryptedEmail(): void
    {
        $this->get('/register');
        $this->assertResponseOk('the CakeDC register page does not render');

        $this->createUser('migration_check');

        // Read the raw columns, bypassing the ORM type that decrypts on the way out.
        $row = ConnectionManager::get('test')
            ->execute(
                'SELECT email, email_hash, first_name FROM users WHERE username = :u',
                ['u' => 'migration_check']
            )
            ->fetch('assoc');

        $this->assertNotEmpty($row, 'the user was not saved');
        $this->assertNotSame(self::EMAIL, $row['email'], 'email was stored as plaintext');
        $this->assertStringNotContainsString('@', (string)$row['email'], 'email ciphertext still holds the address');
        $this->assertNotSame('Migration', $row['first_name'], 'first_name was stored as plaintext');
        $this->assertSame(
            hash_hmac('sha256', self::EMAIL, (string)Configure::read('App.emailEncryptionKey')),
            $row['email_hash'],
            'email_hash is not the HMAC of the address'
        );

        $user = TableRegistry::getTableLocator()->get('Users')
            ->find()->where(['username' => 'migration_check'])->firstOrFail();
        $this->assertSame(self::EMAIL, $user->email, 'the ORM did not decrypt the stored email');
    }

    /**
     * Logging in by email must still resolve through `email_hash`
     * (EncryptedEmailOrmResolver) rather than matching the ciphertext column.
     */
    public function testLoginByEmailResolvesThroughHash(): void
    {
        $this->get('/login');
        $this->assertResponseOk('the CakeDC login page does not render');

        $user = $this->createUser('migration_login');

        $this->post('/login', ['email' => self::EMAIL, 'password' => self::PASSWORD]);

        $this->assertRedirect('/', 'login did not succeed');
        $this->assertSession($user->id, 'Auth.id');
    }

    /**
     * The profile page both renders the CakeDC override and displays the decrypted PII.
     * v16 tightened `UserHelper::socialConnectLinkList()` to `array`, and this app has no
     * social_accounts table, so the stale override crashed the page with a TypeError.
     */
    public function testProfilePageRendersDecryptedDetails(): void
    {
        $this->get('/login');
        $user = $this->createUser('migration_profile');

        $this->session(['Auth' => $user->toArray()]);
        $this->get('/users/profile');

        $this->assertResponseOk('the profile page did not render');
        $this->assertResponseContains(self::EMAIL, 'the profile page did not show the decrypted email');
        $this->assertResponseContains('Migration', 'the profile page did not show the decrypted first name');
    }

    /**
     * A wrong password must not authenticate - proves the hash lookup is not matching
     * blindly.
     */
    public function testLoginRejectsWrongPassword(): void
    {
        $this->get('/login');
        $this->createUser('migration_wrongpw');

        $this->post('/login', ['email' => self::EMAIL, 'password' => 'not-the-password']);

        $this->assertNull($this->_requestSession->read('Auth.id'), 'a wrong password logged in');
    }
}
