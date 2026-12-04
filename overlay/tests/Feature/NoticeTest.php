<?php

namespace Tests\Feature;

use App\Models\Notice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_notices_are_listed_newest_first(): void
    {
        Notice::create(['title' => 'Old', 'body' => 'x', 'published_on' => '2026-01-01']);
        Notice::create(['title' => 'New', 'body' => 'y', 'published_on' => '2026-06-01']);
        $this->assertSame(['New', 'Old'], Notice::latestFirst()->pluck('title')->all());
    }
}
