<?php

declare(strict_types=1);

namespace Omeka\Module;

use Laminas\EventManager\EventManagerAwareTrait;
use Laminas\EventManager\SharedEventManagerInterface;
use Laminas\ModuleManager\Feature\ConfigProviderInterface;
use Laminas\Mvc\Controller\AbstractController;
use Laminas\Mvc\MvcEvent;
use Laminas\ServiceManager\ServiceLocatorInterface;
use Laminas\View\Renderer\PhpRenderer;

abstract class AbstractModule implements ConfigProviderInterface
{
    use EventManagerAwareTrait;

    /** @var ServiceLocatorInterface|null */
    protected $serviceLocator;

    public function onBootstrap(MvcEvent $event)
    {
        $this->setServiceLocator($event->getApplication()->getServiceManager());
        $this->attachListeners($this->getServiceLocator()->get('SharedEventManager'));
    }

    public function install(ServiceLocatorInterface $serviceLocator)
    {
    }

    public function uninstall(ServiceLocatorInterface $serviceLocator)
    {
    }

    public function upgrade($oldVersion, $newVersion, ServiceLocatorInterface $serviceLocator)
    {
    }

    public function getConfigForm(PhpRenderer $renderer)
    {
    }

    public function handleConfigForm(AbstractController $controller)
    {
    }

    public function attachListeners(SharedEventManagerInterface $sharedEventManager)
    {
    }

    public function getConfig()
    {
        return [];
    }

    public function setServiceLocator(ServiceLocatorInterface $serviceLocator)
    {
        $this->serviceLocator = $serviceLocator;
    }

    public function getServiceLocator()
    {
        return $this->serviceLocator;
    }
}
