<?php

declare(strict_types=1);

return [
    'StorageGateway' => [
        'TenantPathPrefix' => 'tenants',
        'SharedBucket' => 'storage-gateway',
        'SharedCdnDomain' => null,
        'ImagesCdnEnabledDefault' => false,
        'PresignedUrlTtlSeconds' => 3600,
        'InternalToken' => null,
        'ThumbnailSizes' => [
            ['width' => 200, 'height' => 200, 'fit' => 'cover', 'format' => 'webp'],
            ['width' => 800, 'height' => 0, 'fit' => 'inside', 'format' => 'jpeg'],
        ],
        'S3' => [
            'Region' => 'us-east-1',
            'AccessKeyId' => 'storage',
            'SecretAccessKey' => 'storage',
            'ServiceUrl' => 'http://s3:8333',
            'PublicUrl' => 'http://localhost:8333',
            'UsePathStyle' => true,
        ],
        'MaxUploadBytes' => 20971520,
    ],
    'database' => [
        'dsn' => 'mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4',
        'user' => 'storage',
        'password' => 'storage',
    ],
    'ConnectionStrings' => [
        'StorageDatabase' => 'mysql:host=mysql;port=3306;dbname=storage_gateway;charset=utf8mb4',
    ],
];
