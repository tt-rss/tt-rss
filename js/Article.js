'use strict'

/* global __, ngettext, App, Headlines, xhr, PluginHost, Notify, fox */

const Article = {
	_scroll_reset_timeout: false,
	_attachment_widgets: [],
	getScoreClass: function (score) {
		if (score > 500) {
			return "score-high";
		} else if (score > 0) {
			return "score-half-high";
		} else if (score < -100) {
			return "score-low";
		} else if (score < 0) {
			return "score-half-low";
		} else {
			return "score-neutral";
		}
	},
	getScorePic: function (score) {
		if (score > 500) {
			return "trending_up";
		} else if (score > 0) {
			return "trending_up";
		} else if (score < 0) {
			return "trending_down";
		} else {
			return "trending_neutral";
		}
	},
	selectionSetScore: function () {
		const ids = Headlines.getSelected();

		if (ids.length > 0) {
			const score = prompt(__("Please enter new score for selected articles:"));

			if (!isNaN(parseInt(score))) {
				ids.forEach((id) => {
					const row = document.getElementById(`RROW-${id}`);

					if (row) {
						row.setAttribute("data-score", score);

						const pic = row.querySelector(".icon-score");

						pic.innerHTML = Article.getScorePic(score);
						pic.setAttribute("title", score);

						row.classList.remove('score-low', 'score-high', 'score-half-low', 'score-half-high', 'score-neutral');
						row.classList.add(Article.getScoreClass(score));
					}
				});
			}

		} else {
			alert(__("No articles selected."));
		}
	},
	setScore: function (id, pic) {
		const row = pic.closest("div[id*=RROW]");

		if (row) {
			const score_old = row.getAttribute("data-score");
			const score = prompt(__("Please enter new score for this article:"), score_old);

			if (!isNaN(parseInt(score))) {
				row.setAttribute("data-score", score);

				const pic = row.querySelector(".icon-score");

				pic.innerHTML = Article.getScorePic(score);
				pic.setAttribute("title", score);

				row.classList.remove('score-low', 'score-high', 'score-half-low', 'score-half-high', 'score-neutral');
				row.classList.add(Article.getScoreClass(score));
			}
		}
	},
	cdmToggleGridSpan: function(id) {
		const row = document.getElementById(`RROW-${id}`);

		if (row) {
			row.classList.toggle('grid-span-row');

			this.setActive(id);
			this.cdmMoveToId(id);
		}
	},
	cdmUnsetActive: function (event) {
		const row = document.getElementById(`RROW-${Article.getActive()}`);

		if (row) {
			row.classList.remove('active');

			// Reconcile the Back-gesture history entry now that nothing is active.
			App.reconcileOverlayHistory();

			if (event)
				event.stopPropagation();

			return false;
		}
	},
	close: function () {
		if (dijit.byId("content-insert"))
			dijit.byId("headlines-wrap-inner").removeChild(
				dijit.byId("content-insert"));

		Article.setActive(0);
	},
	copyUrl: async function (id) {
		const hl = Headlines.objectById(id);

		if (hl?.link) {
			try {
				await navigator.clipboard.writeText(hl.link);
				Notify.info(__('Copied to clipboard.'));
			} catch {
				prompt(__('Article URL:'), hl.link);
			}
		}
	},
	openInNewWindow: function (id) {
		/* global __csrf_token */
		App.postOpenWindow("backend.php",
			{ "op": "Article", "method": "redirect", "id": id, "csrf_token": __csrf_token });

		Headlines.toggleUnread(id, 0);
	},
    selectionOpenInNewWindow: function () {
        const ids = Headlines.getSelected();

        if (ids.length > 0) {
            ids.forEach((id) => {
		        Article.openInNewWindow(id);
            });
        } else {
            alert(__("No articles selected."));
        }
    },
	renderNote: function (id, note) {
		return `<div class="article-note" data-note-for="${id}" style="display : ${note ? "" : "none"}">
				${App.FormFields.icon('note')} <div onclick class='body'>${note ? App.escapeHtml(note) : ""}</div>
			</div>`;
	},
	renderTags: function (id, tags) {
		return `<span class="tags" title="${tags.join(", ")}" data-tags-for="${id}">
			${tags.length > 0 ? tags.map((tag) => `
				<a href="#" onclick='Feeds.open({feed: ${App.escapeHtml(JSON.stringify(tag.trim()))}})' class="tag">${tag}</a>`
			).join(", ") : `${__("no tags")}`}</span>`;
	},
	renderLabels: function(id, labels) {
		return `<span class="labels" data-labels-for="${id}">
			${labels.map((label) => `
				<a href="#" class="label" data-label-id="${label[0]}"
					style="color : ${App.escapeHtml(label[2])}; background-color : ${App.escapeHtml(label[3])}"
					onclick="event.stopPropagation(); Feeds.open({feed:${label[0]}})">
						${App.escapeHtml(label[1])}
				</a>`
			).join("")}
		</span>`;
	},
	renderEnclosures: function (enclosures) {
		return `
				${enclosures.can_inline ?
					`<div class='attachments-inline'>
						${enclosures.entries.map((enc) => {
							if (!enclosures.inline_text_only) {
								if (enc.content_type && enc.content_type.indexOf("image/") !== -1) {
									return `<p>
										<img loading="lazy"
											width="${enc.width ? enc.width : ''}"
											height="${enc.height ? enc.height : ''}"
											src="${App.escapeHtml(enc.content_url)}"
											title="${App.escapeHtml(enc.title ? enc.title : enc.content_url)}"/>
									</p>`
								} else if (enc.content_type && enc.content_type.indexOf("audio/") !== -1 && App.audioCanPlay(enc.content_type)) {
									return `<p class='inline-player' title="${App.escapeHtml(enc.content_url)}">
										<audio preload="none" controls="controls">
											<source type="${App.escapeHtml(enc.content_type)}" src="${App.escapeHtml(enc.content_url)}"/>
										</audio>
									</p>
									`;
								} else {
									return `<p>
										<a target="_blank" href="${App.escapeHtml(enc.content_url)}"
											title="${App.escapeHtml(enc.title ? enc.title : enc.content_url)}"
											rel="noopener noreferrer">${App.escapeHtml(enc.content_url)}</a>
										</p>`
								}
							} else {
								return `<p>
									<a target="_blank" href="${App.escapeHtml(enc.content_url)}"
										title="${App.escapeHtml(enc.title ? enc.title : enc.content_url)}"
										rel="noopener noreferrer">${App.escapeHtml(enc.content_url)}</a>
									</p>`
							}
						}).join("")}
					</div>` : ''}
			${enclosures.entries.length > 0 ?
				`<div class="attachments" dojoType="fox.form.DropDownButton">
					<span>${__('Attachments')}</span>
					<div dojoType="dijit.Menu" style="display: none">
					${enclosures.entries.map((enc) => `
							<div onclick="App.openUrl(${App.escapeHtml(JSON.stringify(enc.content_url))})"
								title="${App.escapeHtml(enc.title ? enc.title : enc.content_url)}" dojoType="dijit.MenuItem">
									${App.escapeHtml(enc.title ? enc.title : enc.filename)}
							</div>
						`).join("")}
					</div>
				</div>` : ''}
			`
	},
	// article content comes from feeds and must never reach dojo.parser, which runs code found in attributes: only our own markup
	// is parsed, with feed values escaped.  Returns the widgets created for the attachments.
	setContent: function(container, hl) {
		const enclosures = document.createElement("div");

		enclosures.innerHTML = Article.renderEnclosures(hl.enclosures).trim();
		const widgets = dojo.parser.parse(enclosures);

		// "formatted" comes from plugins, which build it from feed values: not parsed either
		container.innerHTML = (hl.content || "").trim() + (hl.enclosures.formatted || "");
		container.append(...enclosures.childNodes);

		return widgets;
	},
	render: function (article, hl) {
		App.cleanupMemory("content-insert");

		// setContent() parses the attachments outside of the content pane, so the pane doesn't destroy their widgets.
		// They're tracked because plugins can replace the article's HTML, and destroyed after cleanupMemory() because
		// it expects every widget still referenced in the HTML to be registered.
		this._attachment_widgets.forEach((w) => {
			if (!w._destroyed)
				w.destroyRecursive();
		});

		dijit.byId("headlines-wrap-inner").addChild(
			dijit.byId("content-insert"));

		const c = dijit.byId("content-insert");

		try {
			c.domNode.scrollTop = 0;
		} catch {
		}

		c.attr('content', article);
		this._attachment_widgets = Article.setContent(c.domNode.querySelector(".post > .content"), hl);

		PluginHost.run(PluginHost.HOOK_ARTICLE_RENDERED, c.domNode);

		//Headlines.correctHeadlinesOffset(Article.getActive());

		try {
			c.focus();
		} catch {
		}
	},
	formatComments: function(hl) {
		let comments = "";

		if (hl.comments || hl.num_comments > 0) {
			let comments_msg = __("comments");

			if (hl.num_comments > 0) {
				comments_msg = hl.num_comments + " " + ngettext("comment", "comments", hl.num_comments)
			}

			comments = `<a target="_blank" rel="noopener noreferrer" href="${App.escapeHtml(App.sanitizeUrl(hl.comments ? hl.comments : hl.link))}">(${comments_msg})</a>`;
		}

		return comments;
	},
	unpack: function(row) {
		if (row.getAttribute("data-is-packed") === "1") {
			// article content lives in the Headlines cache (a row attribute copy
			// would retain a second, escaped copy of every loaded article)
			const hl = Headlines.objectById(parseInt(row.getAttribute("data-article-id")));

			// the row outlived the headlines cache (feed transition)
			if (!hl)
				return;

			const container = row.querySelector(".content-inner");

			Article.setContent(container, hl);

			// blank content element might screw up onclick selection and keyboard moving
			if (container.textContent.length === 0)
				container.innerHTML += "&nbsp;";

			row.setAttribute("data-is-packed", "0");

			PluginHost.run(PluginHost.HOOK_ARTICLE_RENDERED_CDM, row);
		}
	},
	pack: function(row) {
		if (row.getAttribute("data-is-packed") !== "1") {
			row.setAttribute("data-is-packed", "1");

			const content_inner = row.querySelector(".content-inner");

			// missing in unexpanded mode
			if (content_inner)
				content_inner.innerHTML = `<div class="text-center text-muted">
					${__("Loading, please wait...")}
				</div>`
		}
	},
	view: function (id, no_expand) {
		this.setActive(id);
		Headlines.scrollToArticleId(id);

		if (!no_expand) {
			const hl = Headlines.objectById(id);

			if (hl) {

				const comments = this.formatComments(hl);

				const article = `<div class="post post-${hl.id}" data-article-id="${hl.id}">
					<div class="header">
						<div class="row">
							<div class="title"><a target="_blank" rel="noopener noreferrer"
								title="${App.escapeHtml(hl.title)}"
								href="${App.escapeHtml(App.sanitizeUrl(hl.link))}">${hl.title}</a></div>
							<div class="date">${hl.updated_long}</div>
						</div>
						<div class="row">
							<div class="buttons left">${hl.buttons_left}</div>
							<div class="comments">${comments}</div>
							<div class="author">${hl.author}</div>
							<i class="material-icons">label_outline</i>
							${Article.renderTags(hl.id, hl.tags)}
							&nbsp;<a title="${__("Edit tags for this article")}" href="#"
								onclick="Article.editTags(${hl.id})">(+)</a>
							<div class="buttons right">${hl.buttons}</div>
						</div>
					</div>
					${Article.renderNote(hl.id, hl.note)}
					<div class="content" lang="${hl.lang ? App.escapeHtml(hl.lang) : 'en'}"></div>
					</div>`;

				Headlines.toggleUnread(id, 0);
				this.render(article, hl);
			}
		}

		return false;
	},
	autocompleteInject: function(elem, targetId) {
		const target = document.getElementById(targetId);

		if (!target)
			return;

		target.value = target.value.split(',')
			.slice(0, -1)
			.map((w) => w.trim())
			.concat([elem.innerText])
			.join(', ') + ', ';

		target.focus();
	},
	editTags: function (id) {
		const dialog = new fox.SingleUseDialog({
			title: __("Article tags"),
			content: `
				${App.FormFields.hidden_tag("id", id.toString())}
				${App.FormFields.hidden_tag("op", "Article")}
				${App.FormFields.hidden_tag("method", "setArticleTags")}

				<header class='horizontal'>
					${__("Tags for this article (separated by commas):")}
				</header>

				<section>
					<textarea dojoType='dijit.form.SimpleTextarea' rows='4' disabled='true'
						id='tags_str' name='tags_str'>${__("Loading, please wait...")}</textarea>
					<span id='tags_choices'></span>
				</section>

				<footer>
					<button dojoType='dijit.form.Button' type='submit' class='alt-primary'>
						${__('Save')}
					</button>
					<button dojoType='dijit.form.Button' onclick='App.dialogOf(this).hide()'>
						${__('Cancel')}
					</button>
				</footer>
			`,
			execute: function () {
				if (this.validate()) {
					Notify.progress("Saving article tags...", true);

					xhr.json("backend.php", this.attr('value'), (data) => {
						try {
							Notify.close();
							dialog.hide();

							Headlines.onTagsUpdated(data);
						} catch (e) {
							App.Error.report(e);
						}
					});
				}
			},
		});

		const tmph = dojo.connect(dialog, 'onShow', function () {
			dojo.disconnect(tmph);

			xhr.json("backend.php", {op: "Article", method: "printArticleTags", id: id}, (reply) => {

				dijit.getEnclosingWidget(document.getElementById("tags_str"))
					.attr('value', reply.tags.join(", "))
					.attr('disabled', false);

				document.getElementById('tags_str').onkeyup = (e) => {
					const last_tag = e.target.value.split(',').pop().trim();

					xhr.json("backend.php", {op: 'Article', method: 'completeTags', search: last_tag}, (data) => {
						document.getElementById("tags_choices").innerHTML = `${data.map((tag) =>
							`<a href="#" onclick="Article.autocompleteInject(this, 'tags_str')">${tag}</a>` )
								.join(', ')}`
					});
				};
			});
		});

		dialog.show();

	},
	cdmMoveToId: function (id, params = {}) {
		const force_to_top = params.force_to_top || false;

		const ctr = document.getElementById("headlines-frame");
		const row = document.getElementById(`RROW-${id}`);

		if (ctr && row) {
			const grid_gap = parseInt(window.getComputedStyle(ctr).gridGap) || 0;

			if (force_to_top || !App.Scrollable.fitsInContainer(row, ctr)) {
				ctr.scrollTop = row.offsetTop - grid_gap;
			}
		}
	},
	setActive: function (id) {
		if (id !== Article.getActive()) {
			document.querySelectorAll('div[id*=RROW][class*=active]').forEach((row) => {
				row.classList.remove('active');

				if (App.isCombinedMode() && !App.getInitParam("cdm_expanded"))
					Article.pack(row);
			});

			const row = document.getElementById(`RROW-${id}`);

			if (row) {
				Article.unpack(row);

				row.classList.remove('Unread');
				row.classList.add('active');

				PluginHost.run(PluginHost.HOOK_ARTICLE_SET_ACTIVE, parseInt(row.getAttribute('data-article-id')));
			}
		}

		// Reconcile the Back-gesture history entries with the open/closed state.
		App.reconcileOverlayHistory();
	},
	getActive: function () {
		const row = document.querySelector("#headlines-frame > div[id*=RROW][class*=active]");
		return row ? parseInt(row.getAttribute('data-article-id')) : 0;
	},
	scrollByPages: function (page_offset) {
		App.Scrollable.scrollByPages(document.getElementById("content-insert"), page_offset);
	},
	scroll: function (offset) {
		App.Scrollable.scroll(document.getElementById("content-insert"), offset);
	},
	mouseIn: function (id) {
		this.post_under_pointer = id;
	},
	mouseOut: function (/* id */) {
		this.post_under_pointer = false;
	},
	getUnderPointer: function () {
		return this.post_under_pointer;
	}
}

// Expose to global scope for Dojo widget onclick handlers (needed since Dojo 1.17.3)
window.Article = Article;
