<?php

declare(strict_types=1);

namespace NodecodeAi\Service\ViewHelper;

use Laminas\ServiceManager\Factory\FactoryInterface;
use NodecodeAi\Service\Client;
use NodecodeAi\View\Helper\NodecodeAiHelper;
use Psr\Container\ContainerInterface;

class NodecodeAiHelperFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): NodecodeAiHelper
    {
        return new NodecodeAiHelper($container->get(Client::class));
    }
}
