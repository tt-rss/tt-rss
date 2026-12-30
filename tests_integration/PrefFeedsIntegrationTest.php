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

    private function other_user_id(): int {
        $user = ORM::for_table('ttrss_users')
            ->where('login', 'other-user')
            ->find_one();

        if (!$user) {
            $user = ORM::for_table('ttrss_users')->create();
            $user->login = 'other-user';
            $user->pwd_hash = 'SHA1:invalid';
            $user->access_level = UserHelper::ACCESS_LEVEL_USER;
            $user->save();
        }

        return (int) $user->id;
    }

    private function foreign_category(): int {
        $category = ORM::for_table('ttrss_feed_categories')->create();
        $category->owner_uid = $this->other_user_id();
        $category->title = 'Foreign category';
        $category->save();

        return (int) $category->id;
    }

    public function test_category_references_must_belong_to_feed_owner(): void {
        $foreign_category_id = $this->foreign_category();
        $feed_url = 'https://example.com/foreign-category-feed.xml';

        $result = Feeds::_subscribe($feed_url, $foreign_category_id);

        $this->assertSame([
            'code' => 9,
            'parameters' => ['category_id'],
        ], $result);
        $this->assertFalse(ORM::for_table('ttrss_feeds')
            ->where('feed_url', $feed_url)
            ->find_one());

        $this->assertFalse(Feeds::_add_cat('Invalid child', 1, $foreign_category_id));
        $this->assertFalse(ORM::for_table('ttrss_feed_categories')
            ->where(['owner_uid' => 1, 'title' => 'Invalid child'])
            ->find_one());
    }

    public function test_edit_save_ignores_foreign_category(): void {
        $foreign_category_id = $this->foreign_category();
        $previous_post = $_POST;
        $_POST = [
            'id' => '1',
            'title' => 'Hacker News',
            'cat_id' => (string) $foreign_category_id,
            'feed_url' => 'https://hnrss.org/frontpage',
        ];

        try {
            (new Pref_Feeds([]))->editSave();
        } finally {
            $_POST = $previous_post;
        }

        $feed = ORM::for_table('ttrss_feeds')->find_one(1);
        $this->assertSame(1, (int) $feed->cat_id);
    }

    public function test_batch_edit_save_ignores_foreign_category(): void {
        $foreign_category_id = $this->foreign_category();
        $previous_post = $_POST;
        $_POST = [
            'ids' => '1',
            'cat_id' => (string) $foreign_category_id,
        ];

        try {
            (new Pref_Feeds([]))->batchEditSave();
        } finally {
            $_POST = $previous_post;
        }

        $feed = ORM::for_table('ttrss_feeds')->find_one(1);
        $this->assertSame(1, (int) $feed->cat_id);
    }

    public function test_batch_add_ignores_foreign_category(): void {
        $foreign_category_id = $this->foreign_category();
        $feed_url = 'https://example.com/batch-foreign-category.xml';
        $previous_request = $_REQUEST;
        $_REQUEST = [
            'cat' => (string) $foreign_category_id,
            'feeds' => $feed_url,
            'login' => '',
            'pass' => '',
        ];

        try {
            (new Pref_Feeds([]))->batchAddFeeds();
        } finally {
            $_REQUEST = $previous_request;
        }

        $this->assertFalse(ORM::for_table('ttrss_feeds')
            ->where('feed_url', $feed_url)
            ->find_one());
    }

    public function test_category_order_rejects_foreign_tree_nodes(): void {
        $foreign_category_id = $this->foreign_category();
        $own_category = ORM::for_table('ttrss_feed_categories')->create();
        $own_category->owner_uid = 1;
        $own_category->title = 'Own child';
        $own_category->save();
        $previous_post = $_POST;

        $_POST = [
            'payload' => json_encode([
                'items' => [
                    [
                        'id' => 'root',
                        'items' => [
                            [
                                'id' => 'CAT:' . $foreign_category_id,
                                '_reference' => 'CAT:' . $foreign_category_id,
                            ],
                        ],
                    ],
                    [
                        'id' => 'CAT:' . $foreign_category_id,
                        'items' => [
                            ['id' => 'FEED:1', '_reference' => 'FEED:1'],
                            ['id' => 'CAT:' . $own_category->id, '_reference' => 'CAT:' . $own_category->id],
                        ],
                    ],
                    [
                        'id' => 'CAT:' . $own_category->id,
                        'items' => [],
                    ],
                ],
            ]),
        ];

        try {
            (new Pref_Feeds([]))->savefeedorder();
        } finally {
            $_POST = $previous_post;
        }

        $feed = ORM::for_table('ttrss_feeds')->find_one(1);
        $own_category = ORM::for_table('ttrss_feed_categories')->find_one($own_category->id);

        $this->assertSame(1, (int) $feed->cat_id);
        $this->assertNull($own_category->parent_cat);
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
