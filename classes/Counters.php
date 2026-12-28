<?php
class Counters {

	/**
	 * Returns all counters, mostly derived from the per-feed totals of a single query.
	 *
	 * @return array<int, array<string, int|string>>
	 */
	static function get_all(): array {
		$stats = self::get_stats_by_feed();

		$feeds = ORM::for_table('ttrss_feeds')
			->select_many('id', 'title', 'cat_id', 'last_error', 'last_updated')
			->where('owner_uid', $_SESSION['uid'])
			->order_by_asc('id')
			->find_many();

		$feed_counters = [];

		/* counters of feeds directly in each category, get_cats() adds subcategories */
		$direct_cat_counters = [];

		foreach ($feeds as $feed) {
			/* feeds without articles are not reported */
			if (!isset($stats[$feed->id]))
				continue;

			['unread' => $unread, 'marked' => $marked, 'published' => $published] = $stats[$feed->id];

			$feed_counters[] = self::format_feed($feed, $unread, $marked, $published);

			/* uncategorized (cat_id IS NULL) ends up under 0 */
			$cat_id = (int) $feed->cat_id;
			$cat_counters = $direct_cat_counters[$cat_id] ?? [0, 0, 0];
			$direct_cat_counters[$cat_id] = [
				$cat_counters[0] + $unread,
				$cat_counters[1] + $marked,
				$cat_counters[2] + $published,
			];
		}

		$global_unread = array_sum(array_column($stats, 'unread'));

		/* virtual feed id => [counter, auxcounter], FEED_FRESH is left for get_virt() to query */
		$virt_counters = [
			Feeds::FEED_ARCHIVED => [
				$stats[Feeds::FEED_ARCHIVED]['unread'] ?? 0,
				$stats[Feeds::FEED_ARCHIVED]['total'] ?? 0,
			],
			Feeds::FEED_STARRED => [
				array_sum(array_column($stats, 'marked_unread')),
				array_sum(array_column($stats, 'marked')),
			],
			Feeds::FEED_PUBLISHED => [
				array_sum(array_column($stats, 'published_unread')),
				array_sum(array_column($stats, 'published')),
			],
			Feeds::FEED_ALL => [$global_unread, 0],
		];

		return [
			...self::get_global($global_unread),
			...self::get_virt($virt_counters),
			...self::get_labels(),
			...$feed_counters,
			...self::get_cats(null, $direct_cat_counters),
		];
	}

	/**
	 * Counts all of the user's articles in a single pass, so get_all() doesn't have to scan them once per counter.
	 *
	 * @return array<int, array{unread: int, marked: int, marked_unread: int, published: int, published_unread: int, total: int}>
	 *   keyed by feed id, archived articles (feed_id IS NULL) are under Feeds::FEED_ARCHIVED
	 */
	private static function get_stats_by_feed(): array {
		$sth = Db::pdo()->prepare("SELECT feed_id,
				COUNT(*) FILTER (WHERE unread) AS unread,
				COUNT(*) FILTER (WHERE marked) AS marked,
				COUNT(*) FILTER (WHERE marked AND unread) AS marked_unread,
				COUNT(*) FILTER (WHERE published) AS published,
				COUNT(*) FILTER (WHERE published AND unread) AS published_unread,
				COUNT(*) AS total
			FROM ttrss_user_entries
			WHERE owner_uid = ?
			GROUP BY feed_id");

		$sth->execute([$_SESSION['uid']]);

		$stats = [];

		while ($line = $sth->fetch()) {
			$stats[$line['feed_id'] ?? Feeds::FEED_ARCHIVED] = [
				'unread' => (int) $line['unread'],
				'marked' => (int) $line['marked'],
				'marked_unread' => (int) $line['marked_unread'],
				'published' => (int) $line['published'],
				'published_unread' => (int) $line['published_unread'],
				'total' => (int) $line['total'],
			];
		}

		return $stats;
	}

	/**
	 * @param array<int>|null $feed_ids
	 * @param array<int>|null $label_ids
	 * @return array<int, array<string, int|string>>
	 */
	static function get_conditional(?array $feed_ids = null, ?array $label_ids = null): array {
		return [
			...self::get_global(),
			...self::get_virt(),
			...self::get_labels($label_ids),
			...self::get_feeds($feed_ids),
			...self::get_cats(is_array($feed_ids) ? Feeds::_cats_of($feed_ids, $_SESSION["uid"], true) : null)
		];
	}

	/**
	 * Sums the counters of feeds directly in a category with those of all its descendants.
	 *
	 * @param array<int, array<int>> $children parent category id => child category ids
	 * @param array<int, array{int, int, int}> $direct_cat_counters category id => [unread, marked, published] of feeds directly in it
	 * @param array<int, array{int, int, int}> $totals memoised results, keyed by category id
	 * @param array<int, bool> $visiting categories on the current path, guards against cycles
	 * @return array{int, int, int}
	 */
	private static function sum_cat_tree(int $cat_id, array $children, array $direct_cat_counters, array &$totals, array &$visiting): array {
		if (isset($totals[$cat_id]))
			return $totals[$cat_id];

		[$unread, $marked, $published] = $direct_cat_counters[$cat_id] ?? [0, 0, 0];

		$visiting[$cat_id] = true;

		foreach ($children[$cat_id] ?? [] as $child_id) {
			if (isset($visiting[$child_id]))
				continue;

			[$child_unread, $child_marked, $child_published] = self::sum_cat_tree($child_id, $children, $direct_cat_counters, $totals, $visiting);

			$unread += $child_unread;
			$marked += $child_marked;
			$published += $child_published;
		}

		unset($visiting[$cat_id]);

		return $totals[$cat_id] = [$unread, $marked, $published];
	}

	/**
	 * Loads the category tree and per-category counters once and sums them in PHP,
	 * so the number of queries doesn't grow with category nesting depth.
	 *
	 * @param array<int>|null $cat_ids
	 * @param array<int, array{int, int, int}>|null $direct_cat_counters category id => [unread, marked, published] of feeds directly in it, queried if null
	 * @return array<int, array{id: int, kind: 'cat', counter: int, markedcounter?: int, publishedcounter?: int}>
	 */
	private static function get_cats(?array $cat_ids = null, ?array $direct_cat_counters = null): array {
		if (is_array($cat_ids) && count($cat_ids) == 0)
			return [];

		$owner_uid = $_SESSION['uid'];

		/* Labels category */

		$ret = [
			[
				'id' => Feeds::CATEGORY_LABELS,
				'kind' => 'cat',
				'counter' => Feeds::_get_cat_unread(Feeds::CATEGORY_LABELS),
			],
		];

		$cats = ORM::for_table('ttrss_feed_categories')
			->select_many('id', 'parent_cat')
			->where('owner_uid', $owner_uid)
			->find_array();

		$all_cat_ids = [];
		$children = [];

		foreach ($cats as $cat) {
			$all_cat_ids[] = (int) $cat['id'];

			if ($cat['parent_cat'])
				$children[(int) $cat['parent_cat']][] = (int) $cat['id'];
		}

		$wanted_cat_ids = is_array($cat_ids) ?
			array_values(array_intersect($all_cat_ids, array_map(intval(...), $cat_ids))) : $all_cat_ids;

		$direct_cat_counters ??= self::get_direct_cat_counters($owner_uid, is_array($cat_ids) ? $wanted_cat_ids : null, $children);

		$totals = [];
		$visiting = [];

		foreach ([0, ...$wanted_cat_ids] as $id) {
			[$unread, $marked, $published] = $id == 0 ?
				($direct_cat_counters[0] ?? [0, 0, 0]) : self::sum_cat_tree($id, $children, $direct_cat_counters, $totals, $visiting);

			$ret[] = [
				'id' => $id,
				'kind' => 'cat',
				'markedcounter' => $marked,
				'publishedcounter' => $published,
				'counter' => $unread,
			];
		}

		return $ret;
	}

	/**
	 * Counts articles of feeds directly in each category, i.e. without its subcategories.
	 *
	 * @param array<int>|null $cat_ids only count feeds in these categories and their descendants (and uncategorized feeds), null for all
	 * @param array<int, array<int>> $children parent category id => child category ids
	 * @return array<int, array{int, int, int}> category id => [unread, marked, published] of feeds directly in it
	 */
	private static function get_direct_cat_counters(int $owner_uid, ?array $cat_ids, array $children): array {
		$cat_filter_qpart = "";
		$counted_cat_ids = [];

		if (is_array($cat_ids)) {
			/* add all descendants, their counters are needed for the totals */
			$pending = $cat_ids;

			while (($id = array_pop($pending)) !== null) {
				if (isset($counted_cat_ids[$id]))
					continue;

				$counted_cat_ids[$id] = true;
				array_push($pending, ...($children[$id] ?? []));
			}

			$cat_filter_qpart = count($counted_cat_ids) > 0 ?
				"AND (f.cat_id IS NULL OR f.cat_id IN (" . arr_qmarks(array_keys($counted_cat_ids)) . "))" :
				"AND f.cat_id IS NULL";
		}

		$sth = Db::pdo()->prepare("SELECT f.cat_id,
				SUM(CASE WHEN unread THEN 1 ELSE 0 END) AS count,
				SUM(CASE WHEN marked THEN 1 ELSE 0 END) AS count_marked,
				SUM(CASE WHEN published THEN 1 ELSE 0 END) AS count_published
			FROM ttrss_feeds f
				JOIN ttrss_user_entries ue ON (ue.feed_id = f.id)
			WHERE ue.owner_uid = ? $cat_filter_qpart
			GROUP BY f.cat_id");

		$sth->execute([$owner_uid, ...array_keys($counted_cat_ids)]);

		/* uncategorized (cat_id IS NULL) ends up under 0 */

		$direct_cat_counters = [];

		while ($line = $sth->fetch()) {
			$direct_cat_counters[(int) $line['cat_id']] = [(int) $line['count'], (int) $line['count_marked'], (int) $line['count_published']];
		}

		return $direct_cat_counters;
	}

	/**
	 * @return array{id: int, title: string, error: string, updated: string, counter: int, markedcounter: int, publishedcounter: int, ts: int}
	 */
	private static function format_feed(ORM $feed, int $unread, int $marked, int $published): array {
		$id = $feed->get('id');

		return [
			'id' => $id,
			'title' => truncate_string($feed->get('title'), 30),
			'error' => $feed->get('last_error'),
			'updated' => TimeHelper::make_local_datetime($feed->get('last_updated')),
			'counter' => $unread,
			'markedcounter' => $marked,
			'publishedcounter' => $published,
			'ts' => Feeds::_has_icon($id) ? (int) filemtime(Feeds::_get_icon_file($id)) : 0,
		];
	}

	/**
	 * @param array<int>|null $feed_ids
	 * @return array<int, array{id: int, title: string, error: string, updated: string, counter: int, markedcounter: int, publishedcounter: int, ts: int}>
	 */
	private static function get_feeds(?array $feed_ids = null): array {
		$ret = [];

		if (is_array($feed_ids) && count($feed_ids) === 0)
			return $ret;

		$feeds = ORM::for_table('ttrss_feeds')
			->table_alias('f')
			->select_many('f.id', 'f.title', 'f.last_error')
			->select_many_expr([
				'count' => 'SUM(CASE WHEN ue.unread THEN 1 ELSE 0 END)',
				'count_marked' => 'SUM(CASE WHEN ue.marked THEN 1 ELSE 0 END)',
				'count_published' => 'SUM(CASE WHEN ue.published THEN 1 ELSE 0 END)',
				'last_updated' => 'SUBSTRING_FOR_DATE(f.last_updated,1,19)',
			])
			->join('ttrss_user_entries', [ 'ue.feed_id', '=', 'f.id'], 'ue')
			->where('ue.owner_uid', $_SESSION['uid'])
			->group_by('f.id');

		if (is_array($feed_ids))
			$feeds->where_in('f.id', $feed_ids);

		foreach ($feeds->find_many() as $feed) {
			$ret[] = self::format_feed($feed, (int) $feed->count, (int) $feed->count_marked, (int) $feed->count_published);
		}

		return $ret;
	}

	/**
	 * @param int|null $unread global unread count, queried if null
	 * @return array<int, array{id: string, counter: int}>
	 */
	private static function get_global(?int $unread = null): array {
		return [
			['id' => 'global-unread', 'counter' => $unread ?? Feeds::_get_global_unread()],
			['id' => 'subscribed-feeds', 'counter' => ORM::for_table('ttrss_feeds')->where('owner_uid', $_SESSION['uid'])->count()],
		];
	}

	/**
	 * @param array<int, array{int, int}> $known virtual feed id => [counter, auxcounter], any others are queried
	 * @return array<int, array{id: int, counter: int, auxcounter: int, markedcounter?: int, publishedcounter?: int}>
	 */
	private static function get_virt(array $known = []): array {
		$ret = [];

		foreach ([Feeds::FEED_ARCHIVED, Feeds::FEED_STARRED, Feeds::FEED_PUBLISHED,
			Feeds::FEED_FRESH, Feeds::FEED_ALL] as $feed_id) {

			if (isset($known[$feed_id])) {
				[$count, $auxctr] = $known[$feed_id];
			} else {
				$count = Feeds::_get_counters($feed_id, false, true);

				if (in_array($feed_id, [Feeds::FEED_ARCHIVED, Feeds::FEED_STARRED, Feeds::FEED_PUBLISHED]))
					$auxctr = Feeds::_get_counters($feed_id, false);
				else
					$auxctr = 0;
			}

			$cv = [
				"id" => $feed_id,
				"counter" => (int) $count,
				"auxcounter" => (int) $auxctr
			];

			if ($feed_id == Feeds::FEED_STARRED)
				$cv['markedcounter'] = $auxctr;
			elseif ($feed_id == Feeds::FEED_PUBLISHED)
				$cv['publishedcounter'] = $auxctr;

			$ret[] = $cv;
		}

		foreach (PluginHost::getInstance()->get_feeds(Feeds::CATEGORY_SPECIAL) as $feed) {
			if (!implements_interface($feed['sender'], 'IVirtualFeed'))
				continue;

			/** @var Plugin&IVirtualFeed $feed['sender'] */

			$cv = [
				"id" => PluginHost::pfeed_to_feed_id($feed['id']),
				"counter" => $feed['sender']->get_unread($feed['id'])
			];

			if (method_exists($feed['sender'], 'get_total'))
				$cv["auxcounter"] = $feed['sender']->get_total($feed['id']);

			$ret[] = $cv;
		}

		return $ret;
	}

	/**
	 * @param array<int>|null $label_ids
	 * @return array<int, array{id: int, counter: int, auxcounter: int, markedcounter: int, publishedcounter: int, description: string}>
	 */
	static function get_labels(?array $label_ids = null): array {
		$ret = [];

		$pdo = Db::pdo();

		if (is_array($label_ids)) {
			if (count($label_ids) == 0)
				return [];

			$label_ids_qmarks = arr_qmarks($label_ids);

			$sth = $pdo->prepare("SELECT id,
						caption,
						SUM(CASE WHEN u1.unread = true THEN 1 ELSE 0 END) AS count_unread,
						SUM(CASE WHEN u1.marked = true THEN 1 ELSE 0 END) AS count_marked,
						SUM(CASE WHEN u1.published = true THEN 1 ELSE 0 END) AS count_published,
						COUNT(u1.unread) AS total
				FROM ttrss_labels2 LEFT JOIN ttrss_user_labels2 ON
					(ttrss_labels2.id = label_id)
						LEFT JOIN ttrss_user_entries AS u1 ON u1.ref_id = article_id AND u1.owner_uid = ?
							WHERE ttrss_labels2.owner_uid = ? AND ttrss_labels2.id IN ($label_ids_qmarks)
								GROUP BY ttrss_labels2.id, ttrss_labels2.caption");
			$sth->execute([$_SESSION["uid"], $_SESSION["uid"], ...$label_ids]);
		} else {
			$sth = $pdo->prepare("SELECT id,
						caption,
						SUM(CASE WHEN u1.unread = true THEN 1 ELSE 0 END) AS count_unread,
						SUM(CASE WHEN u1.marked = true THEN 1 ELSE 0 END) AS count_marked,
						SUM(CASE WHEN u1.published = true THEN 1 ELSE 0 END) AS count_published,
						COUNT(u1.unread) AS total
				FROM ttrss_labels2 LEFT JOIN ttrss_user_labels2 ON
					(ttrss_labels2.id = label_id)
						LEFT JOIN ttrss_user_entries AS u1 ON u1.ref_id = article_id AND u1.owner_uid = :uid
							WHERE ttrss_labels2.owner_uid = :uid
								GROUP BY ttrss_labels2.id, ttrss_labels2.caption");
			$sth->execute([":uid" => $_SESSION['uid']]);
		}

		while ($line = $sth->fetch()) {

			$id = Labels::label_to_feed_id($line["id"]);

			$cv = [
				"id" => $id,
				"counter" => (int) $line["count_unread"],
				"auxcounter" => (int) $line["total"],
				"markedcounter" => (int) $line["count_marked"],
				"publishedcounter" => (int) $line["count_published"],
				"description" => $line["caption"]
			];

			$ret[] = $cv;
		}

		return $ret;
	}
}
