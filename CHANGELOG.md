# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Fixed

- A public post that is made private, draft or pending, given a password,
  trashed or deleted now has its cached pages purged (permalink, comment
  pages, comments feed), with the reason `post_withdrawn`. Before, nothing
  listened for the change, and afterwards the purge set of a non-public
  post is empty, so the cached copy kept showing the post and its comments
  until the cache TTL. The set is built just before the change, while the
  post is still public; a trashed post is caught before core renames its
  slug (#16).
- README: the Composer install now works while the Packagist listing is
  pending. It adds the GitHub repository as a `vcs` source with
  `"no-api": true`, so no GitHub token is needed, and gives the steps that
  put the plugin in the site's `mu-plugins/` folder rather than `vendor/`:
  allowing and requiring `composer/installers`, `installer-paths` when
  `composer.json` is not in the WordPress root, and copying the shipped
  loader, without which WordPress does not load a must-use plugin from a
  subfolder (#7).
- Block notes (WordPress 6.9 and later, comments of type `note`) no longer
  queue a purge. Core inserts them approved, so every note added, edited or
  trashed on a published post purged its URLs for nothing. The
  `comments_through_cache_should_purge` filter now receives `false` for a
  note and can still override it (#5).

## [0.1.0] - 2026-11-14

### Added

- Commenter cookie for anonymous readers who did not tick the consent box, so
  a held comment survives a refresh and the reader bypasses the page cache.
  Email cookie only by default, one day lifetime, clamped to 5 minutes to 30
  days.
- Early expiry: the cookie is cleared once the reader has no held comments
  left on the site. A cookie set by the reader's consent is never touched.
- `Cache-Control: private, no-store, max-age=0` and `X-Accel-Expires: 0` on
  the post-comment redirect URL.
- "Your comment is held" notice above the comment form, and the
  `comments_through_cache_held_notice()` template function.
- Targeted purge of the article, its comment pages and its comments feed on
  approve, unapprove, spam, trash, restore, delete and edit. Queued per post,
  merged into one call per purger at shutdown, origin before edge,
  time-boxed.
- Purgers: action (default), http (purge endpoint), file (nginx cache files)
  and cloudflare (purge by URL in batches of 30). Each can be turned off
  through a filter.
- WP-CLI commands `check`, `purge` and `config`.
- Site Health test, debug headers, and example nginx, Varnish and Cloudflare
  rules.

[Unreleased]: https://github.com/IndianOpinion/comments-through-cache/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/IndianOpinion/comments-through-cache/releases/tag/v0.1.0
