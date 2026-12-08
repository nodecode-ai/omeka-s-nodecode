<?php

declare(strict_types=1);

namespace NodecodeAi;

use Laminas\Router\Http\Segment;

return [
    'service_manager' => [
        'factories' => [
            Service\Client::class => Service\ClientFactory::class,
        ],
    ],
    'form_elements' => [
        'invokables' => [
            Form\ConfigForm::class => Form\ConfigForm::class,
            Form\WorkbenchForm::class => Form\WorkbenchForm::class,
        ],
    ],
    'controllers' => [
        'factories' => [
            Controller\Admin\IndexController::class => Service\Controller\IndexControllerFactory::class,
        ],
    ],
    'view_helpers' => [
        'factories' => [
            'nodecodeAi' => Service\ViewHelper\NodecodeAiHelperFactory::class,
        ],
    ],
    'view_manager' => [
        'template_path_stack' => [
            dirname(__DIR__) . '/view',
        ],
    ],
    'router' => [
        'routes' => [
            'admin' => [
                'child_routes' => [
                    'nodecode-ai' => [
                        'type' => Segment::class,
                        'options' => [
                            'route' => '/nodecode-ai[/:action]',
                            'constraints' => [
                                'action' => '[a-z-]+',
                            ],
                            'defaults' => [
                                '__NAMESPACE__' => 'NodecodeAi\Controller\Admin',
                                'controller' => Controller\Admin\IndexController::class,
                                'action' => 'index',
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
    'navigation' => [
        'AdminModule' => [
            [
                'label' => 'Nodecode AI', // @translate
                'route' => 'admin/nodecode-ai',
                'resource' => Controller\Admin\IndexController::class,
                'privilege' => 'index',
                'class' => 'o-icon- fa-robot',
            ],
        ],
    ],
];
