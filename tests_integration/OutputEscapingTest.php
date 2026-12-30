<?php
/**
 * Values from feeds, web pages and imported files that end up in HTML.
 *
 * @group integration
 */
final class OutputEscapingTest extends HandlerTestCase {

    private function row(string $sql): array {
        return Db::pdo()->query($sql)->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    private function import_opml(string $body): void {
        $file = tempnam(sys_get_temp_dir(), 'opml');
        file_put_contents($file, "<?xml version=\"1.0\"?><opml version=\"1.0\"><body>$body</body></opml>");

        ob_start();
        try {
            (new OPML($_REQUEST))->opml_import(1, $file);
        } finally {
            ob_end_clean();
            unlink($file);
        }
    }

    public function test_digest_escapes_feed_values(): void {
        $sth = Db::pdo()->prepare("UPDATE ttrss_entries SET title = ?, link = ?, content = ?, date_updated = NOW() WHERE id = 1");
        $sth->execute(['A &amp; B < C', 'mailto:a"x="y', '&lt;b&gt;bold']);
        Db::pdo()->query("UPDATE ttrss_user_entries SET unread = true, score = 0 WHERE ref_id = 1");
        Db::pdo()->query("UPDATE ttrss_feeds SET include_in_digest = true, title = '<b>Feed</b>'");

        [$html, $count, , $text] = Digest::prepare_headlines_digest(1);

        $this->assertGreaterThan(0, $count);
        $this->assertStringContainsString('<a href="mailto:a&quot;x=&quot;y">A &amp; B &lt; C</a>', $html);
        $this->assertStringContainsString('&lt;b&gt;Feed&lt;/b&gt;', $html);
        $this->assertStringContainsString('<div>&lt;b&gt;bold</div>', $html);
        $this->assertStringContainsString('mailto:a"x="y', $text);
    }

    public function test_digest_does_not_expose_foreign_category_title(): void {
        $other_user = ORM::for_table('ttrss_users')->create();
        $other_user->login = 'digest-other-user';
        $other_user->pwd_hash = 'SHA1:invalid';
        $other_user->access_level = UserHelper::ACCESS_LEVEL_USER;
        $other_user->save();

        $category = ORM::for_table('ttrss_feed_categories')->create();
        $category->owner_uid = $other_user->id;
        $category->title = 'Private foreign category';
        $category->save();

        $feed = ORM::for_table('ttrss_feeds')->find_one(1);
        $feed->cat_id = $category->id;
        $feed->include_in_digest = true;
        $feed->save();

        Db::pdo()->exec('UPDATE ttrss_entries SET date_updated = NOW() WHERE id = 1');
        Db::pdo()->exec('UPDATE ttrss_user_entries SET unread = true, score = 0 WHERE ref_id = 1');
        Prefs::set(Prefs::ENABLE_FEED_CATS, true, 1, null);

        [$html, $count, , $text] = Digest::prepare_headlines_digest(1);

        $this->assertGreaterThan(0, $count);
        $this->assertStringNotContainsString('Private foreign category', $html);
        $this->assertStringNotContainsString('Private foreign category', $text);
        $this->assertStringContainsString(__('Uncategorized'), $html);
    }

    public function test_opml_import_cleans_titles_and_captions(): void {
        $this->import_opml('
            <outline text="&lt;b&gt;Cat&lt;/b&gt;"><outline text="&lt;b&gt;Feed&lt;/b&gt; A &amp;amp; B" xmlUrl="https://opml.example/feed"/></outline>
            <outline text="tt-rss-labels"><outline label-name="&lt;b&gt;Lab&lt;/b&gt;" label-fg-color="#ff0000" label-bg-color="#00ff00"/></outline>');

        $this->assertSame(['title' => 'Feed A &amp; B'], $this->row("SELECT title FROM ttrss_feeds WHERE feed_url = 'https://opml.example/feed'"));
        $this->assertNotEmpty($this->row("SELECT id FROM ttrss_feed_categories WHERE title = 'Cat'"));
        $this->assertSame(['fg_color' => '#ff0000', 'bg_color' => '#00ff00'], $this->row("SELECT fg_color, bg_color FROM ttrss_labels2 WHERE caption = 'Lab'"));
    }

    public function test_opml_import_skips_category_with_nothing_but_markup_in_title(): void {
        $this->import_opml('<outline text="Parent"><outline text="&lt;br&gt;"><outline text="Feed" xmlUrl="https://opml.example/feed"/></outline></outline>');

        $this->assertSame([], $this->row("SELECT id FROM ttrss_feed_categories WHERE title = ''"));
        $this->assertSame(['title' => 'Parent'], $this->row("SELECT c.title FROM ttrss_feeds f JOIN ttrss_feed_categories c ON c.id = f.cat_id
            WHERE feed_url = 'https://opml.example/feed'"));
    }

    public function test_opml_import_binds_filter_rules_to_cleaned_titles(): void {
        $filter = json_encode(['match_any_rule' => false, 'enabled' => true, 'inverse' => false, 'title' => 'opml filter', 'actions' => [],
            'rules' => [['match' => [['<b>Feed</b>', false, false]], 'reg_exp' => 'x', 'filter_type' => 1, 'inverse' => false]]]);

        $this->import_opml("<outline text=\"&lt;b&gt;Feed&lt;/b&gt;\" xmlUrl=\"https://opml.example/feed\"/>
            <outline text=\"tt-rss-filters\"><outline filter-type=\"2\"><![CDATA[$filter]]></outline></outline>");

        $feed = $this->row("SELECT id FROM ttrss_feeds WHERE feed_url = 'https://opml.example/feed'");
        $rule = $this->row("SELECT match_on FROM ttrss_filters2_rules r JOIN ttrss_filters2 f ON f.id = r.filter_id WHERE f.title = 'opml filter'");
        Db::pdo()->query("DELETE FROM ttrss_filters2 WHERE title = 'opml filter'");

        $this->assertEquals([$feed['id']], json_decode($rule['match_on']));
    }

    public function test_headlines_have_feed_titles_without_tags(): void {
        $_SESSION['last_login_update'] = time();
        Db::pdo()->query("UPDATE ttrss_feeds SET title = '<i>Feed</i> A &amp; B'");

        $reply = $this->invokeHandler('Feeds', 'view', ['feed' => Feeds::FEED_ALL, 'view_mode' => 'all_articles', 'order_by' => 'default'])['response'];

        $this->assertNotEmpty($reply['headlines']['content']);
        $this->assertSame('Feed A &amp; B', $reply['headlines']['content'][0]['feed_title']);
    }

    public function test_preferences_escape_stored_values(): void {
        Prefs::set(Prefs::DIGEST_PREFERRED_TIME, '1"x="y', 1, null);
        Prefs::set(Prefs::LONG_DATE_FORMAT, 'Y"x="y', 1, null);
        Prefs::set(Prefs::BLACKLISTED_TAGS, 'a &lt;/textarea&gt;', 1, null);

        $GLOBALS['update_intervals_nodefault'] ??= [30 => '30']; // set by backend.php

        ob_start();
        try {
            (new ReflectionMethod(Pref_Prefs::class, 'index_prefs_list'))->invoke(new Pref_Prefs($_REQUEST));
        } finally {
            $html = ob_get_clean();
            foreach ([Prefs::DIGEST_PREFERRED_TIME, Prefs::LONG_DATE_FORMAT, Prefs::BLACKLISTED_TAGS] as $pref)
                Prefs::set($pref, Prefs::get_default($pref), 1, null);
        }

        $this->assertStringContainsString('value="1&quot;x=&quot;y"', $html);
        $this->assertStringContainsString('value="Y&quot;x=&quot;y"', $html);
        $this->assertStringContainsString('a &amp;lt;/textarea&amp;gt;</textarea>', $html);
    }
}
