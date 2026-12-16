<?php

/**
 * Copyright © 2016-present Spryker Systems GmbH. All rights reserved.
 * Use of this software requires acceptance of the Evaluation License Agreement. See LICENSE file.
 */

namespace SprykerShop\Yves\SessionCustomerValidationPage\FirewallListener;

use Generated\Shared\Transfer\SessionEntityRequestTransfer;
use SprykerShop\Yves\SessionCustomerValidationPage\Dependency\Client\SessionCustomerValidationPageToCustomerClientInterface;
use SprykerShop\Yves\SessionCustomerValidationPage\SessionCustomerValidationPageConfig;
use SprykerShop\Yves\SessionCustomerValidationPageExtension\Dependency\Plugin\CustomerSessionValidatorPluginInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\SessionInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Firewall\AbstractListener;

class ValidateCustomerSessionListener extends AbstractListener implements ValidateCustomerSessionListenerInterface
{
    /**
     * @see \SprykerShop\Yves\CustomerPage\Plugin\Router\CustomerPageRouteProviderPlugin::ROUTE_NAME_LOGIN
     *
     * @var string
     */
    protected const LOGIN_PATH = '/login';

    /**
     * @var int
     */
    protected const SESSION_INVALIDATE_LIFETIME = 0;

    /**
     * @param array<\SprykerShop\Yves\SessionCustomerValidationPageExtension\Dependency\Plugin\CustomerSessionValidatorPluginInterface> $customerSessionValidatorPlugins
     */
    public function __construct(
        protected SessionCustomerValidationPageToCustomerClientInterface $customerClient,
        protected ?CustomerSessionValidatorPluginInterface $customerSessionValidatorPlugin,
        protected SessionCustomerValidationPageConfig $sessionCustomerValidationPageConfig,
        protected array $customerSessionValidatorPlugins,
        protected ?TokenStorageInterface $tokenStorage = null
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return null;
    }

    public function authenticate(RequestEvent $event): void
    {
        if (!$this->isAuthenticated($event)) {
            return;
        }

        $currentCustomer = $this->customerClient->getCustomer();
        if ($currentCustomer === null) {
            return;
        }

        $session = $event->getRequest()->getSession();

        if (!$currentCustomer->getIdCustomer() || !$currentCustomer->getCustomerReference()) {
            $this->customerLogout($session, $event);
        }
        $sessionEntityRequestTransfer = (new SessionEntityRequestTransfer())
            ->setIdEntity($currentCustomer->getIdCustomerOrFail())
            ->setIdSession($session->getId())
            ->setEntityType($this->sessionCustomerValidationPageConfig->getSessionEntityType());

        foreach ($this->getCustomerSessionValidatorPlugins() as $customerSessionValidatorPlugin) {
            $sessionEntityResponseTransfer = $customerSessionValidatorPlugin->validate($sessionEntityRequestTransfer);
            if ($sessionEntityResponseTransfer->getIsSuccessfull() === false) {
                $this->customerLogout($session, $event);
            }
        }
    }

    /**
     * @return array<\SprykerShop\Yves\SessionCustomerValidationPageExtension\Dependency\Plugin\CustomerSessionValidatorPluginInterface>
     */
    protected function getCustomerSessionValidatorPlugins(): array
    {
        if ($this->customerSessionValidatorPlugins !== [] || $this->customerSessionValidatorPlugin === null) {
            return $this->customerSessionValidatorPlugins;
        }

        return [$this->customerSessionValidatorPlugin];
    }

    public function setTokenStorage(TokenStorageInterface $tokenStorage): void
    {
        $this->tokenStorage = $tokenStorage;
    }

    protected function isAuthenticated(RequestEvent $event): bool
    {
        if ($this->tokenStorage === null) {
            return false;
        }

        $token = $this->tokenStorage->getToken();

        return $token !== null && $token->getUser() instanceof UserInterface && $event->getRequest()->hasSession();
    }

    public function customerLogout(SessionInterface $session, RequestEvent $event): void
    {
        $this->customerClient->logout();
        $session->invalidate(static::SESSION_INVALIDATE_LIFETIME);

        /** @var \Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface $tokenStorage */
        $tokenStorage = $this->tokenStorage;
        $tokenStorage->setToken(null);

        $event->setResponse(new RedirectResponse(static::LOGIN_PATH));
    }
}
