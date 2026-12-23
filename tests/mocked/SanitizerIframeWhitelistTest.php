<?php

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('mocked')]
final class SanitizerIframeWhitelistTest extends TestCase {

	private ?PluginHost $saved_instance = null;

	protected function setUp(): void {
		$_SESSION ??= [];

		// Stand in for Af_Youtube_Embed: HOOK_IFRAME_WHITELISTED accepts www.youtube.com
		$stub = new class extends PluginHost {
			public function run_hooks_until($hook, $check, ...$params): bool {
				return $hook == PluginHost::HOOK_IFRAME_WHITELISTED && ($params[0] ?? null) == 'www.youtube.com';
			}
		};

		$prop = new ReflectionProperty(PluginHost::class, 'instance');
		$this->saved_instance = $prop->getValue();
		$prop->setValue(null, $stub);
	}

	protected function tearDown(): void {
		(new ReflectionProperty(PluginHost::class, 'instance'))->setValue(null, $this->saved_instance);
		$_SESSION = [];
	}

	private function iframe(string $src): DOMElement {
		$doc = new DOMDocument();
		$iframe = $doc->createElement('iframe');
		$iframe->setAttribute('src', $src);

		return $iframe;
	}

	public function test_iframe_whitelisted_accepts_http_and_https(): void {
		foreach (['https://www.youtube.com/embed/x', 'http://www.youtube.com/embed/x', '//www.youtube.com/embed/x'] as $src)
			$this->assertTrue(Sanitizer::iframe_whitelisted($this->iframe($src)), $src);

		$this->assertFalse(Sanitizer::iframe_whitelisted($this->iframe('https://example.com/embed/x')));
	}

	public function test_iframe_whitelisted_rejects_other_schemes_with_whitelisted_host(): void {
		foreach (["javascript://www.youtube.com/%0Aalert(1)", "JaVaScRiPt://www.youtube.com/\nalert(1)", 'data://www.youtube.com/x'] as $src)
			$this->assertFalse(Sanitizer::iframe_whitelisted($this->iframe($src)), $src);
	}

	public function test_iframe_whitelisted_rejects_userinfo(): void {
		// parse_url() sees host www.youtube.com, browsers load evil.example
		foreach (['https://evil.example\@www.youtube.com/embed/x', 'https://user:pass@www.youtube.com/embed/x'] as $src)
			$this->assertFalse(Sanitizer::iframe_whitelisted($this->iframe($src)), $src);
	}

	public function test_sanitize_keeps_restrictive_sandbox_for_javascript_iframe(): void {
		$_SESSION['hasSandbox'] = true;

		$result = Sanitizer::sanitize('<iframe src="javascript://www.youtube.com/%0Aalert(1)"></iframe>');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('sandbox="allow-scripts"', $result);
		$this->assertStringNotContainsString('allow-same-origin', $result);

		$result = Sanitizer::sanitize('<iframe src="https://www.youtube.com/embed/x"></iframe>');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('allow-same-origin', $result);
	}
}
