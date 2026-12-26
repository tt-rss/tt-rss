<?php
/** @group integration */
final class PrefFeedsIntegrationTest extends DbTestCase {

    private string $testCacheBase;

    protected function setUp(): void {
        parent::setUp();

        $this->testCacheBase = sys_get_temp_dir() . '/ttrss-pref-feeds-' . getmypid() . '-' . uniqid();
        mkdir($this->testCacheBase, 0755, true);

        Config::set(Config::CACHE_DIR, $this->testCacheBase);

        $ref = new ReflectionClass(DiskCache::class);
        $ref->getProperty('instances')->setValue(null, []);
    }

    protected function tearDown(): void {
        $this->removeDir($this->testCacheBase);

        $ref = new ReflectionClass(DiskCache::class);
        $ref->getProperty('instances')->setValue(null, []);

        parent::tearDown();
    }

    public function test_remove_feed_only_removes_icon_for_feed_owner(): void {
        $feed_id = 1;
        $cache = DiskCache::instance('feed-icons');
        $cache->put((string)$feed_id, 'custom icon');

        Pref_Feeds::remove_feed($feed_id, 2);

        $this->assertTrue($cache->exists((string)$feed_id));
        $this->assertNotFalse(ORM::for_table('ttrss_feeds')
            ->where('owner_uid', 1)
            ->find_one($feed_id));

        Pref_Feeds::remove_feed($feed_id, 1);

        $this->assertFalse($cache->exists((string)$feed_id));
        $this->assertFalse(ORM::for_table('ttrss_feeds')->find_one($feed_id));
    }

    private function removeDir(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), ['.', '..']);

        foreach ($files as $file) {
            $path = $dir . '/' . $file;

            if (is_dir($path)) {
                $this->removeDir($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}
