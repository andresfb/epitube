# Moving Epicurus Tube to Laravel Go

Research notes from 2026-12-16. Laravel Go is moving fast, so **re-check every version number and gap below before acting on it.**

## Decision

- **Wait for Laravel Go v1.0** before porting the core app.
- **Before that, move `Feed` off MongoDB** while still on PHP (see "Pre-migration work" below). MongoDB is the one dependency with no Laravel Go path.

## Laravel Go status (as of 2026-12-16)

- The first beta came out 2026-12-02, from Taylor Otwell, one day after Laravel Rust. In two weeks it went from v0.1.0 to `go.laravel.com v0.4.0`.
- Official statement: "Releases before 1.0 may include breaking changes to APIs and configuration." No 1.0 date has been announced.
- It needs Go 1.27+, Node LTS, and Git. Install: `laravel new example-app --go`.
- It is MIT licensed and built on Go's standard `net/http`.
- Links:
  - Docs: https://laravel.com/go/docs
  - Framework repo: https://github.com/laravel/go-framework
  - App template: https://github.com/laravel/go
- There is no migration tooling or guide for moving from PHP Laravel. The community advice is to move one service at a time.

### Features relevant to this app

- **Databases:** PostgreSQL (the default, set in `bootstrap/app.go`), MySQL, SQLite, and MariaDB through the mysql driver. **No MongoDB.**
- **Queues:** database, Redis, or SQS. It also has durable workflows and a scheduler.
- **Cache:** memory, database, or Redis.
- **Storage:** local disks or S3-compatible.
- **Frontend:** Inertia (React/Vue/Svelte), or Go `html/template`. The FAQ pairs `html/template` with HTMX, which suits our htmx + Alpine setup. There is **no Livewire/Volt and no Blade**.
- **Testing:** `go test` with Laravel-style helpers, for example `client.ActingAs(&user).Get(...).AssertOK()`, and a fresh database per test.
- **Other:** auth, policies, validation on structs, mail, notifications, a Reverb-style WebSocket server written in Go.

## Package mapping

| Used here (PHP) | Laravel Go equivalent | Notes |
|---|---|---|
| spatie/laravel-medialibrary | `spatie/laravel-medialibrary-go` (v0.1.4) | Collections, queued conversions, and responsive images, plus signed srcsets in v0.1.4. Needs ImageMagick 7. **Video support is unverified.** The README points to `docs/requirements.md` for video dependencies, which I did not read. |
| spatie/laravel-tags | `spatie/laravel-tags-go` (v0.1.3) | Tag types, translations, and sorting. |
| spatie/laravel-sluggable | `spatie/laravel-sluggable-go` | Not inspected. |
| spatie/laravel-query-builder | `spatie/laravel-query-builder-go` | Not inspected. |
| spatie/laravel-data | none | Probably not needed: Go structs with validation rules can replace the DTOs. |
| laravel/scout + Meilisearch | **none** | Call the Meilisearch Go client directly. (`spatie/laravel-site-search-go` crawls sites, which doesn't fit here.) |
| mongodb/laravel-mongodb | **none** | Move `Feed` to SQL first. |
| laravel/horizon | **none found** | |
| pbmedia/laravel-ffmpeg | none | Shell out to `ffmpeg` from Go. The transcodes and the 360p/180p webm/mp4 previews are custom work either way. |
| Livewire Volt | none | Use `html/template` + htmx. |

The Spatie Go packages are listed at https://spatie.be/open-source/packages?language=Go. All of them are v0.1.x and pinned to Go 1.27 / `go.laravel.com v0.4.0`.

## Pre-migration work (doable now, on PHP)

### Move `Feed` off MongoDB

`app/Models/Tube/Feed.php` is a denormalized cache of `Content`, and it **can be rebuilt at any time** with `RecreateFeedCommand`. Here is how it is used:

- Queries filter and sort on scalar fields only: `active`, `published`, `order`, `length`, `added_at`.
- It uses `whereIn` on `id` and `slug`, and `inRandomOrder()`.
- The array fields (`tags`, `tag_slugs`, `videos`, `previews`, `thumbnails`, `related`) are stored and read back whole. Nothing queries inside them.

So no document-database features are needed. A plain table with JSON columns works.

**Options:**

1. **Recommended: put `feeds` in the existing MySQL** with `json` columns. This removes a whole service.
2. Move the whole app to PostgreSQL. That matches Laravel Go's default, but it is a bigger job and could wait for the Go rebuild. Moving *only* `Feed` to PostgreSQL would just swap Mongo for a second database server.

**Steps:**

1. Write a migration for `feeds`:
   - `id`: unsigned bigint PK, not auto-increment, because it mirrors `Content.id`.
   - `slug`: unique.
   - The scalar columns.
   - `json` columns for the array fields.
2. In `Feed`:
   - Extend `Illuminate\Database\Eloquent\Model`.
   - Remove `$connection = 'mongodb'`.
   - Set `$incrementing = false`.
   - Keep the casts.
3. Run `RecreateFeedCommand`, then re-import the Scout index (`epitube_feed_index`).
4. Watch for Mongo driver quirks, such as `chunk()` in `SyncFeedRecordsService` and date casting.
5. Remove `mongodb/laravel-mongodb` and the `mongodb` connection in `config/database.php`. This changes dependencies, so **get the user's approval first.**

### Other prep ideas

- The best first piece to port is the transcode and preview pipeline (`TranscodeVideoJob` + preview generation) as a standalone Go worker. It is CPU-bound, mostly calls ffmpeg, and can share the Redis queue and MySQL with the PHP app.

## When revisiting

1. Check whether Laravel Go has reached 1.0, and what its current version is.
2. Re-check the Spatie Go package versions, and whether medialibrary-go supports video.
3. Look for new Scout/Meilisearch, Horizon, or MongoDB support.
4. Check whether the `Feed` MongoDB migration has been done yet: look at `Feed`'s base class.
