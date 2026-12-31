# Changes — December 2026

## 2026-12-26 — Check staging for other admins' edits before replacing its database

**What it does and why:** another WordPress admin edits posts directly on staging, and pushing the local database replaced staging's after a plain `y`. A push now first lists what was edited on staging since the last pull or push (when, by whom, which post) and what is open in the editor right now. It then needs `replace staging` typed out, and the server refuses it if anything was edited after the list was shown. Staging can also be pulled down to local.

- `server-scripts/templates/read-staging-db-template.sh` (new): read-only `status` and `export`, behind its own restricted SSH key.
- `import-local-db-to-staging-template.sh`: requires the latest-edit time the developer saw, and stops before the backup and import if it changed.
- `local-only-scripts/` (moved into this repo later the same day, see below): new `staging-db-common.sh` (now `common.sh`), `staging-db-status.sh` and `pull-staging-db.sh`; updated `push-local-db-to-staging.sh`.
- `playwright.yml`: removed the disabled "Sync production to staging" step. `deploy-staging` stays disabled.
- `server-scripts/README.md`, `README.md`, `testing.md`: corrected the claims that CI refreshes staging on every PR.

**Decisions:**
- No activity-tracking plugin, which was the original idea. WordPress already stores edit times, revisions and edit locks, so nothing needs installing and existing edits show up too.
- Guides and guide chapters keep no revisions here, so the editor's name falls back to the edit lock, then to "unknown".
- The last-sync time is stored in the local database (`bbs_last_staging_sync` option), not in a file as planned. A file would go stale after restoring a backup or running `pull-live-db.sh`, and would then hide edits.

**Wordfence exclusion fixed in `push-local-db-to-staging.sh`:** its table list used the prefix `wp_` instead of `bbs_wp_`, so every push copied local's 24 leftover Wordfence tables to staging. It now looks the tables up by the real prefix. Wordfence stays deliberately off on staging because it interferes with the tests; this keeps its old block lists and settings out too.

**Same exclusion fixed in `sync-staging-db-template.sh` (production to staging):** it passed `--exclude_tables` once per table and WP-CLI only keeps the last, so nearly all of production's Wordfence tables were copied. It now uses the same lookup, so the table list no longer needs maintaining.

**Local scripts moved into the repo:** `local-only-scripts/` used to sit outside git, so it had no history and another developer couldn't get it. Personal values (server login, key locations, Local's file paths) now live in `config.sh`, which is gitignored because the repo is public; `config.example.sh` is the committed template. The site folder is worked out from the scripts' own location. `pull-live-db.sh` now shares the same settings and `wp` wrapper, with the same steps as before. Setup and daily use are in `local-only-scripts/README.md`.

**Scripts never fall back to a password login:** without a working key, SSH offered a password prompt, and logging in that way skips the restricted server script. A push could then have reported success without copying anything. A missing key now stops with `Permission denied`.

**Missing images are copied too:** pulling and pushing staging now also add media files the other side lacks, through the new `local-only-scripts/copy-staging-media.sh`, which can be run alone to retry. File lists are compared first, so matching files aren't sent again.
- Only adds; never overwrites or deletes. Files with the same name but a different size are listed for a person to decide. Alt text needed nothing, because it's in the database.
- Uses `tar` over the existing SSH keys, because `rsync` isn't available on the Windows machine.
- The server accepts only known media types in dated folders, checked outside the website first, so the push key can't be used to upload code.
- The list-and-compare code is in `copy-staging-media.sh`, not `common.sh` as planned: running it as its own script keeps a media failure from being reported as a failed database copy.
- Staging and local only. Doing the same for production is wanted later, and needs its own server script and key.

**Old local backups are deleted automatically:** `db-backups/` had reached 450 MB. After a successful pull or push, the scripts keep the newest 5 of each kind. This counts files rather than using their age, because after a quiet few months an age limit would leave only the newest one. Renamed backups are never deleted.

**Warning when staging and local run different versions:** the first real pull showed two headers at once, because staging had Better Block Editor 2.0.0 and WordPress 7.2 while local had 1.8.1 and 7.1.3. Status, pull and push now list differences in WordPress, the parent theme and active plugins; push also lists plugins it would turn on or off for staging. It warns and doesn't block, so an unreadable list can't stop a copy. Needs the new `versions` command in `read-staging-db.sh`.

**No header on phones (fixed on local and staging):** Better Block Editor's 2.0.0 update converted the "phones only" setting on the `mobile-header` group so that it was hidden on phones as well, in both the Header and Learning Hub Header template parts. Both now have `"@mobile":{"visibility":"visible"}` in both databases, and Janet confirmed the header shows on staging on mobile. Checked on the Team and Learning pages from 390px to 1244px wide. Production's phone header is fine as of 2026-12-26, so check it before updating that plugin there.

**Found, not fixed: two headers at exactly 681px wide.** The phone header stops at 681px and the desktop one starts at 681px, because their breakpoints are 681px and 680px. Setting both to 680px would fix it.

**Kept the old sync key and GitHub secret:** the automatic production to staging sync is wanted again eventually, so `staging-sync-deploy` and `DREAMHOST_STAGING_SYNC_SSH_KEY` stay. It will need a check for staging edits first.

**Live on DreamHost since 2026-12-26:** all four server scripts were uploaded (including `sync-to-staging-post.sh`, whose live copy was still the June version without the page cache purge) and the read key was added. Status, pulling, and pushing (database plus 12 missing media files) have all been run for real. Only the production to staging sync has not; it was tested with stand-ins.

**Pushes keep staging's user accounts (2026-12-29):** a push used to replace them, so a password changed on staging was undone by the next one. `push-local-db-to-staging.sh` now leaves out the users and usermeta tables, along with Wordfence's.
- Noticed while looking into a colleague's failed staging login. The pushes hadn't caused that one: the stored passwords were the same in the Dec 26 pull and every push since.
- Only the local script changed. The server import only replaces tables it is sent, so nothing needs uploading.
- Accounts now have to be created on staging and pulled down. One that exists only on local isn't copied, and its posts would show the wrong author or none on staging.
- Pulls still replace local's accounts, and `sync-staging-db.sh` (production to staging, unused) still replaces staging's.
- Tested with a temporary database server standing in for both sides, not yet with a real push.

## 2026-12-26 — Replace the SM service mark with ®

**What it does and why:** the Be BiteSmart trademark registration was granted, so the site shows ® instead of SM.

- `themes/twentytwentyfive-child/style.css`: the symbol added after the site title and `.service-mark` text is now ®. It is 0.5em in headers (0.4em elsewhere), because it was hard to read on phones. 0.6em was tried and stuck up above the title.
- Callout card block (`src` and `build`): default text uses ®.

- Local database: 89 marks typed into Our Team, News & Media, Legal, References, the Family Dog Bites post and the guide Introduction changed to ®, through `wp_update_post()`. The original content is in `app/sm-to-registered-backup-2026-12-26.json` (outside this repo). General phrases such as "names, logos, or service marks" were left alone.

- Local database, News & Media: repaired the Thomson Reuters press release. Its stored summary had lost its backslashes (`u003cp` instead of `\u003cp`), and its anchor, which the block builds from the headline, still had the old `bitesmartsm` spelling. Previous version: `app/news-media-backup-2026-12-26.html`. The PR Newswire entry (National Dog Bite Prevention Week, April 7-13) had the same missing backslashes and was repaired too; previous version: `app/news-media-backup-2-2026-12-26.html`. No other local content has the problem. Likely cause: an earlier script that called `wp_update_post()` without `wp_slash()`, the same bug recorded in `CHANGES-2026-09.md`. The oldest revision still kept (2026-12-20) was already damaged, so the exact save can't be identified.

- Local database, Legal: cut the visible marks in the page text from 76 to 9. Each main section keeps its first ®, plus two extra: the required attribution line (people copy it word for word) and the trademark ownership sentence in Terms of Use. Previous version: `app/legal-backup-2026-12-26.html`.

- Local database, other pages: removed repeated marks from News & Media (Thomson Reuters headline and summary), Our Team and Evidence Library, and added ® to the first mention on Donate. Corrected "BeBiteSmart" to "Be BiteSmart" on Our Team and the Family Dog Bites post. Previous versions: `app/trademark-cleanup-backup-2026-12-26.json`.

**Decision:** the logo image keeps its SM for now.

**Decision:** ® is not repeated on every mention. Legal counts per main section, not per numbered heading, because people jump straight to one policy. Other pages mark the first mention only. The Contact pages have no ® in the text, because the name there is part of a mailing address.

**Still to do:** staging and production content still has the old marks.

## 2026-12-26 — Always list English first in the EN/ES video picker

**What it does and why:** some guide chapters showed ES before EN, which was confusing. The picker followed the order the video links were saved in, and that differed between posts. The shared renderer (`bitesmart_render_lang_picker_html()` in `site-lang.php`) now sorts the languages itself, English first, so guide chapters and episodes can't get it wrong.

- `bitesmart_order_language_codes()` now puts English first itself instead of relying on TranslatePress's configured order.
- `site-lang.php` was added to the files that refresh the cached search and Stage cards, because guide chapter cards contain the picker.
- New test: `tests/smoke/language-picker-order.spec.js`.

**Decision:** sorted when displayed rather than by correcting saved posts, so no database changes are needed and future edits can't bring it back.

**On deploy:** clear the WP Super Cache page cache, or already cached pages keep the old order.

## 2026-12-26 — Remove the guide page's global Video/Text bar

**What it does and why:** `/learning/guide/` had a page-wide "Show: Video / Text" bar as well as Video and Text buttons inside each chapter. Having both was confusing, so only the chapter buttons remain.

- Removed `bitesmart_render_guide_format_controls()`, its calls in the search and browse blocks, its styles, and the two-column layout that placed it beside the search box.
- `format-toggle.js`: a chapter button now shows or hides its own chapter's content directly. The saved page-wide preference is no longer read, so nobody is left with content hidden and no control to bring it back.
- New test: `tests/smoke/guide-format-toggle.spec.js`.
- Follow-up: the EN/ES video picker showed as plain browser buttons on chapter pages (`/learning/guide/chapter-2/`), because its styles only came with the episode and video-quote blocks. The chapter stylesheet now imports `src/shared/lang-picker.css` too.

**Decision:** removed the code rather than hiding the bar with CSS, because a saved "off" setting would still have hidden content.

**On deploy:** clear the WP Super Cache page cache, or cached pages keep showing the old bar, which no longer does anything.

## 2026-12-26 — Give the guide chapter controls more room

**What it does and why:** the Video/Text buttons and EN/ES picker inside an open chapter looked cramped, and nothing said what EN/ES applied to. They are now two labeled groups ("Show:" and "Video language:") under a divider, lined up with the chapter title. This applies to the guide page, its search results and each chapter's own page.

- The picker is smaller here only (`guide-chapter-display/style.css`); episodes and video quotes keep the shared size.
- Phones drop the indent, so videos and text use the full card width.
- The language row sits inside the video section, so hiding the video hides it too. New test for this in `tests/smoke/guide-format-toggle.spec.js`.
- Follow-up (2026-12-27): "Download the full guide:", "Part of:" and "View full chapter page" are now normal text size. Only the usage rights link stays small. The download label also has more space above and below it.
- Follow-up (2026-12-27): the arrows in the Previous/Next links stay with the word beside them instead of wrapping onto their own line.

**Decision:** two rows rather than one toolbar, so the language picker stays next to the video it changes.

**Deviation from the plan:** chapters without a number (the Introduction) get no indent, because their title has none.

**Still to do:** translate "Video language:" into Spanish in TranslatePress.

**On deploy:** clear the WP Super Cache page cache. A stale local copy of `/es/learning/guide/` made `language-picker-order.spec.js` fail; an uncached copy of the page was correct.

## 2026-12-26 — Make the EN/ES picker's selected language and focus clear

**What it does and why:** the shared picker (guide chapters, episodes, video quotes) didn't tell screen readers which language was selected, and its white focus outline was hard to see on the white selected language.

- Each language button now has `aria-pressed`, set by `site-lang.php`, `video-toggle.js` and `format-toggle.js`.
- `src/shared/lang-picker.css`: the focus outline is drawn inside the button in its text color, so it shows on both white and blue. Buttons now fill the picker's height, which also makes them easier to click.
- New tests in `tests/smoke/language-picker-order.spec.js` cover all three uses.

**Decision:** episodes get `aria-pressed` from `video-toggle.js` on page load, not from their saved markup. Changing the saved markup would make the editor report every existing episode as invalid.

**On deploy:** clear the WP Super Cache page cache.

## 2026-12-26 — Guide video playlist, and two-part chapter videos

**What it does and why:** the Guide page needed the Vimeo series as a playlist in English and Spanish. Vimeo's showcase embed loads the whole Vimeo site in the page, and playlist plugins can't pair the two languages. The new `custom/guide-video-playlist` block shows one player with a list of every chapter's video, plays the next one when a video ends, and switches language with the existing EN/ES picker. It reads the links already saved on the chapters, so there is nothing to keep in sync.

- `src/guide-video-playlist/` (new block, no settings). Nothing plays until the visitor presses play. `/es/` starts in Spanish.
- Chapters can have an optional second video per language (`_bitesmart_chapter_videos_part2_by_lang`), because Chapter 8's video is in two parts. "Part 1" and "Part 2" labels show only when there are two.
- `bitesmart_guide_chapter_video_parts()` replaces `bitesmart_guide_chapter_video_ids()`. The chapter row and the playlist both use it.
- `src/shared/lang-picker.js`: the code that marks the selected language, shared by chapters and the playlist.
- Local database, Guide page: the 4-video `[yt_playlist]` shortcode was replaced with the block. Previous version: `app/guide-page-backup-2026-12-26.html`.
- New test: `tests/smoke/guide-video-playlist.spec.js`, using a stand-in for Vimeo's player.
- Follow-up, video lengths: English and Spanish versions differ by up to a minute and a half, but shared one typed label. Saving a chapter now looks up each video's length from Vimeo and stores it (`_bitesmart_chapter_video_seconds`, `src/guide-chapter-display/video-lengths.php`). Lengths show as 4:40 and change with EN/ES in the playlist. The typed length fields are gone; their old values stay in the database, unread. All 36 lengths are stored in the local database.
- Follow-up, fewer labels: three bold labels in a stack looked busy, so an open chapter keeps only "Video language:", which shows that EN/ES doesn't change the text. "Show:" is there for screen readers only. The video length was tried bare, labeled, and as "2 min 47 sec", then removed from chapters because the player already shows it. The playlist still lists it next to each title.

**Decisions:**
- Two fixed video fields rather than an unlimited list, because only one chapter needs a second video.
- Lengths are looked up only when a chapter is saved. A daily job to fill in missing ones was planned and dropped, because lengths rarely change. If Vimeo can't be reached, the save still works, known lengths stay, and a missing one isn't shown until the next save. A save takes 1 to 2 seconds longer.
- Lengths are stored by Vimeo ID, not by language, so changing a link can't leave the old video's length showing.
- Exact lengths (4:40) rather than rounded minutes. Screen readers get "4 minutes 40 seconds", because 4:40 can be read as a time of day.
- The same Vimeo frame is reused for every video instead of being replaced, so browsers keep allowing sound when the next chapter starts by itself.

**Not verified automatically:** playing a second video on real Vimeo. Vimeo's bot protection answers automated browsers with a 401 on any second video, and the existing chapter EN/ES buttons get the same answer. The first video, and moving on when it ends, were checked against real Vimeo.

**Build files:** many unrelated bundles changed only by an internal webpack module number, because files were added.

**On deploy:** add the block to the Guide page on staging and production (it replaces the shortcode), enter Chapter 8's Part 2 links there, clear the WP Super Cache page cache, and translate "Now playing:", "Part 1", "Part 2", "minute(s)" and "second(s)" in TranslatePress. The YouTube Playlist Player plugin is then unused.

Lengths stay blank until looked up on each site. Pushing the local database to staging brings them along. Otherwise re-save each chapter, or run this once in the site's folder on the server (about 20 seconds), before clearing the cache:

```
wp eval 'foreach ( get_posts( array( "post_type" => "guide_chapter", "numberposts" => -1 ) ) as $c ) { bitesmart_update_guide_chapter_video_lengths( $c->ID ); }'
```

**Found, not fixed:** on the Guide page, the YouTube button's playlist link is malformed and the Spotify button has no link.

## 2026-12-26 — Keep the clicked guide chapter in view when another one closes

**What it does and why:** on the Guide page only one chapter is open at a time. Opening a chapter while one above it was open made the page shrink above the reader, so they landed partway through the new chapter. The clicked title now stays where it was on screen. Table of Contents links had the same problem in browsers that don't correct the scroll position themselves, and now land on the chapter's start.

- `src/guide-chapter-display/format-toggle.js`: `handleChapterClick()` closes the open chapter itself, then scrolls by however far the clicked title moved. `handleHashChange()` scrolls to the chapter again after opening it.
- New tests in `tests/smoke/guide-format-toggle.spec.js` cover a click, the keyboard and a Table of Contents link. They turn off Chrome's own scroll correction, which would otherwise hide a failure.

**Decision:** keep one chapter open at a time, and hold the title in place rather than scrolling it to the top on every click.

**Not checked:** real Safari.

**On deploy:** clear the WP Super Cache page cache.

## 2026-12-26 — Title cards instead of the Vimeo player until a guide video is played

**What it does and why:** Vimeo's player was about half of what a Guide page downloaded before anyone pressed play (550 KB of about 1 MB on the Guide page, 394 KB of about 760 KB on a chapter's own page), which is slow on weak connections. Guide videos now show a text title card, "Chapter 9 / What Young Children Can and Cannot Do", with the episodes' blue "Play (EN)" button. Nothing is requested from Vimeo until it's pressed. Applies to the playlist, open chapters, search results and each chapter's own page.

- `src/guide-chapter-display/video-title-card.php`, `src/shared/video-title-card.js` and `.css`: the card, shared by the chapter rows and the playlist.
- The card follows the EN/ES picker. "Capítulo" and "Parte" are fixed words in the code, matching the videos' own title cards.
- Spanish titles come from TranslatePress. A title with no translation yet shows in English. Saving a translation refreshes the cached search results.
- In the playlist, "Now playing:" is hidden until something plays.
- Tests: `guide-video-playlist.spec.js` and `guide-format-toggle.spec.js` check that nothing is requested from Vimeo before a play. The playlist tests now expect the first video to start when the card is pressed.

**Decisions:**
- Text rather than images of the title cards: almost nothing to download, sharp at any size, and readable by screen readers.
- Existing translations are looked up directly instead of with `trp_translate()`, because machine translation is on and that function would ask for missing titles while a visitor waits.

**Measured result:** the download before play went from 1,029 KB to 482 KB on the Guide page (53% less) and from 764 KB to 371 KB on a chapter's own page (51% less). Vimeo requests before play went from 15 and 13 to 0. One Playwright run per page on the local site; load time wasn't measured. The README's new "Performance" section has the same table, so it's easy to find.

**Checked against real Vimeo:** one click starts the video with sound in desktop Chromium, from both the playlist and a chapter. Not checked on phones: iPhones may need a second tap, because they can block sound that starts by itself.

**On deploy:** translate the 17 chapter titles and "Play ({language})" in TranslatePress on each site, then clear the WP Super Cache page cache. Clear it again after any later change to a title's translation.

## 2026-12-26 — Accessibility fixes on guide chapter pages

**What it does and why:** an accessibility scan of the chapter pages found problems the regular tests missed, because no chapter page was in the scan list. Nothing looks different.

- `src/guide-chapter-display/guide-chapter-display.php`: "About this video" is now an `h2` (it skipped from `h1` to `h3`), in a `div` instead of an `aside`, which shouldn't sit inside the main content. A small `style.css` rule keeps the heading bold, because the theme's `h2` is lighter.
- `src/guide-single/guide-single.php`: the bottom Previous/Next links are now named "Chapter navigation, bottom of page", so screen readers can tell them from the top set.
- `tests/helpers/paths.js`: Chapter 2's page was added to the accessibility scan. It fails on staging and production until these fixes are deployed.

**Follow-up, heading color across the site:** on phones, main titles shrink to a size that needs 4.5:1 contrast, and the brand orange `#d16b0c` is only 3.6:1 on white. This affected most pages, not just chapters. All `h1` and `h2` headings now use a darker orange, `#b35a09` (4.8:1 on white, 4.55:1 on the Stage pages' cream), the same shade as the active Video/Text buttons.

- `themes/twentytwentyfive-child/style.css`: new `--heading-orange` variable, used by the `h1, h2` rule. The home hero's highlighted word and the Evidence page's article title hover color use it too.
- New test: `tests/a11y/heading-contrast-mobile.spec.js` checks headings at phone width, because the main scan runs at desktop width, where large text needs only 3:1. It fails on staging and production until this is deployed. Home isn't in it, because the scanner didn't flag that title even with the old color.
- Decision: the brand orange itself (Accent 1) is unchanged, because borders and backgrounds use it. Enlarging phone titles was rejected (barely passes, and long titles wrap more), as were dark blue headings (biggest change in look).

**On deploy:** clear the WP Super Cache page cache, and translate "Chapter navigation, bottom of page" in TranslatePress.

## 2026-12-27 — Ask before a guide video restarts in another language

**What it does and why:** changing the language of a guide video that was already playing restarted it without warning. The playlist's and each chapter's EN/ES picker now behave like the documentary's: once a video has been started, "Change language? The video will restart in Spanish." asks first. Cancel leaves everything as it was. Before the first play there's nothing to lose, so it switches right away. The documentary's "Switched to Spanish." and "Spanish is already selected." messages show next to the picker.

- `format-toggle.js` (chapters, including search results and chapter pages) and `guide-video-playlist/view.js` use the existing dialog, `video-lang-restart-modal.js`.
- `src/shared/lang-status.js`: the message code, moved out of `video-toggle.js` so all pickers share it.
- The dialog's ids are now numbered, because the Guide page can have two dialogs (one per script) and screen readers would read the wrong one's text.
- Fixed along the way: clicking a chapter's already selected language reloaded its video.
- Tests: new cases in `guide-format-toggle.spec.js` and `guide-video-playlist.spec.js`. Two older tests expected an instant switch and were updated.

**Decisions:**
- A paused video also asks, and plays after switching, like the documentary. The playlist used to stay paused.
- No question if the current video has no version in the chosen language, because nothing restarts.
- In a two-part chapter with both parts started, both switch but neither plays by itself, so they don't talk over each other.
- The message is a darker gray here than on the documentary, where it's too light for small text on white. The documentary's wasn't changed.
- `video-toggle.js` itself isn't loaded on guide pages: it only handles videos present when the page loads, and search results add chapters later.

**On deploy:** clear the WP Super Cache page cache. On `/es/`, translate the dialog and message wording in TranslatePress if it's still in English, as it is on the local site.

## 2026-12-27 — Label the video language picker, and keep menus above videos

**What it does and why:** on the Learning Center's front page, nothing showed that EN/ES changes the video and not the page. The picker above documentary videos now says "Video language:", like the Guide page. Open menu dropdowns were also cut through by the picker, and by the play button and video below it. Dropdowns now cover all three.

- `src/video-quote/video-quote.php` and `style.css`: the label, also announced to screen readers. Applies wherever the block is used, so Home has it too.
- `src/shared/lang-picker.css` and the theme's `css/shared-block-styles.css`: `isolation: isolate` on the picker and the video thumbnail wrapper. Their inner z-indexes (up to 10) were competing with the whole page, and WordPress gives dropdowns only 2.
- Tests: new `tests/smoke/menu-above-videos.spec.js` (failed on all three before the fix), and label checks in `language-picker-order.spec.js`.

**Decision:** contain the videos' z-indexes rather than raise the menu's, which would leave the same problem for the next block.

**Not changed:** the pickers on episode cards still have no label.

**Found, not fixed:** on phones, `/learning/` scrolls sideways (455px wide on a 360px screen), because the photo and text rows don't stack.

**On deploy:** clear the WP Super Cache page cache, and translate "Video language:" in TranslatePress (still untranslated on the local site).

## 2026-12-28 — Simplify Q&A entries

**What it does and why:** Q&A entries carried more options than the current preschool content needs. An entry is now a question, one full answer that starts with a name ("Dr. Dodman:" unless changed), and optional Educational Resource and Recommended Reading/Watching links. Every link opens in a new tab.

- `qa-entry-cpt.php`: new fields for the name, resources and chapters. Removed answer type, teaser, link destination, the search-only Chapter Link, Related Links and the heading checkbox. Old saved values stay in the database, unused.
- `src/qa-entry-fields`: simpler form. A resource is a page on the site plus an optional section ID, or a URL for another website, with a "Test this link" link because a wrong section ID gives no error. New entries start on the Preschool stage.
- `src/qa-entry-display`: keeps paragraph breaks, numbers the chapter links, and tells screen readers that links open in a new tab.
- `learning-search.php`, `view.js`, `browse.js`: Q&A entries no longer have a Media Type, and "Filter by type" never hides a card without one. Without this, every Q&A would have disappeared whenever the filter showed.
- New `tests/smoke/qa-entry.spec.js`.

**Decisions:**
- Old Media Type terms weren't deleted from the database. The card list ignores them instead, so nothing has to run on deploy.
- Preschool is preselected in the editor, not on save like Episode, because saving is blocked until a Stage is picked.
- The Chapter Link was removed because no entry ever used it, and it would have been a second chapter dropdown.
- Resource posts can't be picked as a destination, because there are none. The field's `type` leaves room to add them.
- Page and chapter names in the dropdowns are decoded, so "News & Media" doesn't show as `News &amp; Media`.
- The page and chapter dropdowns ask only for the fields they show. Loading every page's full content delayed the Preschool default by about 5 seconds.

**Effect on pages:** "Filter by type" no longer shows on Preschool and All Resources, because Video is the only type left there. It comes back by itself if a second type is added.

**Local database:** entry 2448 (coloring books) was rewritten in the new format through the editor. Previous version: `app/qa-entry-2448-backup-2026-12-28.json`. The other 61 entries had already been removed on purpose.

**Toddler page removed:** Janet unpublished it, since only preschool is covered for now, so it's out of `QA_SEARCH_PAGES` in `tests/helpers/paths.js`. In the local database, its button was removed from the Learning and Stages pages, and the Toddler section on Stages is hidden the same way Pregnancy and Baby are, so it can be shown again later. Previous versions: `app/toddler-links-backup-2026-12-28.json`.

**"More stages are coming" wording:** with only Preschool left on the pages, parents of younger children weren't told why or where to go. In the local database, Learning and Stages now say "We're starting with preschoolers (ages 3-5). More stages are coming later." Stages also has a "More Stages Are on the Way" section that points to the Parents' Guide. Previous versions: `app/stages-note-backup-2026-12-28.json`.

- Rejected: a separate "Toddler (Coming Soon)" section, which gives space to something parents can't use and suggests it's close. No dates are given, for the same reason.
- When a stage is ready: publish its page, show its hidden section on Stages, add its button back on both pages and the menu, add it to `QA_SEARCH_PAGES`, and update this wording in both places.
- On deploy: translate the new text in TranslatePress.

**Existing test that fails locally because of content:** After a Bite has no entries left. The page stays published (Janet's decision).

**Section dropdown (same day, Janet's idea):** after picking a page, editors choose the section from a list instead of typing its ID. New `src/qa-entry-fields/page-sections.php` provides the list to logged-in editors (`GET bitesmart/v1/page-sections/<page id>`).

Decisions:
- It reads the finished page, not the saved content, because blocks create some IDs themselves. `download-coloring-books` is one, so a simpler scan of the page's text would have missed the very link this was built for.
- Nothing is stored or cached, so new, renamed and removed sections are always current. It takes about a second per page on the local site.
- Rejected: keeping the typed box (wrong IDs give no error), and a hand-kept list of sections (it would go out of date).

Edge cases considered:
- **Saved section later removed or renamed:** it stays selected and a warning shows. The saved link is never changed without the editor.
- **Page changed after picking a section:** the section resets to "Top of page", because it belonged to the old page.
- **Switching pages quickly:** a slow answer for the previous page is ignored.
- **List can't be loaded:** falls back to a box for typing the ID, so editors aren't stuck.
- **Page with no sections:** says so, and links to the top.
- **Same ID used twice on a page** (Legal, Partnerships): listed once, because browsers only jump to the first.
- **Section with no heading** (the 68 sources on References): shows its ID, after the named ones.
- **Wrapper around a list of cards:** not named after the first card inside it.
- **Computer-generated IDs** (`ecd-77adf837`): listed last.
- **Useless targets:** form fields, hints, hidden content and collapsed panels are left out.
- **Capital letters and accents in IDs:** kept as they are, because IDs are case-sensitive.
- **Draft pages:** their sections show only to people allowed to read that draft. Logged-out visitors get nothing.

Not covered: IDs in the site header or footer, or added by JavaScript, aren't listed. A saved link to one shows the warning even if it works, which is why the warning says "may" and points to "Test this link".

Tests in `qa-entry.spec.js`: every Q&A link to a section must point to one that exists, and the lookup must refuse logged-out visitors. The dropdown itself was checked by hand in a browser, because the automated tests don't log in.

**Only Q&As in the search for now (same day, Janet's request):** the "Find Resources" search and the list below it also showed the two Paws to Prevent episodes, which looked like stray questions. Both now include only Q&A entries, on every Stage page and All Resources.
- One list controls it: `BITESMART_STAGE_CARD_POST_TYPES` in `learning-search.php`. Add `episode` or `resource` there to bring them back.
- Rejected: removing the episodes' Stages or deleting their code. This is temporary, and the constant undoes it in one line.
- The Guide page's search and the episodes on the Kids page are unaffected.
- `qa-entry.spec.js` has a new test for this. The type filter test no longer expects episodes in the list, because that behavior changed on purpose.
- Fix before bringing episodes back: "Speaking Doggy Respect the Bubble" (2433) has the sleeping-dog episode's Q&A description.

**Bulleted lists in answers (same day):** question 9 has a list of safety rules, and the answer box only takes plain text. Lines that start with a dash and a space now show as a real list, which screen readers announce as one. The editor's help text says so.
- Pasted bullets ("•", "*", "–") work too. A dash inside a sentence, or with no space after it ("-5"), is left alone.
- Blank lines between bullets don't split the list, and an intro line can sit directly above it.
- Rejected: a rich text answer box. It would allow formatting that doesn't match the other answers, for the sake of one feature.
- `qa-entry.spec.js` checks that lists appear and no typed dash is left showing.

**Tests cover every page of the list (same day):** there are now 20 questions, and the list shows 10 per page. The link and bulleted list checks in `qa-entry.spec.js` only looked at page 1, so they now go through all the pages.

**Numbered lists too (same day):** question 67 lists ten numbered scenarios. Lines starting with "1. " or "1) " now show as a real numbered list, the same way dashes make bullets.
- Numbers always show as typed: a list can start at any number, and one out of sequence starts a new list.
- Only one or two digits count, so a line starting with a year ("2024. ") stays as text. So does "3.5".

**On deploy:** update both plugins together and clear the WP Super Cache page cache. Pushing the local database removes the 61 old entries from staging too.

## 2026-12-28 — Review Q&As screen for teammates

**What it does and why:** each Q&A needs a grammar check, a scientific review and a check that its Spanish translation is done, and nothing tracked that. Signed-in Editors and Admins now have a "Review Q&As" button at the top left of the toolbar, on the site and in the dashboard. It opens a list they can filter and sort by check and status. Clicking a question shows the answer, the three checks and a note box.

- Each check is either "Needs review" (where every question starts) or "Reviewed". Notes can be left with or without changing a check.
- If the answer changes after a review, the check stays "Reviewed" and shows up under "Changed since last review" until someone confirms it or sends it back. "Show what changed" compares the two versions. Only the answer text counts, not the question, synonyms, links or spacing.
- The screen doesn't edit questions, to keep it simple. It links to the normal editor.
- New: `includes/qa-review-cpt.php` in the post types plugin (storage), `src/qa-review/` in the blocks plugin (screen and button), `tests/smoke/qa-review.spec.js`.

**Decisions:**
- A dashboard screen, not a hidden page on the site: WordPress already requires a login there, search engines can't reach it, and it's never cached.
- Every save adds a hidden `qa_review` post instead of updating fields on the question. The staging scripts only notice changes to posts, so reviews kept in fields could be erased by a push without being listed first. It also keeps a history.
- "Not reviewed yet" and "Needs review" were planned as separate statuses and merged at Janet's request. A check nobody has touched has no name or date beside it.
- No new user role. Teammates also edit Q&As, so the built-in Editor role fits.
- Two people can review one question at once: only the checks a person changed are saved. If the answer was edited while they were reading, the save stops and keeps their note.
- On phones the toolbar hides the WordPress logo, and on small phones the comments and search icons, for people who have the button. Without that it wrapped onto a second row.

**Tested** in a browser with temporary local accounts, since removed: every filter and status, sorting, two people at once, an answer edited mid-review, access refused to subscribers and visitors, keyboard use, automated accessibility checks, and 320px and 390px wide screens. The automated tests only cover signed-out visitors, because they don't log in.

**On deploy:** update both plugins together. Once reviewing starts on staging, pull staging before working on Q&As locally, because a push replaces the reviews made there.

**Spanish boxes on the question page (same day):** Editors can now write a question's Spanish on the same page, without being given TranslatePress's editor, which would open the whole site to them. Each part of the question and answer has a box beside its English.
- It saves into TranslatePress's own storage, so its editor shows the same text. Rejected: a separate Spanish field, because the two could disagree.
- TranslatePress translates in parts, matched by their exact English, so rewording a paragraph leaves only that paragraph without Spanish. An empty box shows English.
- The site uses "Manual Translation Only", so TranslatePress doesn't know a question exists until someone opens it in its editor. Saving here adds it.
- Text with apostrophes, quotes or "&" is saved in two forms, because the server and the browser look it up differently.
- Saving Spanish doesn't mark it as reviewed. It adds "Edited the Spanish translation" to the history, which is also what makes the staging check notice it: TranslatePress's tables aren't checked.
- If two people edit the same box, or the English changes while someone is translating, the save stops and nothing typed is lost.
- Only text belonging to one question is included. Shared labels ("Recommended Reading/Watching") and chapter titles are translated once, in TranslatePress.
- Saving clears only the cached pages that list Q&As.
- New: `src/qa-entry-display/qa-entry-translations.php` (reading and saving) and `src/qa-review/spanish.php` (the boxes).

**Spanish search (same day):** the Learning Hub search only looked at English text and synonyms, although a comment in `learning-search.php` said otherwise. It now includes each question's Spanish.

**Fixed (same day):** the links heading on the review page skipped a level (h2 to h4).

**Tested** with temporary local accounts, questions and translations, since removed: Spanish shows on the first page, after "Next", in search and past the page cache; TranslatePress's editor shows the same text; Editors still can't open that editor.

## 2026-12-28 — Filter Q&As by topic

A "Filter by topic" button under the Learning Hub search box opens a list of topics to check off. All 208 questions are in, 10 per page and alphabetical, so parents could only page through or search.

- Nothing checked shows everything. Checking several shows questions in any of them. It narrows the list and the search results together.
- The rule both scripts use is in `src/shared/topic-filter.js`; the button and list come from `bitesmart_render_learning_search_topic_filter()`.
- It appears only where questions have two or more topics (Preschool, All Resources), never on the Guide page.
- Topic changed from typed-in tags to a fixed checkbox list, because typos would now be public. Only administrators can add, rename or delete topics. The 11 starting topics are created once per site. Topics are listed alphabetically.
- Janet split the proposed "Mealtimes, crying and walks": mealtimes joined Common high-risk situations; Crying and noise, and Walks, are their own topics.
- Rejected: a page per topic (more upkeep, can't combine topics), and everything checked at the start like the type filter (many clicks to see one topic).
- **After a Bite uses the topic (same day).** Janet felt a bite isn't a stage, and that parents whose child hasn't been bitten would skip a topic called "After a bite". The topic is now "Why dog bites matter". The page stays, for families who need help fast, and lists every question with that topic, so editors tick one thing. It has no filter button, since its questions all share the topic. The topic's slug stays `after-a-bite`; renaming the topic is safe, changing its slug empties the page. The After A Bite stage remains only as a choice in the search block's settings and was removed from the 10 questions.
- **Topics follow the search (same day).** During a search, only topics of the questions found are offered, with counts to match, all worked out in the browser. A topic already checked stays, even at 0, so it can be unchecked. If a search finds nothing and no topic is checked, the button hides too.
- Topic names stay in English on the Spanish pages for now (Janet's call).

**On deploy:** update both plugins together and clear the WP Super Cache page cache. The topics on each question are in the database, so they arrive with the database push.

## 2026-12-28 — Refresh only what a change affects

**Goal (Janet):** these pages are mostly static, and needless rebuilds would add up as traffic grows. An edit should show right away, but refresh only the lists and pages it can be seen in.

**How it works.** Two things are kept so that visits cost little:
- **Stored lists:** the finished cards for a list, kept in the database. Remaking one took about 0.3 to 0.4 seconds locally.
- **Saved pages:** WP Super Cache's copy of a whole page. Locally the Guide loads in 0.04 seconds from its copy and 1.5 to 2 without.

| What changed | Lists remade | Saved pages cleared |
|---|---|---|
| A question, its topics or stages, or a topic's name | Questions | Pages that show questions |
| A guide chapter | Guide and questions | Both (questions show chapter titles) |
| A citation, or a guide section's name | Guide | The Guide |
| A book | Books | Pages that show books (Books and Kids) |
| A coloring book, or a series name | Coloring books | Pages that show coloring books (Downloads) |
| Text in TranslatePress's editor | Guide and questions | Both (it can change text on any page) |
| Spanish on the Review Q&As screen | Questions | Spanish pages that show questions |
| A draft, or an episode or resource (not listed now) | None | None |

**What was wrong, and why it's done this way**
- **Edits could take 30 to 40 minutes to show.** WP Super Cache cleared only an edited question's own page, not the lists it appears in.
- **Only related pages are cleared, not the whole cache** (Janet's call), so the rest of the site isn't rebuilt.
- **Each list has its own version number.** All four used to share one, so editing a question also remade the Guide, book and coloring book lists.
- **The shared number was hiding gaps.** Coloring books, citations and section names had no refresh of their own, and only updated when something else was edited. They have one now; without it, the split would have left them old for up to a day.
- **Drafts are skipped.** Saving a draft, or just clicking "Add New", used to refresh the question lists.
- **It runs once, at the end of the request,** because the editor saves the answer and topics after WordPress announces the save. Sooner could store the old version again.
- **Pages are found by their blocks,** so new pages need no list to maintain.

All of it is in `src/learning-search/card-list-cache.php`, with this table at the top. It replaces code spread over several files. A new kind of content shown in a list needs a line in `bitesmart_card_lists_showing()`, and a new block that shows a list needs one in `bitesmart_card_lists_on_page()`.

**On deploy:** changes made directly in the database, including a database push, don't trigger any of this. Clear the WP Super Cache page cache by hand then.

## 2026-12-28 — Filter the Books page by age

**What it does and why:** parents can check who they want books for (1 to 12, Teens, Parents), choose "Search", and get one list of matches. This replaces the separate Younger and Older Children sections, which made them guess which one fit. Without filtering, they see For Children and two parents' lists (see "Changed on 2026-12-29" below).

- Books have a new Ages checklist in the editor sidebar (`_bitesmart_book_ages`). For children's books these are the ages it suits with a parent reading along; books written for adults have only Parents checked.
- New block `custom/books-filter`, which goes around the page's ordinary headings and lists.
- `younger_children` and `older_children` became one Audience value, `children`. Blocks and books still holding the old values keep working, so the code can go live before the content.
- New tests: `tests/smoke/books-filter.spec.js`.

**Decisions:**
- Filtering happens in the browser. Every book is already in the page, so it needs no requests, and the saved page is the same for everyone.
- Cards are moved into the results, not copied, so their buttons keep working.
- The block is marked `data-no-dynamic-translation`. On Spanish pages, TranslatePress otherwise blanked the moved cards for a moment and asked the server to translate them again on every use.

**Content changed on local (not in git):** ages for all 22 books, the 11 younger/older books set to Children, the Books and Kids pages, and the Learning Hub menu's Books submenu (one "Children" link instead of two). The menu wasn't in the original plan. Previous versions: `app/books-filter-backup-2026-12-28.json`.

**Changed on 2026-12-29, per Janet:** the first version had an All Ages (With Guidance) group and an "Also show books to read together" checkbox, which suggested the other children's books were for reading without a parent. Adults should always read along, so both are gone, with the "enjoy on their own" wording.
- Books written for adults are now in two lists: "For Parents: Can Be Shared With Kids" (picture-heavy; parents learn first, then teach their child) and "For Parents: Just for You" (too much text to teach kids from). Each has a paragraph saying so. They never come up for a child's age.
- Behind the scenes these are still the Audience values `all_ages` and `adult`, so no saved books or blocks had to change.
- Giving the shareable adult books children's ages was rejected: a 370-page book shouldn't come up for a 3 year old.
- Content on local: three books made for children moved from All Ages to Children, *Doggie Language* and *Canine Body Language* set to Parents only, and the Books page, Kids page and menu reworded. The section's link is now `#parents-shared`, not `#all-ages`. Previous versions: `app/parents-lists-backup-2026-12-29.json`.
- The filter is now a "Filter book suggestions by age" bar that starts closed, like the Learning Hub's "Filter by topic", for visitors who'd rather browse. "Show all books" moved next to the results, so closing the bar doesn't hide it.
- "Reset to all books", next to "Search", unchecks every age and brings back all books, like the Learning Hub's "Clear topics". "Search" with no age checked does the same.

**Known limit:** once a book has been saved as Children, a page still using the old Younger or Older lists no longer shows it. Update the content soon after the code goes live.

## 2026-12-28 — Count only the contact form as a completed form

**What it does and why:** the Plausible plugin counts a submit of any form as a "WP Form Completions" goal, so every use of the new Books filter would have been one. Checking this showed that it never counted the contact form at all: Forminator loads that form after the page, when Plausible has already looked for forms.

- `themes/twentytwentyfive-child/inc/analytics.php`: turns off only the plugin's form tracking (page views, downloads and our other events are unchanged) and sends the same goal when Forminator reports that a form was accepted. Rejected attempts aren't counted.
- This covers every Forminator form. The contact form is the only one now; a new one would count too.
- New tests in `tests/analytics/events.spec.js`, which never send a real message.

**Rejected:** stopping only the Books filter's submits from reaching Plausible. The next form would have had the same problem, and the contact form still wouldn't have counted.

## 2026-12-29 — Guide audio series

**What it does and why:** the Guide's videos also exist as MP3s, and the Guide page said "Audio series coming soon!". The video playlist now has a Watch / Listen switch. Both share the chapter list, language and current chapter, and listening moves on to the next chapter by itself. The switch appears once any chapter has an MP3 link, so this can go live before the files do.

- Guide chapters have MP3 link fields for each language and part (`_bitesmart_chapter_audio_by_lang`, `_bitesmart_chapter_audio_part2_by_lang`), in the Chapter Details panel. `bitesmart_guide_chapter_video_parts()` returns them.
- `src/shared/guide-audio.js` (new): the browser's own audio player. Nothing is downloaded before play. If a file fails, it says so and offers "Try again".
- Switching stops the other player and never starts playing by itself. A chapter without audio is left out while listening.
- The language dialog says "The audio will restart" while listening.
- Tests: five in `tests/smoke/guide-video-playlist.spec.js`, using silence instead of the real files. They skip on a site where no chapter has audio yet.

**Decisions:**
- The files go in the existing Cloudflare R2 bucket, under `guide-audio/`, with a second Worker (`bbs-audio`) to stream them. The existing `bbs-downloads` Worker ignores requests for part of a file, which iPhones need to play audio and every browser needs for skipping ahead. Janet chose a separate Worker, so the video downloads aren't touched. The Media Library was considered, but visitors are worldwide.
- One shared playlist instead of a second one below it, which would list every chapter twice.
- The list shows the video lengths while listening too, because the MP3s come from the same videos.

- Follow-up, the files: the `bbs-audio` Worker is live and all 36 MP3s are in R2. They were made from the MP4s at 128 kbps, and matched in volume because chapters differed by almost 10 decibels. Files are named by chapter title, so parents can tell what they downloaded. Every link was tested for streaming, skipping ahead and downloading.
- Local database: all 36 links are on the chapters, and "Audio series coming soon!" is gone from the Guide page. Previous version: `app/guide-page-backup-2026-12-29.html`.
- Local database, Guide page: a paragraph under "Watch or Listen to the Video Series" explains the switch. It is page content, so staging and production need it too, once the audio links are there. Previous version: `app/guide-page-backup-2026-12-29-before-intro.html`.
- Local database, Guide page: "Or directly read/watch below by chapter" is now "Or read, watch or listen below by chapter". Staging and production need it too.
- Follow-up, listening inside each chapter: an open chapter has the same Watch / Listen switch above its video, on the Guide page, in its search results and on the chapter's own page. A two-part chapter gets two audio players. The "Video" button reads "Video & Audio" there. Starting any Guide audio pauses the rest, and closing a chapter pauses its audio.
  - The switch and player are shared with the playlist: `src/guide-chapter-display/audio-player.php`, `src/shared/guide-audio.js` and `.css`.
  - A third "Audio" button beside Video and Text was rejected: visitors would have two controls to learn, and a video and an audio player could be open together, each needing its own language picker.
  - Stopping a chapter's video reloads it, so going back to Watch starts it from the beginning. The chapters don't load Vimeo's player script, which could pause it instead.
  - Tests: six in `tests/smoke/guide-format-toggle.spec.js`.
- Follow-up, Spanish chapter titles: TranslatePress (local) now has all 17, taken from the Spanish videos' title cards, plus "(Parte 1)" and "(Parte 2)" for Chapter 8. They were missing because "manual translation only" is on, so new text isn't picked up by itself. Saved by `app/guide-spanish-titles-2026-12-29.php` (outside git), which leaves titles that already have a reviewed translation alone. Staging and production need them too.
  - Fixed: on the Spanish page, a chapter's English title card showed the Spanish title. TranslatePress misses `data-no-translation` when a line break follows it, so it is now `data-no-translation=""`.
  - Fixed: Chapter 8's titles in the playlist couldn't be translated. TranslatePress skips a whole title when part of it comes from `__()`, so "Part 1" is now plain text.
- Follow-up, downloads: the Downloads page lists every chapter as a video or audio file, in a new "Guide Downloads" block under the Guide's "Text Version". It shows the Introduction, and "Show all chapters" opens the other 17 rows.
  - Video / Audio and EN / ES switches choose what each row's one button downloads. Four buttons per row (72 in all) was rejected as too much to scan, and separate audio and video lists would repeat every title. An always-open list was rejected because it makes the page long for people who don't need it.
  - Rows look like the episode downloads: yellow number box, "Chapter 1 · Video" (or "Audio", following the switch), then the title. The Introduction is "Chapter 0" here, because a label with only "Video" looked odd.
  - Nothing to enter: the files are worked out from each chapter's audio links (`src/guide-chapter-display/download-files.php`). The MP4s are in R2 under `guide-video/`, with the same names as the MP3s.
  - File sizes are looked up when a chapter is saved, like video lengths. A video is only offered once it has been found, so a chapter whose MP4 isn't uploaded yet has no broken link.
  - Plausible events: `guide-videos-downloaded-english`, `guide-videos-downloaded-spanish`, `guide-audio-downloaded-english`, `guide-audio-downloaded-spanish`.
  - Saving a chapter now also refreshes the Downloads page.
  - Tests: `tests/smoke/guide-downloads.spec.js`, one in `tests/analytics/events.spec.js`, and the files are part of the download link check.
  - Local database: the block is on the Downloads page. Previous version: `app/downloads-page-backup-2026-12-29.html`.
  - Local database: four buttons at the top of the Downloads page jump to Coloring Books, Paws To Prevent Series, Parents’ Guide and Articles. They are normal WordPress buttons, like the ones on the Kids page. Previous version: `app/downloads-page-backup-2026-12-29-before-jump-buttons.html`.
  - Local database: the "Download Episodes" heading is now "Download Paws To Prevent Episodes", to match its jump button. Previous version: `app/downloads-page-backup-2026-12-29-before-episodes-heading.html`.
- Follow-up, Spanish for the new text: the audio, playlist, language dialog and download labels, and the rest of the Downloads page, are translated in the local TranslatePress. Janet approved the wording. Saved by `app/guide-spanish-labels-2026-12-29.php`; TranslatePress tables before it: `app/translatepress-backup-2026-12-29.sql`. Two Spanish texts had stopped showing when the coloring books list moved from the page into code ("Libros para Colorear Descargables" and the line under it), and are back.
  - Still in English on the Spanish pages: the menu, the Guide page's introduction, section names and chapter text, and browser tab titles.
  - A database push to staging replaces its translations too, and the push script's list of edits doesn't show those.
- Follow-up, shorter Downloads page: the coloring books and the Paws To Prevent episodes show only the first one, with "Show all coloring books" / "Show all episodes" under it, like the Guide's chapters. Articles get the same button once there is a second one, with nothing to set up (`src/shared/download-card/show-more.php` and `.js`).
  - A link straight to a hidden download opens its list. The "Show More Books" script on the Books page wasn't reused, because it opens a list whenever a link points to its section, and the menu links to these sections.
  - The coloring book and episode analytics tests now open the lists first. New tests: `tests/smoke/download-lists.spec.js`.
  - Local database: a "Quick Access" heading and "Go straight to a section:" are above the jump buttons, like the Books page. Previous version: `app/downloads-page-backup-2026-12-29-before-quick-access.html`.
  - Local database: the "Paws To Prevent Series" jump button is now "Paws To Prevent Kid Series". Previous version: `app/downloads-page-backup-2026-12-29-before-kid-series.html`.
  - Local database: all of this text is in Spanish in TranslatePress, with wording Janet approved. Saved by `app/guide-spanish-labels-2026-12-29-part-2.php`. Staging and production need it too.
- Follow-up, downloads inside each chapter (2026-12-30): "Download this chapter" is under a chapter's video, on its own page, on the Guide page and in its search results. It has the chapter's video and audio in both languages, with file sizes. Chapter 8 has a set for each part.
  - All the files always show. One link that followed the Watch / Listen and language switches was considered, but people would have to switch to Listen to find the audio file.
  - Same files and sizes as the Downloads page (`download-files.php`), so there is nothing to enter. Same Plausible events too; filter by page to tell them apart.
  - Tests: `tests/smoke/guide-chapter-downloads.spec.js` and two in `tests/analytics/events.spec.js`. One chapter's files are part of the download link check.
  - Local database: "Descargar este capítulo:" is in TranslatePress, saved by `app/guide-spanish-labels-2026-12-30.php`. Staging and production need it too.
- Follow-up, Spanish chapter pages (2026-12-31): the heading, the video's title card and the Previous / Next links now show the chapter's Spanish title. No Spanish had to be added.
  - Heading and card: on a chapter's own page, TranslatePress puts a `<trp-post-container>` tag around `get_the_title()`, so the title didn't match its translation. `bitesmart_guide_chapter_title()` removes it.
  - Previous / Next: TranslatePress skips text that contains a label from `__()`, so the title is now looked up in code.
  - Test: `tests/smoke/guide-chapter-spanish-titles.spec.js`.
  - Local database: 14 labels on these pages ("Previous:", "Next:", "Download the full guide:" and so on) are in Spanish in TranslatePress, with wording Janet approved. Saved by `app/guide-spanish-labels-2026-12-31.php`. Staging and production need them too.
  - Still in English there: "Back to" with the guide's title, "Section I - Chapter 2", and the chapter text.

**Not verified:** a real iPhone (including playing with the screen locked), and the new fields in the editor.

**On deploy:** enter the links on each chapter, remove "Audio series coming soon!" from the Guide page, and translate the new text in TranslatePress ("Watch", "Listen", "Language:", "Video & Audio", "This audio didn’t load.", "Try again" and "The audio will restart in {language}."). Chapter lists are stored, so after deploying the code, save any chapter once (entering the links does this) to show the new controls. For the downloads: add the "Guide Downloads" block to the Downloads page, save every chapter once in the editor so file sizes are looked up (without that, only audio is offered), add the four Plausible goals, and translate the block's text.

## 2026-12-29 — Unpublish the Links page

**What it does and why:** "Helpful Links we recommend" (`/learning/links/`, page 3305) only had placeholder text, and links will be a later feature. In the local database it is now a draft, so visitors get a 404 and "Links" is gone from the Learning Center's navbar and footer. Previous version: `app/links-page-backup-2026-12-29.json`.

**Key decision:** the menus (2384 and 2738) were not edited. WordPress hides a menu item while the page it is tied to isn't published. Removing the items by hand was rejected, because they would have to be added again later.

**To bring it back:** add the content, publish the page and clear the WP Super Cache page cache. "Links" returns to both menus in the same place.

**On deploy:** staging and production need the page switched to Draft and the page cache cleared. Pushing the local database to staging brings the draft along.

## 2026-12-30 — Share buttons: button style, tooltips, and loading AddToAny only where it's used

**What it does and why:** the share row (Learning Center page and Guide chapters) ended in a plain underlined "View More" link, the icons had no quick explanation, and AddToAny contacted addtoany.com on every page of the site.
- The last button is now an outline button that says "More Options" ("Más opciones" in Spanish).
- Each icon shows its name right away on hover and on keyboard focus. Escape hides it. The names are the plugin's own, already translated by TranslatePress.
- Pages without share buttons no longer load anything from addtoany.com.

**Key decisions:**
- Keeping the plugin: its hosted script handles changes at each site. No plugin files were edited, so updates won't overwrite this.
- AddToAny runs its `A2A_SHARE_SAVE_services` filter each time it draws buttons, so `inc/addtoany.php` uses that to tell whether a page has them, and then loads the script in the footer. A list of pages was rejected (someone would have to keep it up to date), and so was looking for `[addtoany]` in the text (the plugin adds the chapters' buttons itself).
- The button reuses the `.block-toggle-btn.is-style-outline` classes, added by a content filter because the plugin has no setting for them.
- The Guide's citation tooltip script wasn't reused: it only loads with the Guide code and is tied to citation links.

**Tests:** `tests/smoke/share-buttons.spec.js`.

**Local database:** AddToAny's button text and its Spanish, saved by `app/share-button-text-2026-12-30.php`. Previous settings: `app/addtoany-options-backup-2026-12-30.txt`.

**On deploy:** staging and production need the button text changed in Settings > AddToAny, "Más opciones" added in TranslatePress, and the page cache cleared (cached pages keep the old script until then).

**Noticed along the way:** the "BUTTON SYSTEM" section was in `style.css` twice, and the Learning Center page scrolled sideways on phones. Both fixed separately, see 2026-12-31.

## 2026-12-31 — Stop the Learning Center and Kids pages scrolling sideways on phones

**What it does and why:** on a 360px wide phone the Learning Center page was 95px wider than the screen and the Kids page 47px, with text squeezed into strips 70 to 110px wide. Rows with a picture beside a paragraph never wrap, and the pictures were set not to shrink. Below 782px these rows now stack, picture first, like the homepage's.

**Key decisions:**
- A theme rule (`style.css`, "Picture beside text") rather than the editor's per-row phone settings, which the homepage uses: it deploys with the code, needs no page edits on each site, and covers new rows. It is written to be weak, so a phone layout chosen in the editor still wins. The homepage's layout is unchanged.
- 781px, where WordPress stacks its own Columns, rather than phones only: just above phone size the text was still under 200px wide.

**Tests:** `tests/smoke/phone-width.spec.js` checks that no main page scrolls sideways at 360px.

**On deploy:** clear the page cache.

## 2026-12-31 — Remove the duplicated button styles, and add a check for duplicates

**What it does and why:** the "BUTTON SYSTEM" section was in `style.css` twice, so most edits to the first copy did nothing. The first copy is gone (about 6.5 KB, a quarter of the file).

**Root cause:** `789b8cd` (2026-03-13), which introduced the section, already had it twice, line for line, with the second copy starting on the same line as the first one's last bracket. So it was pasted twice, not caused by a merge or a build. It looked fine because the later copy wins, and nothing checked for repeats.

**Key decisions:**
- Kept the second copy: it was the one in effect, and `f93dc0a` had only fixed the focus ring on dark backgrounds there.
- `pnpm lint:css` (in the theme) looks for the same selector written twice, using the stylelint that `@wordpress/scripts` already installs. The full WordPress rules were rejected for now: 63 reports in `style.css`, mostly unrelated.
- Follow-up: GitHub runs the same check on pull requests to `main` that change the theme's CSS, as warnings that never block a merge (`.github/workflows/css-check.yml`).
  - It is a separate workflow because `playwright.yml` is the merge gate and the production deploy.
  - It runs only stylelint, at the version in the theme's lockfile. Installing all of the theme's packages was rejected: 1,400 packages for one rule, and pnpm 9 (used on GitHub) refuses the theme's `pnpm-workspace.yaml`.
  - The steps were tested locally with clean, duplicated and broken CSS and a missing config. Not yet run on GitHub.
- One repeat in the button section is on purpose and marked as such. One in `navbar.css` was folded into the rule it repeated.

**Checked:** 403 buttons on 10 pages, in normal, hover, focus and pressed states, and the phone and desktop menus, are the same before and after.

**On deploy:** nothing beyond clearing the page cache.

## 2026-12-31 — Remove the child theme's unused build step

**What it does and why:** WordPress loads the theme's `style.css` and `css/*.css` directly and never used its `build/` folder, but the README said to run `pnpm run build` after CSS changes. The folder had also fallen behind the real CSS. Removed `build/`, `src/` (one-line files that only imported the CSS), `webpack.config.js` and the `build`/`start` scripts.

**Background:** the build was added in March (`404a806`) only to generate a version number for each stylesheet. That number didn't change on CSS-only edits, so `c64f47d` (2026-08-25) replaced it with `get_css_version()`, leaving the build with no purpose.

**Key decisions:**
- Kept `package.json`, `@wordpress/scripts` and the lockfile: `pnpm lint:css` uses them, and the GitHub CSS check reads its stylelint version from the lockfile.
- Rejected loading the compiled CSS instead: a build to remember on every edit, for a small minification gain.
- The explanation is at the top of the theme's `functions.php`, with shorter versions in the README and `package.json`.
- The custom blocks plugin is unchanged and still needs its build.

**On deploy:** nothing beyond clearing the page cache.

## 2026-12-31 — Move the book cards' details button below the details

**What it does and why:** in the book lists, the button that opens a book's description and excerpt was at the top right beside the title, labelled "Show more"/"Show less". It wasn't clear what it opened, and it was easy to confuse with "Show More Books". It is now "Show details"/"Hide details", centered below the text it opens and above "Where to Buy".

**Key decisions:**
- Below the details rather than above them (Janet's idea): "Hide details" is where the reader finishes, and the site's Read More buttons already work this way. Closing already scrolled back to the top of the card.
- Keyboard and screen reader users had to move back from the button to reach the opened text, as with Read More. Fixed the same day, in the next entry.
- Books placed one at a time on other pages don't have this button and are unchanged.

**Tests:** `read-more.spec.js` now checks the labels, that the button is centered, and that it sits below the open details.

**On deploy:** clear the page cache, and translate "Show details" and "Hide details" in TranslatePress. The Spanish page shows them in English until then.

## 2026-12-31 — Make the open/close buttons easier with a keyboard or screen reader

**What it does and why:** Read More, "Show More Books" and the book details buttons sit below the text they open. Focus stayed on the button, so keyboard and screen reader users had to go backwards to find the text they had just opened. All of these share `read-more.js`, so the fix is there and covers every page that uses it.
- **Opening** moves focus to the start of the new text, or to the first new card. Tab then leads through it and back to the button.
- **Closing** puts focus on the button. Safari doesn't focus a button when it's clicked, so focus could be left inside the hidden text.
- **Button names:** every book's button was announced as just "Show details", which doesn't help in a list of buttons. Screen readers now also hear the book's title.
- **Book cards are named by their title**, so a screen reader says which book "Show More Books" landed on.
- **Episode cards are named by their titles too**, on the Kids page. For episodes that aren't funded yet, the name is added when the page is shown: changing the saved block would make the editor report every existing card as invalid.
- **Reduced motion:** closing jumps back to the top of the block instead of gliding, for people who have asked their device for less motion.

**Key decisions:**
- Rejected putting the button before the text in the HTML and moving it down with CSS: the keyboard order would no longer match the screen.
- Mouse users see no difference: no outline and no scrolling when something opens.
- A link straight to a book or section still opens it, but doesn't move focus into it, because the visitor didn't press a button.
- For keyboard users only, the text is scrolled into view if it opens at the bottom of the window. Found on the Legal page while checking.
- Rules for new blocks that use the script are in the README, under "Shared scripts". Its tables said the script loads only on News and Legal; it loads on every page.

**Tests:** `read-more.spec.js`, "keyboard focus".

**Not done:** listening with a real screen reader such as NVDA. The tests check where focus goes and what the buttons are called, not how it sounds.

**On deploy:** clear the page cache.

## 2026-12-31 — Fix the bio buttons and hidden episode status for keyboards and screen readers

**What it does and why:** found while looking for more accessibility improvements after the entry above.
- **Bio cards (Team and Advisors):** "Read Full Biography" and "Collapse Biography" each hide themselves when used, and keyboard focus was lost with them, sending people back to the top of the page. Opening now moves focus to the start of the bio, and closing moves it back to the button.
- The bio buttons now tell screen readers whether the bio is open and whose it is. They are also 28px tall instead of 20px, over the 24px minimum in WCAG 2.2, with the text in the same place.
- **Episodes that aren't ready (Kids page):** "Awaiting Development" and "In Development" were hidden from screen readers along with the icon beside them, so those visitors weren't told the episode can't be watched yet. Now only the icon is hidden.

**Key decisions:**
- The focus code moved out of `read-more.js` into `src/shared/open-close-focus.js`, which both scripts use, rather than being copied.
- Kept the bio cards' two buttons: swapping to one would change how the card looks for no extra benefit.
- The episode status is fixed when the page is shown, not in the saved block, for the same reason as the card names above.

**Tests:** new `tests/smoke/bio-card.spec.js`; the episode card test in `read-more.spec.js` also checks the status.

**Not done yet (ideas):** chapter names on the Guide's repeated "Watch"/"Listen"/"EN"/"ES" buttons, clearer names for "View Larger Image", "Show More Books" and the News page's "Read More", and "(opens in new tab)" on links that do.

**On deploy:** clear the page cache.
