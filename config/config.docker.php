<?php

declare(strict_types=1);

return [
    'ConnectionStrings' => [
        'StorageDatabase' => 'mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4',
    ],
    'StorageGateway' => [
        'S3' => [
            'Region' => 'us-east-1',
            'AccessKeyId' => 'storage',
            'SecretAccessKey' => 'storage',
            'ServiceUrl' => 'http://s3:8333',
            'PublicUrl' => 'http://localhost:8333',
            'UsePathStyle' => true,
        ],
    ],
    'database' => [
        'dsn' => 'mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4',
        'user' => 'storage',
        'password' => 'storage',
    ],
];
