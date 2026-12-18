<?php
use PHPUnit\Framework\TestCase;

final class OpmlTest extends TestCase {

	public function test_format_feed_outline_includes_matching_text_and_title_attributes(): void {
		$raw_title = 'News & "Views" <daily>';
		$title = htmlspecialchars($raw_title);

		$outline = OPML::format_feed_outline($title, 'https://example.com/feed.xml', '', '');

		$this->assertStringContainsString('type="rss"', $outline);
		$this->assertStringContainsString('text="News &amp; &quot;Views&quot; &lt;daily&gt;"', $outline);
		$this->assertStringContainsString('title="News &amp; &quot;Views&quot; &lt;daily&gt;"', $outline);
		$this->assertStringContainsString('xmlUrl="https://example.com/feed.xml"', $outline);

		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML("<opml><body>$outline</body></opml>"));

		$node = $doc->getElementsByTagName('outline')->item(0);
		$this->assertInstanceOf(DOMElement::class, $node);
		$this->assertSame('rss', $node->getAttribute('type'));
		$this->assertSame($raw_title, $node->getAttribute('text'));
		$this->assertSame($raw_title, $node->getAttribute('title'));
		$this->assertSame('https://example.com/feed.xml', $node->getAttribute('xmlUrl'));
	}

	public function test_format_feed_outline_preserves_existing_attributes(): void {
		$outline = OPML::format_feed_outline(
			'Feed Title',
			'https://example.com/feed.xml',
			'ttrssSortOrder="3" ttrssPurgeInterval="2" ttrssUpdateInterval="1"',
			'htmlUrl="https://example.com/"'
		);

		$this->assertSame(
			"<outline type=\"rss\" text=\"Feed Title\" title=\"Feed Title\" xmlUrl=\"https://example.com/feed.xml\" ttrssSortOrder=\"3\" ttrssPurgeInterval=\"2\" ttrssUpdateInterval=\"1\" htmlUrl=\"https://example.com/\"/>\n",
			$outline
		);
	}

	public function test_format_category_outline_includes_matching_text_and_title_attributes(): void {
		$raw_title = 'Tech & "News"';
		$cat_title = htmlspecialchars($raw_title);

		$outline = OPML::format_category_outline($cat_title, 'ttrssSortOrder="2"');

		$this->assertSame(
			"<outline text=\"Tech &amp; &quot;News&quot;\" title=\"Tech &amp; &quot;News&quot;\" ttrssSortOrder=\"2\">\n",
			$outline
		);

		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML("<opml><body>$outline<outline type=\"rss\" text=\"Feed\" title=\"Feed\" xmlUrl=\"https://example.com/feed.xml\"/></outline></body></opml>"));

		$node = $doc->getElementsByTagName('outline')->item(0);
		$this->assertInstanceOf(DOMElement::class, $node);
		$this->assertSame($raw_title, $node->getAttribute('text'));
		$this->assertSame($raw_title, $node->getAttribute('title'));
		$this->assertSame('2', $node->getAttribute('ttrssSortOrder'));
	}

	public function test_cleanup_empty_categories_keeps_titled_feed_outlines(): void {
		$xml = <<<'XML'
<?xml version="1.0" encoding="utf-8"?>
<opml version="1.0">
	<body>
		<outline text="Category &amp; News" title="Category &amp; News" ttrssSortOrder="1">
			<outline type="rss" text="Feed One" title="Feed One" xmlUrl="https://example.com/one.xml"/>
			<outline text="Empty Subcategory" title="Empty Subcategory"/>
		</outline>
		<outline text="Empty Category" title="Empty Category"/>
		<outline type="rss" text="Root Feed" title="Root Feed" xmlUrl="https://example.com/root.xml"/>
		<outline text="tt-rss-prefs" schema-version="1">
			<outline pref-name="x" value="y"/>
		</outline>
	</body>
</opml>
XML;

		$doc = new DOMDocument();
		$this->assertTrue($doc->loadXML($xml));

		OPML::cleanup_empty_categories($doc);

		$xpath = new DOMXPath($doc);
		$this->assertSame(0, $xpath->query('//outline[@text="Empty Category"]')->length);
		$this->assertSame(0, $xpath->query('//outline[@text="Empty Subcategory"]')->length);
		$this->assertSame(1, $xpath->query('//outline[@text="Category & News"]')->length);
		$this->assertSame(1, $xpath->query('//outline[@text="Feed One"]')->length);
		$this->assertSame(1, $xpath->query('//outline[@text="Root Feed"]')->length);
		$this->assertSame(1, $xpath->query('//outline[@text="tt-rss-prefs"]')->length);
	}
}
