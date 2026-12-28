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

use App\Policy\RequestPolicy;
use Authentication\AuthenticationService;
use Authentication\AuthenticationServiceInterface;
use Authentication\AuthenticationServiceProviderInterface;
use Authentication\Identifier\PasswordIdentifier;
use Authentication\Identifier\Resolver\OrmResolver;
use Authentication\Middleware\AuthenticationMiddleware;
use Authorization\AuthorizationService;
use Authorization\AuthorizationServiceInterface;
use Authorization\AuthorizationServiceProviderInterface;
use Authorization\Exception\ForbiddenException;
use Authorization\Exception\MissingIdentityException;
use Authorization\Middleware\AuthorizationMiddleware;
use Authorization\Middleware\RequestAuthorizationMiddleware;
use Authorization\Policy\MapResolver;
use Cake\Core\Configure;
use Cake\Core\Exception\MissingPluginException;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\Middleware\EncryptedCookieMiddleware;
use Cake\Http\Middleware\RateLimitMiddleware;
use Cake\Http\Middleware\SecurityHeadersMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\Http\ServerRequest;
use Cake\I18n\DateTime;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

class Application extends BaseApplication
    implements AuthenticationServiceProviderInterface, AuthorizationServiceProviderInterface
{

    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        $this->addPlugin('Authentication');
        $this->addPlugin('Authorization');

        if (Configure::read('debug')) {
            Configure::write('DebugKit.ignoreAuthorization', true);
            $this->addPlugin('DebugKit', ['bootstrap' => true]);
            $this->addPlugin('Bake');
        }

        $this->addPlugin('Migrations');
        $this->addPlugin('AssetCompress', ['bootstrap' => true]);
        $this->addPlugin('Queue');

        $this->addPlugin('Admin');

        $this->addPlugin('Feed', ['bootstrap' => true]);

    }

    private function getLoginRateLimitMiddleware(string $type, int $limit): RateLimitMiddleware
    {
        return new RateLimitMiddleware([
            'limit' => $limit,
            'window' => 15 * 60,
            'message' => 'Zu viele Anmeldeversuche. Bitte versuche es in 15 Minuten erneut.',
            // the Form authenticator only accepts this exact path (loginUrl), but any http method with a body
            'skipCheck' => fn(ServerRequestInterface $request): bool => $request->getUri()->getPath() !== '/users/login' || empty($request->getParsedBody()),
            'identifierCallback' => $type === 'email' ? $this->getLoginRateLimitEmail(...) : null,
            'keyGenerator' => fn(string $identifier): string => 'login_rate_limit_' . $type . '_' . hash('xxh3', $identifier),
        ]);
    }

    /**
     * The database collation treats e.g. "jöhn" and "john" as equal, so all addresses
     * with non-ascii characters share one limit instead of getting one per spelling.
     */
    private function getLoginRateLimitEmail(ServerRequestInterface $request): string
    {
        $email = $request instanceof ServerRequest ? $request->getData('email') : '';
        $email = is_string($email) ? strtolower(trim($email)) : '';
        return preg_match('/^[\x21-\x7E]*$/D', $email) === 1 ? $email : 'non-ascii';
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

        ->add((new SecurityHeadersMiddleware())
            ->noSniff()
            ->setReferrerPolicy(SecurityHeadersMiddleware::STRICT_ORIGIN_WHEN_CROSS_ORIGIN)
        )

        ->add(function (ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface {
            $response = $handler->handle($request)
                ->withHeader('Strict-Transport-Security', 'max-age=31536000');
            if (!str_starts_with(strtolower($request->getUri()->getPath()), '/widgets/')) {
                $response = $response->withHeader('X-Frame-Options', 'SAMEORIGIN');
            }
            return $response;
        })

        // Handle plugin/theme assets like CakePHP normally does.
        ->add(new AssetMiddleware([
            'cacheTime' => Configure::read('Asset.cacheTime'),
        ]))

        ->add(new CsrfProtectionMiddleware())

        ->add(new RoutingMiddleware($this))

        ->add (new EncryptedCookieMiddleware(
            ['CookieAuth'],
            Configure::read('Security.cookieKey')
        ))
    
        ->add($this->getLoginRateLimitMiddleware('ip', 30))
        ->add($this->getLoginRateLimitMiddleware('email', 10))

        ->add(new AuthenticationMiddleware($this))

        ->add(new BodyParserMiddleware())

        ->add(
            new AuthorizationMiddleware($this, [
                'unauthorizedHandler' => [
                    'className' => 'CustomRedirect',
                    'url' => Configure::read('AppConfig.htmlHelper')->urlLogin(),
                    'exceptions' => [
                        MissingIdentityException::class,
                        ForbiddenException::class,
                    ],
                ],
            ])
        )

        ->add(new RequestAuthorizationMiddleware())

        // Catch any exceptions in the lower layers, and make an error page/response
        // needs to be added as last middleware to make production error page work (identity, csrf token)
        ->add(new ErrorHandlerMiddleware(Configure::read('Error')))

        ;

        return $middlewareQueue;
    }

    public function getAuthenticationService(ServerRequestInterface $request): AuthenticationServiceInterface
    {

        $fields = [
            PasswordIdentifier::CREDENTIAL_USERNAME => 'email',
            PasswordIdentifier::CREDENTIAL_PASSWORD => 'password',
        ];
        $service = new AuthenticationService();
        $service->setConfig([
            'queryParam' => 'redirect',
        ]);

        $ormResolver = [
            'className' => OrmResolver::class,
            'finder' => 'auth', // UsersTable::findAuth
        ];

        $identifier = [
            'className' => 'App.NonPrivatizedPassword',
            'resolver' => $ormResolver,
            'fields' => $fields,
        ];
        
        // Load the authenticators
        $service->loadAuthenticator('App.AppPrimaryKeySession', [
            'identifier' => [
                'className' => 'Authentication.Token',
                'resolver' => $ormResolver,
                'dataField' => 'key',
                'tokenField' => 'Users.uid',
            ],
            'idField' => 'uid',
        ]);

        $service->loadAuthenticator('Authentication.Form', [
            'loginUrl' => Configure::read('AppConfig.htmlHelper')->urlLogin(),
            'fields' => [PasswordIdentifier::CREDENTIAL_USERNAME => 'email'],
            'identifier' => $identifier,
        ]);
        
        $service->loadAuthenticator('Authentication.Cookie', [
            'fields' => $fields,
            'loginUrl' => Configure::read('AppConfig.htmlHelper')->urlLogin(),
            'cookie' => [
                'expires' => new DateTime('+90 day'),
                'secure' => true,
            ],
            'identifier' => $identifier,
        ]);

        return $service;
    }

    public function getAuthorizationService(ServerRequestInterface $request): AuthorizationServiceInterface
    {
        $mapResolver = new MapResolver();
        $mapResolver->map(ServerRequest::class, RequestPolicy::class);
        return new AuthorizationService($mapResolver);
    }

}