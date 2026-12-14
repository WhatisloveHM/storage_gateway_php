<?php

declare(strict_types=1);

namespace Tests\Unit\Domain;

use App\Domain\Exception\MisconfiguredTenantException;
use App\Domain\StorageDefaults;
use App\Domain\StorageMode;
use App\Domain\StorageTargetResolver;
use App\Domain\TenantProfile;
use PHPUnit\Framework\TestCase;

final class StorageTargetResolverTest extends TestCase
{
    private StorageDefaults $defaults;
    private StorageTargetResolver $resolver;

    protected function setUp(): void
    {
        $this->defaults = new StorageDefaults('shared-bucket', 'cdn.example', true, 'us-east-1');
        $this->resolver = new StorageTargetResolver();
    }

    public function testNoProfileUsesSharedFallback(): void
    {
        $target = $this->resolver->resolve(null, $this->defaults);
        $this->assertSame('shared-bucket', $target->bucket);
        $this->assertSame('cdn.example', $target->cdnDomain);
        $this->assertTrue($target->cdnEnabled);
        $this->assertSame('us-east-1', $target->region);
    }

    public function testSharedProfileNullOverridesUseDefaults(): void
    {
        $profile = $this->profile(StorageMode::Shared, null, null, null, null, true);
        $target = $this->resolver->resolve($profile, $this->defaults);
        $this->assertSame('shared-bucket', $target->bucket);
        $this->assertSame('cdn.example', $target->cdnDomain);
    }

    public function testSharedProfileCanDisableCdn(): void
    {
        $profile = $this->profile(StorageMode::Shared, null, null, null, null, false);
        $target = $this->resolver->resolve($profile, $this->defaults);
        $this->assertFalse($target->cdnEnabled);
    }

    public function testDedicatedProfileUsesDedicatedTarget(): void
    {
        $profile = $this->profile(StorageMode::Dedicated, null, 'dedicated-bucket', null, 'dedicated.example', true);
        $target = $this->resolver->resolve($profile, $this->defaults);
        $this->assertSame('dedicated-bucket', $target->bucket);
        $this->assertSame('dedicated.example', $target->cdnDomain);
    }

    public function testDedicatedProfileWithoutBucketThrows(): void
    {
        $profile = $this->profile(StorageMode::Dedicated, null, null, null, null, true);
        $this->expectException(MisconfiguredTenantException::class);
        $this->resolver->resolve($profile, $this->defaults);
    }

    public function testEmptyStringsAreNull(): void
    {
        $profile = $this->profile(StorageMode::Shared, '', '', '', '', true);
        $target = $this->resolver->resolve($profile, $this->defaults);
        $this->assertSame('shared-bucket', $target->bucket);
        $this->assertSame('cdn.example', $target->cdnDomain);

        $dedicated = $this->profile(StorageMode::Dedicated, null, '', null, '', true);
        $this->expectException(MisconfiguredTenantException::class);
        $this->resolver->resolve($dedicated, $this->defaults);
    }

    private function profile(StorageMode $mode, ?string $sharedBucket, ?string $dedicatedBucket, ?string $sharedCdn, ?string $dedicatedCdn, bool $cdn): TenantProfile
    {
        return new TenantProfile('t1', 'basic', $mode, 'eu-west-1', $sharedBucket, $dedicatedBucket, $sharedCdn, $dedicatedCdn, $cdn);
    }
}
