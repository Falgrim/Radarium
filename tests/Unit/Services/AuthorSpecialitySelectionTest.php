<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Services\AuthorSpecialitySelection;
use Tests\TestCase;

final class AuthorSpecialitySelectionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['author_speciality_profile.selection_mode' => 'union']);
    }

    public function test_union_keeps_all_specialities_from_agg_up_to_max(): void
    {
        $agg = [
            11 => ['score' => 3.2, 'share' => 0.40, 'support' => 5],
            1 => ['score' => 0.9, 'share' => 0.20, 'support' => 1],
            20 => ['score' => 0.35, 'share' => 0.08, 'support' => 1],
        ];

        $selected = AuthorSpecialitySelection::selectTop($agg, 100, 6);

        $this->assertSame([11, 1, 20], $selected);
    }

    public function test_union_respects_max(): void
    {
        $agg = [
            11 => ['score' => 3.0, 'share' => 0.40, 'support' => 5],
            41 => ['score' => 1.5, 'share' => 0.20, 'support' => 1],
            42 => ['score' => 1.4, 'share' => 0.20, 'support' => 1],
            20 => ['score' => 1.3, 'share' => 0.20, 'support' => 1],
        ];
        $selected = AuthorSpecialitySelection::selectTop($agg, 2, 8);

        $this->assertSame([11, 41], $selected);
    }

    public function test_union_skips_non_positive_scores(): void
    {
        $agg = [
            11 => ['score' => 1.0, 'share' => 1.0, 'support' => 1],
            99 => ['score' => 0.0, 'share' => 0.0, 'support' => 0],
        ];
        $selected = AuthorSpecialitySelection::selectTop($agg, 10, 1);

        $this->assertSame([11], $selected);
    }

    public function test_union_empty_agg(): void
    {
        $this->assertSame([], AuthorSpecialitySelection::selectTop([], 3, 1));
    }

    public function test_thresholds_mode_still_filters_secondary_by_support(): void
    {
        config(['author_speciality_profile.selection_mode' => 'thresholds']);
        $thresholds = [
            'primary_score_min' => 0.20,
            'primary_score_floor' => 0.15,
            'secondary_share_min' => 0.20,
            'secondary_vs_top_ratio' => 0.35,
            'secondary_support_min' => 2,
            'few_posts_combined_min' => 0.5,
        ];
        $agg = [
            11 => ['score' => 2.0, 'share' => 0.55, 'support' => 4],
            41 => ['score' => 1.0, 'share' => 0.28, 'support' => 1],
        ];
        $selected = AuthorSpecialitySelection::selectTop($agg, 3, 5, $thresholds);
        $this->assertSame([11], $selected);

        $agg[41]['support'] = 2;
        $this->assertSame([11, 41], AuthorSpecialitySelection::selectTop($agg, 3, 5, $thresholds));
    }

    public function test_reposts_do_not_inflate_via_zero_weight_duplicates(): void
    {
        $hashes = [
            1 => 'aaa',
            2 => 'aaa',
            3 => 'aaa',
            4 => 'bbb',
        ];
        $ages = [1 => 1.0, 2 => 1.0, 3 => 1.0, 4 => 1.0];
        $weights = AuthorSpecialitySelection::postWeights($hashes, $ages, 12.0, 0.3);

        $this->assertGreaterThan(0, $weights[1]);
        $this->assertSame(0.0, $weights[2]);
        $this->assertSame(0.0, $weights[3]);
        $this->assertGreaterThan(0, $weights[4]);
        $this->assertGreaterThan($weights[4], $weights[1]);
    }

    public function test_fresh_posts_outweigh_old(): void
    {
        $hashes = [1 => 'old', 2 => 'new'];
        $ages = [1 => 36.0, 2 => 1.0];
        $weights = AuthorSpecialitySelection::postWeights($hashes, $ages, 12.0, 0.3);

        $this->assertGreaterThan(0.0, $weights[1]);
        $this->assertGreaterThan($weights[1], $weights[2]);
    }
}
