<?php

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

#[Group('mocked')]
final class SanitizerUnitTest extends TestCase {

	protected function setUp(): void {
		// Initialize session variables that Sanitizer may check
		$_SESSION ??= [];
	}

	protected function tearDown(): void {
		// Clean up session after each test
		$_SESSION = [];
	}

	public function test_sanitize_basic_html(): void {
		$input = '<p>This is a <strong>test</strong> paragraph.</p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<p>This is a <strong>test</strong> paragraph.</p>', $result);
	}

	public function test_sanitize_removes_script_tags(): void {
		$input = '<p>Safe content</p><script>alert("xss")</script>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<script>', $result);
		$this->assertStringNotContainsString('alert', $result);
		$this->assertStringContainsString('Safe content', $result);
	}

	public function test_sanitize_removes_onclick_attributes(): void {
		$input = '<a href="#" onclick="alert(\'xss\')">Click me</a>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('onclick', $result);
		$this->assertStringContainsString('Click me', $result);
	}

	public function test_sanitize_removes_javascript_href(): void {
		$input = '<a href="javascript:alert(\'xss\')">Click me</a>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('javascript:', $result);
	}

	public function test_sanitize_removes_data_attributes(): void {
		$input = '<div data-custom="value">Content</div>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('data-custom', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_removes_style_attribute(): void {
		$input = '<p style="color: red;">Styled text</p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('style=', $result);
		$this->assertStringContainsString('Styled text', $result);
	}

	public function test_sanitize_removes_id_attribute(): void {
		$input = '<div id="myid">Content</div>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('id=', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_removes_class_attribute(): void {
		$input = '<div class="myclass">Content</div>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('class="myclass"', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_removes_srcdoc_attribute(): void {
		$input = '<iframe src="url" srcdoc="&lt;script&gt;parent.eval(&quot;alert(' . "'" . 'XSS | ' . "'" . '+document.cookie)&quot;)&lt;/script&gt;"></iframe>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('srcdoc', $result);
}

	public function test_sanitize_drops_attributes_that_request_an_address(): void {
		$result = (string) Sanitizer::sanitize('<table background="http://localhost/a"><tr><td background="http://localhost/b">x</td></tr></table>' .
			'<a href="https://example.com/" ping="http://localhost/c">y</a><img src="https://example.com/z.png" attributionsrc="http://localhost/d">');

		$this->assertStringNotContainsString('localhost', $result);
	}

	public function test_sanitize_adds_noopener_noreferrer_to_links(): void {
		$input = '<a href="https://example.com">Link</a>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('rel="noopener noreferrer"', $result);
	}

	public function test_sanitize_adds_target_blank_to_links(): void {
		$input = '<a href="https://example.com">Link</a>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('target="_blank"', $result);
	}

	public function test_sanitize_adds_referrerpolicy_to_images(): void {
		$input = '<img src="https://example.com/image.jpg" alt="Test">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('referrerpolicy="no-referrer"', $result);
	}

	public function test_sanitize_adds_lazy_loading_to_images(): void {
		$input = '<img src="https://example.com/image.jpg" alt="Test">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('loading="lazy"', $result);
	}

	public function test_sanitize_removes_auto_from_image_sizes(): void {
		$input = '<img src="https://example.com/a.jpg" srcset="https://example.com/a.jpg 500w, https://example.com/a-300x300.jpg 300w" sizes="auto, (max-width: 500px) 100vw, 500px">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('sizes="(max-width: 500px) 100vw, 500px"', $result);
	}

	public function test_sanitize_removes_image_sizes_when_only_auto(): void {
		$input = '<img src="https://example.com/a.jpg" srcset="https://example.com/a.jpg 500w" sizes=" AUTO ">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('sizes=', $result);
	}

	public function test_sanitize_keeps_image_sizes_without_auto(): void {
		$input = '<img src="https://example.com/a.jpg" srcset="https://example.com/a.jpg 500w" sizes="(max-width: 500px) 100vw, 500px">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('sizes="(max-width: 500px) 100vw, 500px"', $result);
	}

	public function test_sanitize_removes_auto_from_source_sizes(): void {
		$input = '<picture><source srcset="https://example.com/a.webp 500w" sizes="auto, 500px"><img src="https://example.com/a.jpg"></picture>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('sizes="500px"', $result);
	}

	public function test_sanitize_rewrites_relative_urls(): void {
		$input = '<a href="/page.html">Link</a>';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('https://example.com/page.html', $result);
	}

	public function test_sanitize_links_to_parts_of_the_article(): void {
		$html = '<a href="#fn:1">1</a> <a href="about.html">About</a>';
		$site_url = 'https://example.com/blog/';

		$result = Sanitizer::sanitize($html, false, null, $site_url, null, null, 'https://example.com/blog/2024/post.html');
		$this->assertStringContainsString('href="https://example.com/blog/2024/post.html#fn:1"', $result);
		$this->assertStringContainsString('href="https://example.com/blog/about.html"', $result);

		// without the URL of the article
		$result = Sanitizer::sanitize($html, false, null, $site_url);
		$this->assertStringContainsString('href="https://example.com/blog/#fn:1"', $result);
	}

	public function test_sanitize_rewrites_relative_image_src(): void {
		$input = '<img src="/image.jpg" alt="Test">';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('https://example.com/image.jpg', $result);
	}

	public function test_sanitize_rewrites_relative_media_and_frame_src(): void {
		$_SESSION['hasSandbox'] = true;

		$input = '<video src="/clip.mp4"><track src="clip.vtt"></video><audio src="./clip.mp3"></audio><iframe src="player.html?id=1"></iframe>';
		$result = Sanitizer::sanitize($input, false, null, 'https://example.com/blog/');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video src="https://example.com/clip.mp4"', $result);
		$this->assertStringContainsString('<track src="https://example.com/blog/clip.vtt"', $result);
		$this->assertStringContainsString('<audio src="https://example.com/blog/clip.mp3"', $result);
		$this->assertStringContainsString('<iframe src="https://example.com/blog/player.html?id=1"', $result);
	}

	public function test_sanitize_keeps_absolute_media_and_frame_src(): void {
		$_SESSION['hasSandbox'] = true;

		foreach (['http://192.168.1.50:8096/clip.mp4', "\fhttp://192.168.1.50/clip.mp4", '//cdn.example.org/clip.mp4', 'data:video/mp4;base64,AAAA', 'about:blank', ''] as $src) {
			foreach (['video', 'audio', 'iframe'] as $tag) {
				$result = Sanitizer::sanitize("<$tag src=\"$src\"></$tag>", false, null, 'https://example.com/blog/');

				$this->assertNotFalse($result);
				$this->assertStringContainsString("<$tag src=\"$src\"", $result);
			}
		}
	}

	public function test_sanitize_empty_string(): void {
		$result = Sanitizer::sanitize('');
		$this->assertSame('', $result);
	}

	public function test_sanitize_whitespace_only(): void {
		$result = Sanitizer::sanitize('   ');
		$this->assertSame('', $result);
	}

	public function test_sanitize_allows_safe_html_elements(): void {
		$safe_elements = [
			'<p>Paragraph</p>',
			'<strong>Bold</strong>',
			'<em>Italic</em>',
			'<ul><li>List item</li></ul>',
			'<h1>Heading</h1>',
			'<blockquote>Quote</blockquote>',
			'<code>Code</code>',
			'<pre>Preformatted</pre>',
		];

		foreach ($safe_elements as $element) {
			$result = Sanitizer::sanitize($element);
			$this->assertNotFalse($result);
			$this->assertNotEmpty($result);
		}
	}

	public function test_sanitize_table_elements(): void {
		$input = '<table><thead><tr><th>Header</th></tr></thead><tbody><tr><td>Data</td></tr></tbody></table>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<table>', $result);
		$this->assertStringContainsString('<thead>', $result);
		$this->assertStringContainsString('<tbody>', $result);
		$this->assertStringContainsString('<tr>', $result);
		$this->assertStringContainsString('<th>Header</th>', $result);
		$this->assertStringContainsString('<td>Data</td>', $result);
	}

	public function test_sanitize_removes_embed_tag(): void {
		$input = '<p>Safe</p><embed src="file.swf">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<embed', $result);
		$this->assertStringContainsString('Safe', $result);
	}

	public function test_sanitize_removes_object_tag(): void {
		$input = '<p>Safe</p><object data="file.pdf"></object>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<object', $result);
		$this->assertStringContainsString('Safe', $result);
	}

	public function test_sanitize_wraps_iframes_in_div(): void {
		$input = '<iframe src="https://example.com"></iframe>';
		$_SESSION['hasSandbox'] = true;
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<div class="embed-responsive">', $result);
		$this->assertStringContainsString('<iframe', $result);
	}

	public function test_sanitize_iframe_without_sandbox_session(): void {
		$input = '<iframe src="https://example.com"></iframe>';
		unset($_SESSION['hasSandbox']);
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		// Without hasSandbox, iframe should be removed
		$this->assertStringNotContainsString('<iframe', $result);
	}

	public function test_sanitize_video_element(): void {
		$input = '<video poster="/poster.jpg"><source src="/video.mp4"></video>';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringContainsString('https://example.com/poster.jpg', $result);
		$this->assertStringContainsString('<source', $result);
	}

	public function test_sanitize_audio_element(): void {
		$input = '<audio><source src="/audio.mp3"></audio>';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<audio', $result);
		$this->assertStringContainsString('<source', $result);
	}

	public function test_sanitize_html5_semantic_elements(): void {
		$input = '<article><header><h1>Title</h1></header><section><p>Content</p></section><footer>Footer</footer></article>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<article>', $result);
		$this->assertStringContainsString('<header>', $result);
		$this->assertStringContainsString('<section>', $result);
		$this->assertStringContainsString('<footer>', $result);
	}

	public function test_sanitize_preserves_nested_structure(): void {
		$input = '<div><p>Level 1<span>Level 2<strong>Level 3</strong></span></p></div>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('Level 1', $result);
		$this->assertStringContainsString('Level 2', $result);
		$this->assertStringContainsString('Level 3', $result);
	}

	public function test_highlight_words_str_single_word(): void {
		$str = 'This is a test string';
		$words = ['test'];
		$result = Sanitizer::highlight_words_str($str, $words);

		$this->assertStringContainsString('<span class="highlight">test</span>', $result);
		$this->assertStringContainsString('This is a', $result);
	}

	public function test_highlight_words_str_multiple_words(): void {
		$str = 'This is a test string';
		$words = ['test', 'string'];
		$result = Sanitizer::highlight_words_str($str, $words);

		$this->assertStringContainsString('<span class="highlight">test</span>', $result);
		$this->assertStringContainsString('<span class="highlight">string</span>', $result);
	}

	public function test_highlight_words_str_case_insensitive(): void {
		$str = 'This is a TEST string';
		$words = ['test'];
		$result = Sanitizer::highlight_words_str($str, $words);

		$this->assertStringContainsString('<span class="highlight">TEST</span>', $result);
	}

	public function test_highlight_words_str_empty_words(): void {
		$str = 'This is a test string';
		$words = [];
		$result = Sanitizer::highlight_words_str($str, $words);

		$this->assertSame($str, $result);
	}

	public function test_highlight_words_str_word_not_found(): void {
		$str = 'This is a test string';
		$words = ['notfound'];
		$result = Sanitizer::highlight_words_str($str, $words);

		// Even when no words match, the string is wrapped in a span tag
		$this->assertStringContainsString($str, $result);
		$this->assertStringNotContainsString('highlight', $result);
	}

	public function test_highlight_words_str_multibyte_characters(): void {
		$str = 'This is a tëst string';
		$words = ['tëst'];
		$result = Sanitizer::highlight_words_str($str, $words);

		$expected = (LIBXML_VERSION >= 21200) ? 'tëst' : 't&euml;st';

		$this->assertStringContainsString('class="highlight"', $result);
		$this->assertStringContainsString($expected, $result);
	}

	public function test_highlight_words_str_multiple_occurrences(): void {
		$str = 'test and test again';
		$words = ['test'];
		$result = Sanitizer::highlight_words_str($str, $words);

		$this->assertSame(2, substr_count($result, '<span class="highlight">test</span>'));
	}

	public function test_sanitize_with_highlight_words(): void {
		$input = '<p>This is a test paragraph.</p>';
		$highlight_words = ['test'];
		$result = Sanitizer::sanitize($input, false, null, null, $highlight_words);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<span class="highlight">test</span>', $result);
	}

	public function test_sanitize_removes_form_elements(): void {
		$input = '<form><input type="text" name="test"><button>Submit</button></form>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<form', $result);
		$this->assertStringNotContainsString('<input', $result);
		$this->assertStringNotContainsString('<button', $result);
	}

	public function test_sanitize_removes_meta_tags(): void {
		$input = '<p>Content</p><meta http-equiv="refresh" content="0;url=https://evil.com">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<meta', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_removes_link_tags(): void {
		$input = '<p>Content</p><link rel="stylesheet" href="evil.css">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<link', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_removes_base_tag(): void {
		$input = '<p>Content</p><base href="https://evil.com">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<base', $result);
		$this->assertStringContainsString('Content', $result);
	}

	public function test_sanitize_complex_xss_attempt(): void {
		$input = '<img src=x onerror="alert(\'XSS\')" onload="alert(\'XSS2\')">';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('onerror', $result);
		$this->assertStringNotContainsString('onload', $result);
		$this->assertStringNotContainsString('alert', $result);
	}

	public function test_sanitize_svg_with_script(): void {
		$input = '<svg><script>alert("xss")</script></svg>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		// SVG is not in allowed elements, so it should be removed
		$this->assertStringNotContainsString('<svg', $result);
		$this->assertStringNotContainsString('alert', $result);
	}

	public function test_sanitize_preserves_entities(): void {
		$input = '<p>&lt;script&gt;alert(&quot;test&quot;)&lt;/script&gt;</p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('&lt;', $result);
		$this->assertStringContainsString('&gt;', $result);
		// &quot; gets converted to regular quotes by DOMDocument
		$this->assertStringContainsString('alert', $result);
	}

	public function test_sanitize_unicode_characters(): void {
		$input = '<p>Hello 世界 🌍</p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		// Unicode characters are converted to HTML entities by DOMDocument
		$this->assertStringContainsString('Hello', $result);
		// Check that the content is preserved (either as unicode or entities)
		$this->assertMatchesRegularExpression('/世界|&#\d+;/', $result);
	}

	public function test_sanitize_long_content(): void {
		$input = '<p>' . str_repeat('Lorem ipsum dolor sit amet. ', 1000) . '</p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertGreaterThan(1000, strlen($result));
	}

	public function test_sanitize_deeply_nested_structure(): void {
		$input = '<div><div><div><div><div><p>Deep content</p></div></div></div></div></div>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('Deep content', $result);
	}

	public function test_sanitize_malformed_html(): void {
		$input = '<p>Unclosed paragraph<div>Mixed tags</p></div>';
		$result = Sanitizer::sanitize($input);

		// Should not return false, even with malformed HTML
		$this->assertNotFalse($result);
		$this->assertStringContainsString('Unclosed paragraph', $result);
		$this->assertStringContainsString('Mixed tags', $result);
	}

	public function test_sanitize_picture_element_with_srcset(): void {
		$input = '<picture><source srcset="/image-large.jpg 1000w, /image-small.jpg 500w"><img src="/image.jpg"></picture>';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<picture>', $result);
		$this->assertStringContainsString('https://example.com/image-large.jpg', $result);
		$this->assertStringContainsString('https://example.com/image-small.jpg', $result);
	}

	public function test_sanitize_with_protocol_relative_url(): void {
		$input = '<a href="//example.com/page">Link</a>';
		$site_url = 'https://example.com';
		$result = Sanitizer::sanitize($input, false, null, $site_url);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('href=', $result);
	}

	public function test_sanitize_abbreviation_and_acronym(): void {
		$input = '<p><abbr title="Hypertext Markup Language">HTML</abbr> and <acronym title="Cascading Style Sheets">CSS</acronym></p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<abbr', $result);
		$this->assertStringContainsString('<acronym', $result);
		// title attribute should be preserved (not in disallowed_attributes)
		$this->assertStringContainsString('title=', $result);
	}

	public function test_sanitize_details_and_summary(): void {
		$input = '<details><summary>Click to expand</summary><p>Hidden content</p></details>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<details>', $result);
		$this->assertStringContainsString('<summary>', $result);
		$this->assertStringContainsString('Click to expand', $result);
		$this->assertStringContainsString('Hidden content', $result);
	}

	public function test_sanitize_kbd_and_samp(): void {
		$input = '<p>Press <kbd>Ctrl+C</kbd> to see <samp>output</samp></p>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<kbd>', $result);
		$this->assertStringContainsString('<samp>', $result);
	}

	public function test_sanitize_ruby_annotation(): void {
		$input = '<ruby>漢<rp>(</rp><rt>kan</rt><rp>)</rp></ruby>';
		$result = Sanitizer::sanitize($input);

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<ruby>', $result);
		$this->assertStringContainsString('<rt>', $result);
		$this->assertStringContainsString('<rp>', $result);
	}

	public function test_sanitize_blocks_localhost_in_img_src(): void {
		$input = '<p>Test <img src="http://127.0.0.1:8080/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<img', $result);
		$this->assertStringContainsString('&lt;img', $result);
		$this->assertStringContainsString('127.0.0.1:8080', $result);
	}

	public function test_sanitize_allows_non_standard_port_on_external_host_in_img_src(): void {
		$input = '<p>Test <img src="http://example.org:8080/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('http://example.org:8080/image.jpg', $result);
	}

	public function test_sanitize_allows_private_ip_on_standard_http_port(): void {
		$input = '<p>Test <img src="http://192.168.1.100/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('http://192.168.1.100/image.jpg', $result);
	}

	public function test_sanitize_allows_private_ip_on_standard_https_port(): void {
		$input = '<p>Test <img src="https://10.0.0.5/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('https://10.0.0.5/image.jpg', $result);
	}

	public function test_sanitize_blocks_private_ip_on_non_standard_port(): void {
		$input = '<p>Test <img src="http://192.168.1.1:8080/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<img', $result);
		$this->assertStringContainsString('&lt;img', $result);
		$this->assertStringContainsString('http://192.168.1.1:8080/image.jpg', $result);
	}

	public function test_sanitize_blocks_link_local_on_standard_port(): void {
		$input = '<p>Test <img src="http://169.254.169.254/latest/meta-data/" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringNotContainsString('<img', $result);
		$this->assertStringContainsString('&lt;img', $result);
		$this->assertStringContainsString('http://169.254.169.254/latest/meta-data/', $result);
	}

	public function test_sanitize_allows_standard_port_in_img_src(): void {
		$input = '<p>Test <img src="http://example.org/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('http://example.org/image.jpg', $result);
	}

	public function test_sanitize_allows_https_standard_port_in_img_src(): void {
		$input = '<p>Test <img src="https://example.org/image.jpg" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('https://example.org/image.jpg', $result);
	}

	public function test_sanitize_preserves_data_uri_in_img_src(): void {
		$input = '<p>Test <img src="data:image/png;base64,iVBORw0KGgo=" alt="test"> image</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('data:image/png;base64', $result);
	}

	public function test_sanitize_preserves_href_with_non_standard_port(): void {
		$input = '<p>Test <a href="http://example.org:8080/article">link</a> here</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<a', $result);
		$this->assertStringContainsString('http://example.org:8080/article', $result);
		$this->assertStringContainsString('link', $result);
	}

	public function test_sanitize_preserves_href_with_localhost(): void {
		$input = '<p>Test <a href="http://localhost:3000/dev">link</a> here</p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<a', $result);
		$this->assertStringContainsString('http://localhost:3000/dev', $result);
		$this->assertStringContainsString('link', $result);
	}

	public function test_sanitize_allows_non_standard_port_on_external_host_in_video_poster(): void {
		$input = '<video poster="http://example.org:8080/poster.jpg"><source src="video.mp4"></video>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringContainsString('poster="http://example.org:8080/poster.jpg"', $result);
	}

	public function test_sanitize_allows_standard_port_in_video_poster(): void {
		$input = '<video poster="https://example.org/poster.jpg"><source src="video.mp4"></video>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringContainsString('poster="https://example.org/poster.jpg"', $result);
	}

	public function test_sanitize_removes_localhost_poster_attribute(): void {
		$input = '<video poster="http://127.0.0.1:8080/poster.jpg"><source src="video.mp4"></video>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringNotContainsString('poster=', $result);
		$this->assertStringContainsString('<source', $result);
	}

	public function test_sanitize_allows_private_ip_poster_on_standard_port(): void {
		$input = '<video poster="http://192.168.1.50/poster.jpg"><source src="video.mp4"></video>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringContainsString('poster="http://192.168.1.50/poster.jpg"', $result);
	}

	public function test_sanitize_removes_private_ip_poster_on_non_standard_port(): void {
		$input = '<video poster="http://10.0.0.5:8080/poster.jpg"><source src="video.mp4"></video>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<video', $result);
		$this->assertStringNotContainsString('poster=', $result);
		$this->assertStringContainsString('<source', $result);
	}

	public function test_sanitize_blocks_localhost_in_srcset(): void {
		$input = '<img srcset="http://127.0.0.1:8080/img1.jpg 1x, http://127.0.0.1:8080/img2.jpg 2x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringNotContainsString('srcset=', $result);
	}

	public function test_sanitize_filters_invalid_urls_from_srcset(): void {
		$input = '<img srcset="https://example.org/img1.jpg 1x, http://localhost:8080/img2.jpg 2x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('srcset=', $result);
		$this->assertStringContainsString('https://example.org/img1.jpg', $result);
		$this->assertStringNotContainsString('localhost:8080', $result);
	}

	public function test_sanitize_relative_url_with_base_url_port_preserved_in_href(): void {
		$input = '<p><a href="article.html">Read more</a></p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.org:8080/feed/');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<a', $result);
		$this->assertStringContainsString('http://example.org:8080/feed/article.html', $result);
	}

	public function test_sanitize_relative_url_with_base_url_non_standard_port_allowed_in_img(): void {
		$input = '<p><img src="image.jpg" alt="test"></p>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.org:8080/feed/');

		$this->assertNotFalse($result);
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('http://example.org:8080/feed/image.jpg', $result);
	}

	public function test_sanitize_img_with_valid_srcset_but_invalid_src(): void {
		$input = '<img src="http://127.0.0.1:8080/bad.jpg" srcset="https://example.org/img1.jpg 1x, https://example.org/img2.jpg 2x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be preserved because srcset is valid
		$this->assertStringContainsString('<img', $result);
		// Invalid src should be removed
		$this->assertStringNotContainsString('127.0.0.1', $result);
		// Valid srcset should be preserved
		$this->assertStringContainsString('srcset=', $result);
		$this->assertStringContainsString('https://example.org/img1.jpg', $result);
		$this->assertStringContainsString('https://example.org/img2.jpg', $result);
	}

	public function test_sanitize_img_with_only_srcset_no_src(): void {
		$input = '<img srcset="https://example.org/img1.jpg 1x, https://example.org/img2.jpg 2x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be preserved because srcset is valid
		$this->assertStringContainsString('<img', $result);
		// srcset should be preserved
		$this->assertStringContainsString('srcset=', $result);
		$this->assertStringContainsString('https://example.org/img1.jpg', $result);
		$this->assertStringContainsString('https://example.org/img2.jpg', $result);
	}

	public function test_sanitize_img_with_invalid_src_and_invalid_srcset(): void {
		$input = '<img src="http://127.0.0.1:8080/bad.jpg" srcset="http://localhost:8080/img1.jpg 1x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be replaced with escaped text
		$this->assertStringNotContainsString('<img', $result);
		$this->assertStringContainsString('&lt;img', $result);
		$this->assertStringContainsString('127.0.0.1:8080', $result);
	}

	public function test_sanitize_img_with_invalid_src_and_no_srcset(): void {
		$input = '<img src="http://127.0.0.1:8080/bad.jpg" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be replaced with escaped text
		$this->assertStringNotContainsString('<img', $result);
		$this->assertStringContainsString('&lt;img', $result);
		$this->assertStringContainsString('127.0.0.1:8080', $result);
	}

	public function test_sanitize_source_with_valid_srcset_but_invalid_src(): void {
		$input = '<picture><source src="http://localhost:8080/bad.jpg" srcset="https://example.org/img1.jpg 1x, https://example.org/img2.jpg 2x"><img src="https://example.org/fallback.jpg"></picture>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Source element should be preserved because srcset is valid
		$this->assertStringContainsString('<source', $result);
		// Invalid src should be removed
		$this->assertStringNotContainsString('localhost:8080', $result);
		// Valid srcset should be preserved
		$this->assertStringContainsString('srcset=', $result);
		$this->assertStringContainsString('https://example.org/img1.jpg', $result);
		$this->assertStringContainsString('https://example.org/img2.jpg', $result);
	}

	public function test_sanitize_source_with_only_srcset_no_src(): void {
		$input = '<picture><source srcset="https://example.org/img1.jpg 1x, https://example.org/img2.jpg 2x"><img src="https://example.org/fallback.jpg"></picture>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Source element should be preserved (valid HTML - source can have srcset without src)
		$this->assertStringContainsString('<source', $result);
		$this->assertStringContainsString('srcset=', $result);
		$this->assertStringContainsString('https://example.org/img1.jpg', $result);
		$this->assertStringContainsString('https://example.org/img2.jpg', $result);
	}

	public function test_sanitize_source_with_invalid_src_and_invalid_srcset(): void {
		$input = '<picture><source src="http://127.0.0.1:8080/bad.jpg" srcset="http://localhost:8080/img1.jpg 1x"><img src="https://example.org/fallback.jpg"></picture>';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Source element should be replaced with escaped text
		$this->assertStringNotContainsString('<source', $result);
		$this->assertStringContainsString('&lt;source', $result);
		$this->assertStringContainsString('127.0.0.1:8080', $result);
	}

	public function test_sanitize_srcset_with_mixed_valid_and_invalid_urls(): void {
		$input = '<img srcset="https://example.org/good1.jpg 1x, http://localhost:8080/bad.jpg 2x, https://example.org/good2.jpg 3x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be preserved because some srcset URLs are valid
		$this->assertStringContainsString('<img', $result);
		$this->assertStringContainsString('srcset=', $result);
		// Valid URLs should be preserved
		$this->assertStringContainsString('https://example.org/good1.jpg', $result);
		$this->assertStringContainsString('https://example.org/good2.jpg', $result);
		// Invalid URL should be removed
		$this->assertStringNotContainsString('localhost:8080', $result);
	}

	public function test_sanitize_img_with_valid_src_and_partially_valid_srcset(): void {
		$input = '<img src="https://example.org/main.jpg" srcset="https://example.org/good.jpg 1x, http://127.0.0.1:8080/bad.jpg 2x" alt="test">';
		$result = Sanitizer::sanitize($input, false, false, 'http://example.com');

		$this->assertNotFalse($result);
		// Element should be preserved
		$this->assertStringContainsString('<img', $result);
		// Valid src should be preserved
		$this->assertStringContainsString('src="https://example.org/main.jpg"', $result);
		// Valid srcset URL should be preserved
		$this->assertStringContainsString('https://example.org/good.jpg', $result);
		// Invalid srcset URL should be removed
		$this->assertStringNotContainsString('127.0.0.1', $result);
	}

	public function test_sanitize_removes_comment_containing_closing_tag_and_handler(): void {
		$result = Sanitizer::sanitize('<p>Hello reader.</p><!--</noscript><img src=x onerror="alert(document.domain)">-->');

		$this->assertStringNotContainsString('<!--', $result);
		$this->assertStringNotContainsString('onerror', $result);
		$this->assertStringContainsString('<p>Hello reader.</p>', $result);
	}

	public function test_sanitize_removes_standalone_comment_nodes(): void {
		$result = Sanitizer::sanitize('<p>Before</p><!-- standalone comment --><p>After</p>');

		$this->assertStringNotContainsString('<!--', $result);
		$this->assertStringNotContainsString('standalone comment', $result);
		$this->assertStringContainsString('<p>Before</p>', $result);
		$this->assertStringContainsString('<p>After</p>', $result);
	}

	public function test_sanitize_removes_dojo_attributes(): void {
		$result = Sanitizer::sanitize('<div dojoType="dijit.form.Button" data-dojo-type="dijit/form/Button" data-dojo-props="a: 1" ' .
			'jsId="x" widgetId="y" dojoAttachEvent="onclick: z" ondojo="1" title="kept">text</div>');

		$this->assertSame('<div title="kept">text</div>', trim((string) $result));
	}

	/** sanitize() rewrites URLs first, so this check has to be tested directly */
	public function test_strip_harmful_tags_removes_javascript_href_with_leading_whitespace(): void {
		foreach ([' ', "\t\n ", "\u{00A0}", "\u{3000}"] as $whitespace) {
			$doc = new DOMDocument();
			$doc->loadHTML('<?xml encoding="UTF-8"><a href="' . $whitespace . 'JavaScript:alert(1)">x</a>', LIBXML_NOERROR);

			$result = (new ReflectionMethod(Sanitizer::class, 'strip_harmful_tags'))->invoke(null, $doc, ['html', 'body', 'a'], []);

			$this->assertFalse($result->getElementsByTagName('a')->item(0)->hasAttribute('href'));
		}
	}

	/** as if a plugin had allowed them */
	public function test_strip_harmful_tags_empties_raw_text_elements(): void {
		$doc = new DOMDocument();
		$doc->loadHTML('<div><noscript><p title="</noscript><img src=x onerror=alert(1)>">x</p></noscript><textarea>y</textarea></div>', LIBXML_NOERROR);
		$allowed = ['html', 'body', 'head', 'div', 'p', 'noscript', 'textarea'];

		$result = (new ReflectionMethod(Sanitizer::class, 'strip_harmful_tags'))->invoke(null, $doc, $allowed, []);

		$this->assertStringContainsString('<div><noscript></noscript><textarea></textarea></div>', $result->saveHTML());
	}

	/** libxml2 before 2.14 parses iframe content as markup and does not escape the attribute, so its </iframe> would end the frame in a browser */
	public function test_sanitize_empties_iframes(): void {
		$_SESSION['hasSandbox'] = true;

		try {
			$result = (string) Sanitizer::sanitize('<iframe src="https://example.com/"><p title="<!--</iframe><img src=x onerror=alert(1)>-->">x</p></iframe>');
			$nested = (string) Sanitizer::sanitize('<iframe src="https://example.com/a"><iframe src="https://example.com/b">x</iframe></iframe>');
		} finally {
			unset($_SESSION['hasSandbox']);
		}

		$this->assertMatchesRegularExpression('%<iframe[^>]*></iframe>%', $result);
		$this->assertStringNotContainsString('onerror', $result);
		$this->assertMatchesRegularExpression('%<iframe[^>]*></iframe>%', $nested);
	}
}
