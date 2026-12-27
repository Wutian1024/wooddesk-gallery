# WoodDesk Gallery

一个独立于主题的 WordPress 摄影档案插件。每张照片使用独立记录，关联 WordPress 媒体库图片，支持 EXIF、摄影标签、设备预设和 FooGallery 导入。

## 安装与使用

1. 使用 WordPress 6.2 或更新版本、PHP 7.4 或更新版本，以及 WordPress 支持的 MySQL 或 MariaDB 数据库。
2. 在「插件 → 安装插件 → 上传插件」上传 `wooddesk-gallery` 安装包，然后启用插件。升级时用新版替换原插件。
3. 打开「照片 → 照片管理」，拖入图片、选择本地文件或从媒体库选取。上传结果和逐张编辑入口会显示在上传区下方。
4. 在「照片 → 展示设置」创建画廊草稿，或绑定现有页面。使用「前台预览」检查样式，再发布页面。
5. 可在区块编辑器中搜索「摄影画廊」，选择完整画廊或近期照片。原有 `[wooddesk_gallery]` 短代码和 `/photos/` 照片归档仍可使用。

开启「自动接入空页面」后，发布一个别名为 `photo-gallery` 的空白顶级页面，即可在首次接入时将它设为摄影画廊。页面在编辑器内保存原生区块，标题与别名可自行修改。

## 版本记录

Version 1.8.0 adds admin-only appearance settings under **照片 → 外观设置**. Administrators can preview and save the management grid columns, thumbnail ratio and fit, card spacing and corners, and primary button color. The default settings follow the existing admin layout. Public galleries continue to render with the existing frontend styles.

Version 1.7.0 adds display settings, one-click draft creation, page binding and preview, plus an optional shortcut for a blank `photo-gallery` page. The new photography gallery block has full and recent views with neutral visitor-facing copy.

Version 1.6.12 keeps the Photos menu expanded and Photography Tags selected on both tag screens. Photo Management now includes the upload area. Legacy Add Photos and bulk-add links redirect to Photo Management.

Version 1.6.11 sorts the photo archive by capture time within each date. Use the Capture Time Index page to rebuild or check the index for existing photos.

Version 1.6.10 supports multiple included photography tags (match any) plus excluded tags (reject any), combined with AND. Legacy single-tag URLs and checkbox arrays remain supported; exclusions take precedence on conflicting input.

Version 1.6.9 shows assigned photography tags as wrapping chips below each admin photo card location and above its edit/delete actions. Empty tag lists add no placeholder; normal list reloads after edits and bulk changes update the displayed tags.

Version 1.6.8 adds Draft to the photo bulk operation menu and removes the Restore menu entry. Bulk drafting checks edit permission for every selected photo and changes only publication status. Existing trash-card recovery remains available.

Version 1.6.7 makes bulk tag selection a permanently visible module beside bulk location and equipment settings, with its own apply button. No operation dropdown switch is needed; tag modes and optional new names live in this module.

Version 1.6.6 adds a searchable, refreshable multi-checkbox picker for existing photography tags in bulk actions. Selected taxonomy term IDs are validated before any photo changes; append/replace and optional new tag names are supported. Empty selections are rejected to prevent accidental clearing.

Version 1.6.5 stops automatically recreating equipment-name rules from discovered EXIF values on every page load. The table now contains saved/manual rules only; missing devices can be explicitly imported from photos. Removing rules and saving, including an empty ruleset, persists across reloads. Existing canonical names, aliases, merge behavior and original photo metadata are preserved.

Version 1.6.4 bridges large Gallery uploads to Big File Uploads in chunks of at most 4 MiB (bounded by PHP limits), then creates the photo record using the uploaded attachment. Gallery nonces, upload/edit permissions, image types, chunk order and sizes are verified; temporary names isolate concurrent uploads while final filenames stay original. Existing folder routing and publication behavior remain. GD memory is estimated from pixel count, source bytes and request overhead, raising only image requests as needed up to 1 GiB; oversized images are rejected with a clear message. Original image bytes are retained.

Version 1.6.2 raises the memory allowance to at least 512 MB for authorized Gallery upload requests only, preserving higher or unlimited limits. This prevents GD thumbnail generation from exhausting the 256 MB default on large-pixel JPEGs. Original files, EXIF and WordPress image sizing remain unchanged. Non-JSON upload errors now include the HTTP status and distinguish server processing errors from file-size rejection.

Version 1.1.7 finds the mapped 摄影画廊 destination across all companion hierarchy levels, preserving automatic filing when that folder is moved below another folder.

Version 1.1.6 routes new local uploads from the Gallery workspace into the existing Real Media Library root folder 摄影画廊 (creates it if absent). When WoodDesk Media Folders is active, the same destination is mapped there as well. Folder preparation errors stop the upload; placement failures remove only the newly uploaded attachment and show an error. Media Library selection and FooGallery import retain their existing folder assignments. This is virtual classification; original image URLs stay unchanged. Gallery remains usable without a folder plugin.

Version 1.1.3 fixes a spurious photo_id error on normal management/add page loads: wp_localize_script turns numeric zero into string "0", so the admin script now validates a positive integer before opening a deep-linked photo editor. Invalid IDs never send edit requests; valid deep links and permissions remain supported. The admin JavaScript cache version is updated.

Version 1.1.2 also accepts PHP's `UndefinedTag:0xA434` name for the standard EXIF LensModel tag. The named `LensModel` field takes priority; the numeric alias is used only when the named field is missing or empty. The actual EXIF field name is included in reread diagnostics. Existing nonempty lens values are preserved. No lens names are hardcoded.

Version 1.1.1 reads the WordPress-preserved original (`wp_get_original_image_path`) for lens and ExposureTime, using EXIF LensModel first, then XMP exifEX:LensModel / aux:Lens. LensInfo, camera models and focal lengths are never used to guess a lens. `_wdg_lens` remains the query/filter field. New uploads and legacy import call the same reader; existing records have a Save and Reread EXIF button that fills empty fields and preserves nonempty manual values. Raw exposure fractions and source fields are retained in `_wdg_source_exif` / `_wdg_exif_source`; manual corrections remain in `_wdg_exif_overrides`. Backend and frontend share one shutter formatter. Fractional or decimal seconds are accepted; zero denominators are rejected. Missing/zero numeric metadata stays blank.

Editing sends an explicit photo_id independently from the attachment ID. Type/permission failures now identify the record and distinguish an attachment ID error from an expired nonce. Admin asset versions are bumped to invalidate stale scripts.

This plugin owns the portable `wd_photo` post type and `wd_photo_tag` taxonomy. A photo is one post linked to one WordPress image attachment by `_wdg_attachment_id`. Optional manual metadata is stored in `_wdg_taken_at`, `_wdg_camera`, and `_wdg_lens`; empty values remain empty. WordPress attachment `image_meta` supplies available EXIF values.

Version 1.1 provides **照片 → 照片管理** as a paginated thumbnail workspace with title/description search and status/tag filters. Select items for batch publishing, appending/replacing tags, permanently deleting photos with their image attachments, or restoring legacy trash. Deletion is explicit and confirms that originals and generated sizes are removed. Existing trash is never purged automatically.

**照片 → 照片管理** accepts drag/drop, multiple local files and Media Library selection. Each file has its own upload progress and success/failure state. New photo records are published after initialization for users with publish permission. Other uploaders submit pending records. Existing selected records keep their current status. The editor panel displays a large preview, title, description, date, camera, lens, tags, publication status and an allowlisted set of EXIF values. Manual EXIF corrections live in `_wdg_exif_overrides`. Legacy Add New, Edit and bulk-add URLs redirect to this workspace.

Use **照片 → FooGallery 导入** to preview and import legacy images. The importer reads only published `foogallery` records and their `foogallery_attachments` ID lists. It preserves source galleries and attachments, skips any attachment already linked to a `wd_photo`, and stores the source gallery ID for traceability. Imported records appear in the same management grid.

The `[wooddesk_gallery]` shortcode renders the filterable photo archive. The `wd_photo` post type also has a WordPress archive at `/photos/`.

Archive filtering and pagination use a bounded `WP_Query` on the server, including keyword matching across titles/content, camera/lens metadata and tag names. Only the selected page (12, 24 or 48 photos) is rendered. Facets use DISTINCT metadata values and do not instantiate all photo posts. The `[wooddesk_gallery_home]` shortcode queries at most three photos for the selected year.

Import and bulk creation share a MySQL/MariaDB advisory lock to serialize the check/create sequence. Duplicate checks include every registered post status, including trash, drafts and private records. The importer can read legacy FooGallery database records even when FooGallery is inactive. There are no automatic deactivation/uninstall deletion routines; photo records and original media attachments remain.


## 1.2.0 设备预设

在“照片 → 设备预设”维护相机或镜头及关联 EXIF 默认值。选择预设会补齐空项；“应用预设”可覆盖预设中填写的字段。手动输入及原有拍摄参数继续保留，修改保存到照片记录，不更改原始附件。默认提供 Helios-44-2：58 mm、f/2.0。可删除全部预设；设置页只允许管理员保存，并检查 nonce 和版本冲突。


## 1.4.0 发布与删除

新上传或从媒体库新建的照片在元信息初始化后默认发布（无发布权限则待审核）。卡片、编辑窗口、批量操作统一使用“永久删除（含媒体文件）”；删除通过 WordPress 原生附件 API 清理原图、缩略图和媒体元数据，再删除照片记录，执行前检查全部照片与附件权限。多个照片引用同一附件时需一并选择，避免遗留失效记录。历史回收站保留恢复入口，不进行自动清空。


## 1.5.0 设备名称与合并

在“照片 → 设备名称与合并”维护相机、镜头的前端显示名称及 EXIF 别名。支持同类型设备勾选合并，历史照片和新上传照片即时按规则显示、筛选和搜索，原始 EXIF、照片字段及设备参数预设不变。删除规则可恢复原名；并发编辑通过版本校验防止覆盖。


## 1.6.0 批量设备预设

照片管理列表新增“批量设置设备预设”。可只选相机、只选镜头，或同时应用；所选型号会替换照片中的对应型号。EXIF 默认只补齐空值/零值，也可明确选择覆盖模式。未选设备、预设未填写的参数、照片标题、日期、省市、标签、状态和附件元信息保持不变；同时选择时，冲突参数以镜头预设为准。一次最多 100 张，先校验全部照片及权限；使用服务端已保存的预设，校验预设版本，过期或类型错误会在写入前拒绝。操作仅写照片记录的设备和 EXIF 修正值，不改写原图。

## 1.6.1 卡片参数检查

照片管理卡片右下角展示相机型号、镜头型号、参数三项检查，完整为黑色 √，缺失为红色 ×。参数仅检查光圈、快门、焦距和 ISO，四项均为有效正数才完整（快门支持正分数或秒数）。空值、零值及无效数值视为缺失；不要求版权与署名。检查使用与编辑窗口相同的有效值，包含原始 EXIF、自动读取和手动修正。参数行悬停可查看缺失项，单张保存、批量预设应用、重新读取及翻页后随卡片刷新自动重算；不写入照片数据。
