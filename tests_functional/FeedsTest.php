<?php
use PHPUnit\Framework\TestCase;

final class FeedsTest extends TestCase {

    protected function setUp(): void {
        $_SESSION['uid'] = 1;
    }

    protected function tearDown(): void {
        unset($_SESSION['uid']);
    }

    public function test_titles_of_feeds_found_on_a_page_have_no_tags(): void {
        $feeds = (new ReflectionMethod(Feeds::class, '_get_feeds_from_html'))->invoke(null, 'https://example.com/',
            '<html><head><link rel="alternate" type="application/rss+xml" title="&lt;img src=x onerror=y&gt;News" href="/feed"></head></html>');

        $this->assertSame(['https://example.com/feed' => 'News'], $feeds);
    }

    /**
     * Test _get_title for all special feed IDs that return hardcoded strings.
     * These do not require a database connection.
     */
    public function test_get_title_special_feeds(): void {
        $this->assertEquals(
            __("Starred articles"),
            Feeds::_get_title(Feeds::FEED_STARRED, $_SESSION['uid'])
        );
        $this->assertEquals(
            __("Published articles"),
            Feeds::_get_title(Feeds::FEED_PUBLISHED, $_SESSION['uid'])
        );
        $this->assertEquals(
            __("Fresh articles"),
            Feeds::_get_title(Feeds::FEED_FRESH, $_SESSION['uid'])
        );
        $this->assertEquals(
            __("All articles"),
            Feeds::_get_title(Feeds::FEED_ALL, $_SESSION['uid'])
        );
        $this->assertEquals(
            __("Archived articles"),
            Feeds::_get_title(Feeds::FEED_ARCHIVED, $_SESSION['uid'])
        );
        $this->assertEquals(
            __("Recently read"),
            Feeds::_get_title(Feeds::FEED_RECENTLY_READ, $_SESSION['uid'])
        );
    }

    /**
     * Test _get_title for the error feed ID.
     * FEED_ERROR (-7) is < 0 and >= LABEL_BASE_INDEX, so it falls through
     * to the final else branch which returns the id as a string.
     */
    public function test_get_title_error_feed(): void {
        $this->assertEquals(
            "-7",
            Feeds::_get_title(Feeds::FEED_ERROR, $_SESSION['uid'])
        );
    }

    /**
     * Test _get_title with a non-numeric string id falls through to the
     * final else branch.
     */
    public function test_get_title_non_numeric_id(): void {
        $this->assertEquals(
            "some-string-id",
            Feeds::_get_title("some-string-id", $_SESSION['uid'])
        );
    }

    public function test_decrypt_feed_pass(): void {
        Config::set(Config::ENCRYPTION_KEY, bin2hex(Crypt::generate_key()));

        try {
            $this->assertSame('secret', Feeds::decrypt_feed_pass(base64_encode(serialize(Crypt::encrypt_string('secret')))));
            $this->assertSame('plain', Feeds::decrypt_feed_pass('plain'));

            // serialized data which isn't an encrypted object is a plaintext password
            foreach (['b:1;', serialize(new ArrayObject([]))] as $data)
                $this->assertSame(base64_encode($data), Feeds::decrypt_feed_pass(base64_encode($data)));

            // encrypted objects made up by the user
            foreach (['unsupported', 'xchacha20poly1305_ietf'] as $algo)
                foreach (['short', str_repeat('n', 24)] as $nonce)
                    $this->assertSame('', Feeds::decrypt_feed_pass(base64_encode(serialize(['algo' => $algo, 'nonce' => $nonce, 'payload' => str_repeat('p', 40)]))));
        } finally {
            Config::set(Config::ENCRYPTION_KEY, '');
        }
    }
}
