<?php

return [
    [
        'label' => 'Overview',
        'items' => [
            ['label' => 'Books', 'route' => 'books.index',     'icon' => 'books'],
        ],
    ],
    [
        'label' => 'Management',
        'items' => [
            ['label' => 'Orders',    'route' => 'orders.index',    'icon' => 'package'],
            ['label' => 'Categories', 'route' => 'categories.index', 'icon' => 'tags'],
            ['label' => 'Authors', 'route' => 'categories.index', 'icon' => 'feather'],
        ],
    ],
];