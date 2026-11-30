<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Database\Type\EncryptedType;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Core\Exception\MissingPluginException;
use Cake\Database\TypeFactory;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;

/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 */
class Application extends BaseApplication
{
    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        $this->addPlugin('Josegonzalez/Upload');

        // Register the encrypted DB type for PII columns (email, first/last name).
        // This must run before any table schema is initialised.
        TypeFactory::map('encrypted', EncryptedType::class);

        // Call parent to load bootstrap from files.
        parent::bootstrap();

        if (PHP_SAPI === 'cli') {
            $this->bootstrapCli();
        } else {
            FactoryLocator::add(
                'Table',
                (new TableLocator())->allowFallbackClass(false)
            );
        }

        /*
         * Only try to load DebugKit in development mode
         * Debug Kit should not be installed on a production system
         */
        if (Configure::read('debug')) {
            $this->addPlugin('DebugKit');
        }

        Configure::write('Users.config', ['users']);

        $identifiers = Configure::read('Auth.Identifiers');
        $identifiers['Password']['fields']['username'] = 'email';
        Configure::write('Auth.Identifiers', $identifiers);

        $authenticators = Configure::read('Auth.Authenticators');
        $authenticators['Form']['fields']['username'] = 'email';
        Configure::write('Auth.Authenticators', $authenticators);

        $this->addPlugin('CakeDC/Users', ['bootstrap' => true, 'routes' => true]);
    }

    /**
     * After all plugins bootstrap, re-apply our UsersTable override.
     *
     * CakeDC/Users config/bootstrap.php runs during pluginBootstrap() and
     * unconditionally calls setConfig('CakeDC/Users.Users', ...) — overwriting
     * anything we set in bootstrap(). Overriding pluginBootstrap() here lets us
     * re-apply the config after the plugin bootstrap file has run.
     */
    public function pluginBootstrap(): void
    {
        parent::pluginBootstrap();

        $locator = \Cake\ORM\TableRegistry::getTableLocator();

        // Override both aliases so email encryption is always active regardless
        // of which alias the plugin's internal code uses.
        foreach (['Users', 'CakeDC/Users.Users'] as $alias) {
            if (!$locator->exists($alias)) {
                $locator->setConfig($alias, [
                    'className' => \App\Model\Table\UsersTable::class,
                ]);
            }
        }

        // cakedc/users 16 ships a magic-link authenticator that queries
        // users.login_token / login_token_date. Those columns do not exist in this
        // schema and adding them is a DDL change on the shared production DB, so
        // drop the authenticator rather than let a stray ?token= hit a missing column.
        Configure::delete('Auth.Authenticators.OneTimeToken');

        // cakedc/users 16 gives the Form authenticator its own embedded identifier,
        // which resolves users with Authentication.Orm against plaintext `username`
        // and `email`. This app stores `email` as ciphertext and looks it up through
        // `email_hash`, so the default identifier matches nothing and every login
        // fails. Point it at the app resolver. Written here, after the plugin config
        // has merged, because Configure::write replaces the subtree - merging the same
        // keys from config/users.php would instead append to the default field list.
        Configure::write('Auth.Authenticators.Form.identifier', [
            'Authentication.Password' => [
                'fields' => [
                    'username' => ['email'],
                    'password' => 'password',
                ],
                'resolver' => [
                    'className' => \App\Authentication\Resolver\EncryptedEmailOrmResolver::class,
                    'finder' => 'active',
                ],
            ],
        ]);
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Catch any exceptions in the lower layers,
            // and make an error page/response
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // Handle plugin/theme assets like CakePHP normally does.
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))

            // Add routing middleware.
            // If you have a large number of routes connected, turning on routes
            // caching in production could improve performance.
            // See https://github.com/CakeDC/cakephp-cached-routing
            ->add(new RoutingMiddleware($this))

            // Parse various types of encoded request bodies so that they are
            // available as array through $request->getData()
            // https://book.cakephp.org/4/en/controllers/middleware.html#body-parser-middleware
            ->add(new BodyParserMiddleware());

            // Cross Site Request Forgery (CSRF) Protection Middleware
            // https://book.cakephp.org/4/en/security/csrf.html#cross-site-request-forgery-csrf-middleware
            //->add(new CsrfProtectionMiddleware([
            //    'httponly' => true,
            //]));

        return $middlewareQueue;
    }

    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/4/en/development/dependency-injection.html#dependency-injection
     */
    public function services(ContainerInterface $container): void
    {
    }

    /**
     * Bootstrapping for CLI application.
     *
     * That is when running commands.
     *
     * @return void
     */
    protected function bootstrapCli(): void
    {
        $this->addOptionalPlugin('Bake');

        $this->addPlugin('Migrations');

        // Load more plugins here
    }
}
