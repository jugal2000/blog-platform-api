<?php

namespace Tests\Unit;

use App\Services\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    private HtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sanitizer = new HtmlSanitizer;
    }

    public function test_comment_body_strips_all_html(): void
    {
        $dirty = '<p>Hello <strong>there</strong></p><script>alert(1)</script>';

        $this->assertSame('Hello there', $this->sanitizer->stripAll($dirty));
    }

    public function test_post_body_keeps_whitelisted_tags(): void
    {
        $input = '<p>Intro</p><strong>bold</strong><em>italic</em><ul><li>one</li></ul>';

        $clean = $this->sanitizer->allowBasic($input);

        $this->assertStringContainsString('<p>Intro</p>', $clean);
        $this->assertStringContainsString('<strong>bold</strong>', $clean);
        $this->assertStringContainsString('<li>one</li>', $clean);
    }

    public function test_post_body_strips_disallowed_tags_but_keeps_text(): void
    {
        $input = '<p>Keep</p><script>alert(1)</script><iframe src="x"></iframe>';

        $clean = $this->sanitizer->allowBasic($input);

        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('<iframe', $clean);
        $this->assertStringContainsString('<p>Keep</p>', $clean);
    }

    public function test_post_body_removes_event_handler_attributes(): void
    {
        $input = '<a href="https://ok.test" onclick="steal()">link</a>';

        $clean = $this->sanitizer->allowBasic($input);

        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringContainsString('href="https://ok.test"', $clean);
    }

    public function test_post_body_neutralises_javascript_urls(): void
    {
        $input = '<a href="javascript:alert(1)">x</a>';

        $clean = $this->sanitizer->allowBasic($input);

        $this->assertStringNotContainsString('javascript:', $clean);
    }
}
