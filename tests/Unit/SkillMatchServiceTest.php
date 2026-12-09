<?php

namespace Tests\Unit;

use App\Services\SkillMatchService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SkillMatchServiceTest extends TestCase
{
    #[Test]
    public function it_calculates_skill_match_percentage(): void
    {
        $service = new SkillMatchService();

        $result = $service->calculate(
            [1, 2, 3, 4],
            [1, 2, 3, 5]
        );

        $this->assertEquals(75.0, $result);
    }

    #[Test]
    public function it_returns_zero_when_job_has_no_required_skills(): void
    {
        $service = new SkillMatchService();

        $result = $service->calculate([1, 2, 3], []);

        $this->assertEquals(0.0, $result);
    }

    #[Test]
    public function it_returns_one_hundred_when_all_job_skills_match(): void
    {
        $service = new SkillMatchService();

        $result = $service->calculate(
            [1, 2, 3],
            [1, 2, 3]
        );

        $this->assertEquals(100.0, $result);
    }
}
