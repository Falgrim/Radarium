<?php

declare(strict_types=1);

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class PublishUnspecifiedBuilderSpecialitiesTest extends TestCase
{
    public function test_requires_dry_run_or_apply(): void
    {
        $code = Artisan::call('app:builders:publish_unspecified_speciality');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ровно один флаг', Artisan::output());
    }

    public function test_rejects_both_flags(): void
    {
        $code = Artisan::call('app:builders:publish_unspecified_speciality', [
            '--dry-run' => true,
            '--apply' => true,
        ]);

        $this->assertSame(1, $code);
    }
}
