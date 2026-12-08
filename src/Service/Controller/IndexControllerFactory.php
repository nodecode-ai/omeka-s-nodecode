<?php

declare(strict_types=1);

namespace NodecodeAi\Service\Controller;

use Laminas\ServiceManager\Factory\FactoryInterface;
use NodecodeAi\Controller\Admin\IndexController;
use NodecodeAi\Service\Client;
use Psr\Container\ContainerInterface;

class IndexControllerFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): IndexController
    {
        return new IndexController(
            $container->get(Client::class),
            $container->get('FormElementManager')
        );
    }
}
