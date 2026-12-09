<?php

namespace Tests\Unit;

use App\Services\SkillMatchService;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class SkillMatchTest extends TestCase
{
    private SkillMatchService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new SkillMatchService();
    }

    #[Test]
    public function it_returns_zero_when_job_has_no_required_skills(): void
    {
       
        $result = $this->service->calculate([1, 2, 3], []);

        $this->assertEquals(0.0, $result);
    }

    #[Test]
    public function it_returns_one_hundred_for_a_full_match(): void
    {
        $result = $this->service->calculate([1, 2, 3], [1, 2, 3]);

        $this->assertEquals(100.0, $result);
    }

    #[Test]
    public function it_returns_correct_percentage_for_a_partial_match(): void
    {
        $result = $this->service->calculate([1, 2, 3, 4], [1, 2, 3, 5]);

        $this->assertEquals(75.0, $result);
    }

    #[Test]
    public function it_returns_zero_when_there_is_no_overlap(): void
    {
       
        $result = $this->service->calculate([10, 11, 12], [1, 2, 3]);

        $this->assertEquals(0.0, $result);
    }

    #[Test]
    public function it_returns_zero_when_candidate_has_no_skills(): void
    {
        
        $result = $this->service->calculate([], [1, 2, 3]);

        $this->assertEquals(0.0, $result);
    }
}
