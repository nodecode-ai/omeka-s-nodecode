<?php

declare(strict_types=1);

namespace NodecodeAi\Service;

use Laminas\ServiceManager\Factory\FactoryInterface;
use NodecodeAi\Config\Settings;
use Psr\Container\ContainerInterface;

class ClientFactory implements FactoryInterface
{
    public function __invoke(ContainerInterface $container, $requestedName, ?array $options = null): Client
    {
        $omekaSettings = $container->get('Omeka\Settings');
        return new Client(Settings::fromOmekaSettings($omekaSettings));
    }
}
