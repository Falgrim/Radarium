<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\BuilderUnspecifiedSpeciality;
use ReflectionClass;
use Tests\TestCase;

final class BuilderUnspecifiedSpecialityTest extends TestCase
{
    protected function tearDown(): void
    {
        BuilderUnspecifiedSpeciality::forgetCache();
        parent::tearDown();
    }

    public function test_without_sentinel_filters_id(): void
    {
        $this->setCachedSentinelId(42);
        $this->assertSame([1, 3], BuilderUnspecifiedSpeciality::withoutSentinel([1, 42, 3]));
    }

    public function test_pivot_ids_for_card_uses_sentinel_when_empty(): void
    {
        $this->setCachedSentinelId(42);
        $this->assertSame([42], BuilderUnspecifiedSpeciality::pivotIdsForCard([]));
        $this->assertSame([5, 7], BuilderUnspecifiedSpeciality::pivotIdsForCard([5, 42, 7]));
    }

    public function test_is_unspecified_id(): void
    {
        $this->setCachedSentinelId(42);
        $this->assertTrue(BuilderUnspecifiedSpeciality::isUnspecifiedId(42));
        $this->assertFalse(BuilderUnspecifiedSpeciality::isUnspecifiedId(7));
        $this->assertFalse(BuilderUnspecifiedSpeciality::isUnspecifiedId(null));
    }

    private function setCachedSentinelId(int $id): void
    {
        $ref = new ReflectionClass(BuilderUnspecifiedSpeciality::class);
        $cached = $ref->getProperty('cachedId');
        $cached->setAccessible(true);
        $cached->setValue(null, $id);
        $resolved = $ref->getProperty('resolved');
        $resolved->setAccessible(true);
        $resolved->setValue(null, true);
    }
}
