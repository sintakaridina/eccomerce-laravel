<?php

return [
    'default' => env('FILESYSTEM_DISK', 's3'),

    'disks' => [
        's3' => [
            'driver' => 's3',
            'key' => env('S3_ACCESS_KEY', 'minioadmin'),
            'secret' => env('S3_SECRET_KEY', 'minioadmin'),
            'region' => env('S3_REGION', 'us-east-1'),
            'bucket' => env('S3_BUCKET', 'ecommerce-media'),
            'url' => env('S3_PUBLIC_BASE_URL', 'http://localhost:9000'),
            'endpoint' => env('S3_ENDPOINT', 'http://localhost:9000'),
            'use_path_style_endpoint' => true,
            'throw' => true,
        ],
    ],
];
