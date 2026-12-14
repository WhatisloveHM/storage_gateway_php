INSERT IGNORE INTO tenant_storage_profiles (
    tenant_id, plan, storage_mode, provider, region,
    shared_bucket, dedicated_bucket, shared_cdn_domain,
    dedicated_cdn_domain, images_cdn_enabled, updated_at
) VALUES (
    'demo-shared', 'standard', 'shared', 's3_compatible', 'us-east-1',
    'storage-gateway', NULL, NULL,
    NULL, 1, UTC_TIMESTAMP()
);

INSERT IGNORE INTO tenant_storage_profiles (
    tenant_id, plan, storage_mode, provider, region,
    shared_bucket, dedicated_bucket, shared_cdn_domain,
    dedicated_cdn_domain, images_cdn_enabled, updated_at
) VALUES (
    'demo-dedicated', 'premium', 'dedicated', 's3_compatible', 'us-east-1',
    NULL, 'demo-dedicated-storage', NULL,
    'cdn.demo-dedicated.local', 1, UTC_TIMESTAMP()
);
