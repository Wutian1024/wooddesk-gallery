# Gallery 1.1.0 admin workspace checks

Implemented a dedicated management grid, add/upload page, edit dialog and bulk actions while preserving wd_photo and existing frontend shortcodes. Edit/new/list legacy URLs redirect into this interface. New uploads create draft photo records; FooGallery migration keeps its existing import policy and opens the same grid afterward.

Actual checks performed during development:

- Node.js syntax check passed for admin-ui.js and the retained legacy admin.js, supplied through stdin to avoid Node's UNC package resolution issue.
- A source consistency check found all 25 DOM IDs referenced by admin-ui.js in admin-view.php. This is a static consistency check, not a browser test.
- Source review covered AJAX nonces, edit/upload/publish permissions, per-photo edit/delete permissions, draft creation, explicit EXIF allowlist, duplicate attachment detection, trash without deleting attachments, and 24-photo server-side pagination.
- PHP CLI was not available. PHP lint was not run and no PHP syntax pass is claimed.

Not run: plugin activation, WordPress AJAX/database actions, actual uploads, EXIF reading with real media, browser rendering, keyboard/dialog interaction, batch publish/tag/trash/restore, FooGallery migration and frontend regression tests. No site data was imported or modified.

The distribution ZIP is generated with explicit forward-slash entry names and verified by reading every entry back and comparing its bytes with the source files. Packaging results are reported separately.
