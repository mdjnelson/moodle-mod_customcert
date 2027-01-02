# Changelog

All notable changes to this project will be documented in this file.

Note - All hash comments refer to the issue number. Eg. #169 refers to https://github.com/mdjnelson/moodle-mod_customcert/issues/169.

## [6.0] - [Unreleased]

### Added

- Added an Elements panel to the reposition elements page. Elements can be selected from the panel
  or the page preview, and the selected element is edited with a separate Edit element button
  instead of opening the editor on click (#1262).
- Added X and Y position fields for the selected element on the reposition elements page. Dragging,
  arrow keys and typed positions now keep elements within the page margins in the same way, with a
  message when a move is limited or a value is rejected (#1263).
- Added zoom controls to the reposition elements page: zoom in and out, 100% and Fit to width, with the
  page fitted to the available width by default. Zooming only changes the display; dragging, arrow keys and
  saved positions are unchanged. The position fields now sit under the Elements list, above the page preview
  on narrow screens, and stay in place with disabled fields until an element is selected (#1264).
- The reposition elements page now shows Unsaved changes, Saving and Saved states. Save and continue saves
  without reloading the page, so the selection, zoom and scroll position are kept. Failed saves keep the
  changes so they can be retried, and Cancel or leaving the page asks before discarding unsaved
  positions (#1265).
- Added Undo and Redo to the reposition elements page, with Ctrl or Cmd+Z and Ctrl or Cmd+Shift+Z (or
  Ctrl+Y). Each completed drag, arrow key nudge or typed position is one step. Saving clears the history, and
  positions saved from the Edit element form cannot be undone (#1266).
- Added an Add element action to the Elements panel of the reposition elements page. Choose an element type and
  complete the usual element form to add it to the page, including an empty page, without leaving the editor.
  The new element is saved straight away and selected, unsaved position changes, zoom and scroll are kept, and
  Cancel or Undo does not remove it (#1274).
- Added optional site-wide and per-activity email subjects and messages, set separately for students and for
  teachers and other recipients, with the placeholders `{USER_FULL_NAME}`, `{CERTIFICATE_NAME}`,
  `{COURSE_FULL_NAME}`, `{COURSE_SHORT_NAME}` and `{CERTIFICATE_LINK}`. A value set for the activity (needs the new
  `mod/customcert:manageemailmessages` capability) is used before the site-wide value, which is used before
  the existing language strings, so emails are unchanged when nothing is set (#1303).
- Added a Code generation method setting to each certificate activity. The site setting is now the default for
  new certificates, and existing certificates keep the method in use on upgrade. New codes use the certificate's
  method whether or not it has a Code element, and codes already issued are unchanged (#1293).
- Code generation methods are now `customcertcode` subplugins, found in the `code` directory, so other plugins can add
  their own. The two existing methods are bundled as subplugins and issue the same codes as before, and a new bundled
  method adds a configurable prefix, suffix and number of random characters, with site-wide defaults and settings
  for each certificate. The site setting and the Code generation method of each certificate list the installed
  generators, and the generator's own settings are shown while it is selected. A generator only proposes a code: the
  certificate still checks that it is valid, unused and short enough for verification, and previews never change
  anything a generator stores. Codes are used on the public verification page, so predictable codes, such as
  sequential ones, can expose who certificates were issued to, and the setting advises choosing a method that is hard
  to guess. Certificates are never issued with settings that are not valid, and the settings page
  warns when certificates use a generator that is not installed. See `docs/code_generator_authoring.md`. This is only
  available on the main branch (Moodle 6.0) (#682).

### Changed

- The code generation method of each certificate and the site default are now stored as the name of a code
  generator, with its settings. Upgrading keeps the method every certificate and the site default were using, so
  codes are issued as before, and codes already issued are unchanged and still verify when a generator is not
  installed. A certificate whose generator is not installed uses the site default and keeps its selection, and a
  backup that is restored on a site without the generator uses the site default, with that generator's default
  settings stored with the restored certificate (#682).
- `certificate_issue_service::issue_certificate()` now throws a `coding_exception` when it is called inside a
  database transaction, instead of possibly creating duplicate codes or issues, as it has always required (#682).
- Upgrade note for plugins with their own elements: `certificate_issue_service::generate_code()` keeps its meaning, a
  code that is unused, and now calls the code generator of the certificate as an issue does. An element that calls it
  to show a sample in a preview must call `certificate_issue_service::generate_preview_code()` instead, as the Code
  element does, or a code generator that keeps a counter, such as a sequential one, is advanced by every preview
  (#682).
- Refined the layout of the reposition elements page. On wide screens the Elements list, the page and the Position
  panel sit side by side, and the Edit element button is in the Position panel with the selected element's name,
  X and Y, and reference point. Elements are added with an Add element button that opens a list of element types.
  Undo, Redo, zoom and a Show margin guides switch (shown only when the page has a left or right margin) are in a
  toolbar separate from the save actions. Zoom is one dropdown between the zoom out and zoom in buttons, with Fit to
  page, Fit to width and fixed zoom levels. The Position panel explains how X and Y are measured and shows the
  reference point on a small page diagram. The reference point marker of an element shows when it is selected,
  hovered or focused. The page preview now shows the Border element, in its colour and width as the PDF draws it.
  Arrow keys move the selected element wherever focus is in the editor, and Escape clears the selection (#1304).
- Redesigned the certificate verification page. It now has a clear heading and instructions, a labelled
  certificate code field, and shows the outcome with an icon before the details of each matching certificate in a
  separate card. Cards show whether the certificate is not expired, expires soon, has expired, or has an expiry date
  that is unavailable, so an authentic certificate is not presented as currently valid when it has expired or its
  expiry is unknown, and the outcome says so when any matching certificate has expired or is unconfirmed. A code
  that is not found, or a QR code link without a code, shows guidance without revealing certificate details, an
  empty or unusable code shows an error beside the field, each card shows the code stored for that certificate, and
  the site-wide page uses the standard page layout and navigation instead of the admin ones (#1332).
- The verification page and the issued certificates report now show the expiry date in the date format
  selected on the Expiry element. The `validfor` format and missing or unsupported formats keep Moodle's
  default date format, and downloads are unchanged. With several Expiry elements, the first by page and
  element order is used (#1291).
- **Breaking change:** Removed `element_renderer`, `pdf_renderer` and `html_renderer`, along with the
  optional renderer arguments from `render()` and `render_html()` (#1094). Third-party elements using
  these APIs must be updated to render directly, using `element_helper` where appropriate. See
  [docs/element_migration_v2.md](docs/element_migration_v2.md).

### Deprecated

- `mod_customcert\service\element_factory::create_from_legacy_record()` is now deprecated (#1060). It
  remains available and forwards to `create_from_record()`, which is the preferred API. No runtime
  warning is emitted and no removal date is set.

### Removed

- Removed the internal `legacy_element_adapter` and `legacy_compatibility_diagnostic` compatibility
  layer that wrapped legacy `mod_customcert\element` subclasses for routing through Element System
  v2 interfaces (#993). Native elements already implement the v2 interfaces directly and are
  unaffected.
- Removed the deprecated legacy element lifecycle/runtime compatibility surface from
  `mod_customcert\element` (`save_form_elements()`, `copy_element()`, `delete()` shims, legacy
  property access, and legacy scalar unwrapping in `get_data()`) (#994). Implement the Element
  System v2 interfaces (`persistable_element_interface`, `copyable_element_interface`, etc.) and
  use `element_repository` directly.
- Removed the historical static `mod_customcert\element_factory::get_element_instance()` (#995).
  Use `mod_customcert\service\element_factory::build_with_defaults()->create_from_record()`
  instead.
- Removed the `mod_customcert\certificate` facade and all of its historical public methods and
  constants (#996). Use the focused services/repositories instead: `form_service`,
  `element_helper`, `certificate_time_service`, `certificate_download_service`,
  `issue_repository`, `certificate_repository`, and `certificate_issue_service`.
- Removed the nine deprecated `mod_customcert\template` forwarding methods (`save`, `add_page`,
  `save_page`, `delete`, `delete_page`, `delete_element`, `generate_pdf`, `copy_to_template`,
  `move_item`) (#997). Call `template_service` (`update`, `add_page`, `save_pages`, `delete`,
  `delete_page`, `delete_element`, `copy_to_template`, `move_item`) or
  `pdf_generation_service::generate_pdf()` instead.
- Removed the deprecated `customcertelement_date\element::get_date_formats()` forwarding method
  (#1119). Use `\mod_customcert\element_helper::get_date_formats()` instead. The expiry element's
  own `get_date_formats()` is unchanged.

## [5.3.7] - 2026-12-23

### Changed

- Removed the 'Certificate execution period' setting. Scheduled processing no longer excludes certificate activities based on the course end date or the age of the last issue. Previously excluded historical activities may now be processed, which may increase task workload and trigger automatic issuance or emails where other eligibility conditions are met; administrators should review the automatic issuance, email and visibility settings of their certificate activities before upgrading (#1231).
- Certificate issuing no longer generates a certificate PDF when no one needs to be emailed. With 'Keep a copy of generated certificates' enabled, the copy is now stored when the certificate PDF is first generated, for example when it is viewed, downloaded or emailed (#1242).

### Fixed

- Fixed the scheduled issuance task skipping or repeating certificate activities between runs. Activities are now processed in a consistent order, and a certificate or user that fails to process no longer stops the others from being issued or emailed (#1232).
- Fixed slow scheduled certificate issuance on large courses and prevented duplicate certificate records from causing repeated emails (#1193).
- Fixed certificates for users with duplicate issue records showing another issue's verification code or dates, and the stored copy, email attachment, export or verification page using a different issue (#1241).
- Fixed users with duplicate issue records showing inconsistent certificate dates on the activity page, report and mobile app. The report, export and mobile app now list each issue separately, and the number of issued certificates is shown above the list (#1252).
- Fixed duplicate certificate issues being created for the same user when certificates were issued concurrently, for example by simultaneous page views, mobile app requests or the scheduled task (#1259).

### Security

- Enforce course-level access when serving certificate images ([GHSA-4xh6-hm9w-4337](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-4xh6-hm9w-4337)).

## [5.3.6] - 2026-12-14

### Added

- Added a search field to the issued certificates report to find recipients by name or visible identity fields; the search is kept when sorting, paging and exporting the report (#31).
- Added the `modulename_summary` string for the Moodle 5.2+ activity chooser (#1200).
- Added a "Notify students" activity setting that sends a Moodle notification when a certificate is issued, independently of email (#624).
- Added a custom interval option (a number of days, months or years) to the Expiry element, alongside the existing 1–5 year options (#642).
- Added a "Keep a copy of generated certificates" activity setting, with a site default, that stores the PDF of each issued certificate the first time it is generated and uses the stored copy from then on, including for emails and bulk downloads (#38).

### Changed

- Downloading all issued certificates for a certificate activity is now asynchronous; a notification with a download link is sent when the archive is ready (#1181).
- Clarified the help text for the automatic issuing and email settings (#1227).

### Fixed

- Fixed an exception on the course participant outline and complete activity reports (#1167).
- Fixed a database error when sorting the recipients list by the expiry date column (#1168).
- Fixed automatic certificate issuance not running for activities with no email recipients configured. Activities with "Issue certificates automatically" enabled but no email recipients will now have certificates issued by the scheduled task (#1192).
- Respect the activity group mode when emailing certificates to teachers (#248).
- Interactive certificate previews and downloads now use the current session language when no activity or course language is forced, and the forced course language is now applied when generating PDFs (#988).
- Fixed an unresolved exception class error when an integer export field has no minimum or maximum bound configured (#1221).

## [5.3.5] - 2026-11-14

### Security

- Fixed certificate PDF downloads bypassing activity group visibility restrictions ([GHSA-v4rx-4222-4qf3](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-v4rx-4222-4qf3)).

### Fixed

- Allow native elements without optional base-class methods to appear in the designer (#1122).
- Preserve the stored signing password when editing an existing signature without a replacement (#1125).
- Fixed the activity description not being shown on the course page when "Display description on course page" is enabled (#1087).
- Preserved historical text element content exactly, including JSON-looking text, when migrating or restoring older certificates (#1120).

## [5.3.4] - 2026-11-01

### Fixed

- Fixed Moodle 5.2 elements that inherited `renderable_element_interface` losing their `normalise_data()`, `prepare_form()` and `validate()` handling (and saved JSON data) when adapted in Moodle 5.3 (#1090).

### Changed

- Removed empty `validate()` methods and unnecessary `validatable_element_interface` implementations from bundled elements. Third-party subclasses requiring custom validation should explicitly implement the interface (#1091).

## [5.3.3] - 2026-10-25

### Security

- Fixed information disclosure of certificate issuance to users who are not permitted to view another user's certificates ([GHSA-xrf9-973c-472v](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-xrf9-973c-472v)).

### Fixed

- Fixed incorrect issuer attribution for certificates issued via CLI (#757).
- Fixed automatic certificate issuance for users not enrolled in a course (#773).
- Fixed automatic certificate issuance bypassing activity restrictions for administrators and managers (#1039).

## [5.3.2] - 2026-10-11

### Fixed

- Fixed missing certificates in site-wide downloads when certificates share a template name (#1019).
- Fixed automatic certificate issuance being blocked by the certificate activity's own completion conditions (#1020).

## [5.3.1] - 2026-10-06

### Security

- Fixed an authorisation bypass in mobile certificate issuance that could allow certificates to be issued without satisfying activity access restrictions ([GHSA-8qc7-g467-47v9](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-8qc7-g467-47v9)).
- Fixed validation of certificate element settings to prevent disclosure of sensitive user data, cross-course grades, and files through crafted save-element requests ([GHSA-q482-gjmc-jw88](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-q482-gjmc-jw88)).

## [5.3.0] - 2026-10-05

### Changed

- Refreshed the certificate rearrange (reposition elements) interface: the certificate canvas is now centred in a visually distinct workspace with a subtle border/shadow, the save/cancel actions have a clearer visual hierarchy (Save and close is now primary), and hover/focus/selection affordances on certificate elements are more visible (#926).

### Developer notes

- **Element authoring guide added** (#819). A new [docs/element_authoring.md](docs/element_authoring.md) explains which interfaces are required versus optional, provides a decision table, and includes examples for common element types (minimal static, text/stylable, image sketch, and copy-aware elements).
- **`mod_customcert\element\stylable_payload` is an immutable value object** (#814, #815). `from_form()` and `from_array()` return a `stylable_payload` instance; call `->to_array()` when a plain array is needed.
- **`mod_customcert\element\element_payload_interface`** (#815). Introduces a typed payload pattern for element data. Implement `from_array()`, `to_array()`, and `validate()` on a dedicated payload class when an element has a genuine invariant or conditional-serialization rule to enforce; the database continues to store JSON, and this interface governs the PHP layer only. Elements with a real invariant ship a dedicated payload class (`customcertelement_coursename\coursename_payload`, `customcertelement_image\image_payload`, `customcertelement_bgimage\bgimage_payload`, `customcertelement_digitalsignature\digitalsignature_payload`); simple elements compose `mod_customcert\element\stylable_payload` directly in `normalise_data()` instead of wrapping it in an element-specific class. See [docs/element_payload_interface.md](docs/element_payload_interface.md) for the full guide.

### Deprecated / compatibility

> **Historical 5.3.0 note:** the compatibility bridge and deprecations below applied to Moodle 5.3 and have since been removed in Moodle 6.0 (see the `[6.0]` entry above).

Moodle 5.3 is the final LTS compatibility bridge release for third-party `customcertelement_*`
plugins upgrading directly from Moodle 4.5 LTS. Moodle 5.2 introduced Element System v2 and
deprecated the historical `mod_customcert\element` runtime API; Moodle 5.3 keeps a deprecated
compatibility bridge available so a genuine Moodle 4.5-era element, and a plugin already migrated
to the released Moodle 5.2 contract, both continue to run. Native Element System v2 elements are
unaffected and never go through the bridge. **Moodle 5.3 is the final release supporting the
legacy runtime element API; it is removed in the Moodle 6.0-compatible release** (#953, #960,
#980, #981). Plugin authors should migrate to Element System v2 now — see
[docs/element_migration_v2.md](docs/element_migration_v2.md) for the full lifecycle and how to identify legacy dependence.
Historical database-upgrade and backup/restore migration logic for old persisted element data is
an independent concern and is not tied to this runtime removal date.

- **`mod_customcert\certificate` facade** (#975). Remains available as a deprecated compatibility
  facade with all of its historical public methods and constants. New code should use the focused
  services/repositories instead: `form_service`, `element_helper`, `certificate_time_service`,
  `certificate_download_service`, `issue_repository`, `certificate_repository`, and
  `certificate_issue_service`. Removal is planned no earlier than the Moodle 6.0-compatible
  release.
- **`mod_customcert\template` forwarding methods** (#976). The nine deprecated instance methods
  (`save`, `add_page`, `save_page`, `delete`, `delete_page`, `delete_element`, `generate_pdf`,
  `copy_to_template`, `move_item`) remain available as compatibility shims delegating to
  `template_service` and `pdf_generation_service`. Removal is planned no earlier than the Moodle
  6.0-compatible release.
- **Historical static `mod_customcert\element_factory::get_element_instance()`** (#974). Remains
  available, deprecated, for historical callers that need the raw plugin object. New code should
  use `mod_customcert\service\element_factory::build_with_defaults()->create_from_record()`. This
  compatibility shim will be removed in the Moodle 6.0-compatible release.
- **Legacy element lifecycle methods** (#984). `element::save_form_elements()`,
  `element::copy_element()`, and `element::delete()` remain available, deprecated, delegating to
  `element_repository`. New code should implement the Element System v2 interfaces and use
  `element_repository` directly.
- **`mod_customcert\service\element_factory::create_from_legacy_record()`** (#985). Remains
  available as a documented Moodle 5.2 replacement API for the historical static factory shim; it
  is not itself deprecated. New/internal code should prefer `create_from_record()`.

#### Legacy hooks and their Element System v2 replacements

| Legacy hook | Element System v2 replacement |
|---|---|
| Legacy element identity/data methods | `element_interface` |
| Legacy edit form hooks (`render_form_elements`) | `form_element_interface` |
| Legacy form preparation (`definition_after_data`) | `preparable_form_interface` |
| Legacy rendering hooks (`render`, `render_html`) | `renderable_element_interface` |
| Legacy style/font/colour handling | `stylable_element_interface` and normalized payload data |
| Legacy layout handling | `layout_element_interface` and repository-managed layout fields |
| Legacy persistence hooks (`save_unique_data`, `save_form_elements`) | `persistable_element_interface` plus repository/service persistence |
| Legacy validation hooks (`validate_form_elements`) | `validatable_element_interface` |
| Legacy restore hooks (`after_restore`) | `restorable_element_interface` |
| Legacy copy hooks (`copy_element`) | `copyable_element_interface` |

## [5.2.9] - 2026-10-01

### Fixed

- Preserve migrated element data and visual settings when editing or saving legacy third-party elements (#968).
- Preserve structured JSON payloads for migrated third-party elements instead of treating them as legacy scalar data (#999).

## [5.2.8] - 2026-09-19

### Security

- Hardened element identity handling when saving custom certificate elements ([GHSA-4xmv-rv36-86m8](https://github.com/mdjnelson/moodle-mod_customcert/security/advisories/GHSA-4xmv-rv36-86m8)).

### Fixed

- Restored the runtime language when PDF generation fails (#933).
- Limited the number of PDFs generated per request in the issues web service to prevent excessive resource use (#934).

### Changed

- Downloading all certificates from the site is now asynchronous (#692).

## [5.2.7] - 2026-09-15

### Security

- Fixed template management authorisation to ensure permissions are checked against the target template's context rather than a caller-supplied context.
- Custom profile fields used by the User field element now respect Moodle's profile field visibility rules, preventing hidden profile data from being displayed to users who do not have permission to view it.

### Fixed

- Fixed certificates not being issued when activity completion is manually overridden to complete (#625).

### Added

- Added an automatic activity completion condition for certificates emailed to students, allowing students to complete the activity when their certificate is sent by email without needing to view the activity (#645).
- Added an opt-in "Issue certificates automatically" setting, allowing certificates to be issued and sent to "Email teachers" or "Email others" recipients when "Email students" is disabled (#904)

## [5.2.6] - 2026-08-23

### Security

- The digitalsignature element no longer repopulates the signing password into the edit form when an administrator reopens the element, preventing the stored secret from appearing in rendered HTML (#879).
- When the password field is left blank on edit, the previously stored signing password is preserved rather than overwritten with an empty value (#879).
- Digital-signature signing passwords are now encrypted before being stored in element data, and existing plaintext passwords are encrypted during upgrade (#879).
- Digital-signature signing passwords are normalised during backup restore: legacy plaintext passwords are encrypted, valid same-site ciphertext is preserved, and foreign-site ciphertext is cleared so the administrator can re-enter it (#879).
- Digital-signature signing passwords are no longer included in template exports or imports (#879).
- Hardened the digitalsignature password upgrade migration: a stored password consisting solely of `"0"` is now correctly detected and encrypted rather than treated as empty, and ciphertext that cannot be decrypted with the site's key (for example, because it was encrypted with a different site's key, or is corrupt) is now cleared instead of being encrypted again (#896). Note that encrypting the value in the current database does not remove any plaintext copies that may remain in historical backups, snapshots, replicas, or database dumps; administrators who previously stored digital signature private-key passwords in this plugin should consider rotating those passwords where feasible.
- Fixed a CSRF vulnerability in `view.php` where the `downloadown` certificate self-issuance flow could be triggered without CSRF validation. The download action now requires a POST request, a valid sesskey, and the `mod/customcert:receiveissue` capability (#878).
- Fixed CSRF vulnerability in `ajax.php` where the element-position update endpoint did not validate the Moodle session key, allowing a forged cross-site request to reposition certificate elements in a template managed by an authenticated user; the endpoint now calls `require_sesskey()` and the YUI client submits the session key with every save-positions request (#877).

## [5.2.5] - 2026-08-10

### Security

- Added a missing capability check so that only users who can manage a certificate template can fetch element HTML or the admin edit-element form via `get_element_html()` and the `editelement` fragment callback (#872).
- `view.php`'s report-download flow (`downloadissue`) now verifies the target user has actually been issued the certificate before generating a PDF for them, preventing a report-viewer from generating a certificate for an arbitrary user who was never issued one (#872).
- Moved the login check in `my_certificates.php` above the certificate-issuance existence check, preventing an unauthenticated user from probing whether a given user has been issued a given certificate (#872).

## [5.2.4] - 2026-08-02

### Security

- Fixed horizontal authorisation bypass in `load_template.php` that could allow a user to load a template they do not have access to (CVE-2026-30884 related).

### Fixed

- Do not bulk-issue certificates to students when only `emailteachers` or `emailothers` is enabled (#672).
- Skip issuing and emailing certificates until a student's own completion conditions are met (#672).

### Added

- Applied digital signature without requiring an image (#725).
- Clarified that the `includeinnotvisiblecourses` setting also applies to course categories (#783).

## [5.2.3] - 2026-07-06

### Added

- Added new **Group name** element that displays the name of the group(s) a student belongs to in the course (#155).

### Fixed

- Fixed `dml_missing_record_exception` when previewing a site-level template that has no associated certificate activity (#840).

## [5.2.2] - 2026-06-10

### Security

- Hardened element and page ownership validation across edit, move, AJAX, external API, and fragment handlers to prevent cross-template access using mismatched request IDs (#818). 

## [5.2.1] - 2026-06-08

### Fixed
- Fixed `TypeError` caused by `$instanceid` not being cast to `int` in the `coursefield` element (#804).
- Fixed `TypeError` in the `date` and `grade` elements where `get_mod_grade_info`, `get_grade_item_info`, and `get_course_grade_info` require integer arguments.
- Fixed `TypeError` in the `date` and `expiry` elements caused by legacy integer `dateformat` values not being cast to `string`.

## [5.2.0] - 2026-05-24

### Requirements
- Minimum supported version is **Moodle 5.2** (**PHP 8.3+**).

### Added

#### Major element API changes

Custom Certificate elements now separate element payload, layout, and rendering concerns.

Element data that was previously stored in dedicated columns (`font`, `fontsize`, `colour`, `width`) is now stored inside the element JSON payload in `customcert_elements.data`. Layout values (`posx`, `posy`, `refpoint`, `alignment`) are managed by the element repository/layout service rather than by individual element implementations.

Third-party elements should migrate to the new element interfaces under `mod_customcert\element`.

The legacy `mod_customcert\element` base class remains available for compatibility during this major release, but legacy hooks with replacement interfaces are deprecated and will be removed in a future major version.

> **Important**: Third-party element plugins that extend `mod_customcert\element` and override `render()` or `render_html()` **must update their method signatures** to match the new typed signatures before upgrading to 5.2. Plugins with old untyped signatures for these two methods will fail at class-load time. The deprecated legacy hooks (`render_form_elements`, `definition_after_data`, `validate_form_elements`, `save_form_elements`, `save_unique_data`, `after_restore`, `copy_element`) retain untyped base signatures and are intended to remain compatible with old-style untyped overrides. `can_add()` retains its typed `bool` return and is not deprecated; third-party overrides must declare `public static function can_add(): bool`. See the "Element rendering signatures" section below for the required `render`/`render_html` signatures.

> **Historical 5.2.0 note, not Moodle 6.0 guidance:** the compatibility behaviour and warnings in this release's notes (untyped signatures, protected element state, the legacy hooks and the 5.2/5.3 renderer API) describe Moodle 5.2/5.3. The original `mod_customcert` 5.2.0–5.2.12 releases had the rendering-signature compatibility regression described here, and 5.2.13 restored historical compatibility. The Moodle 5.3-compatible branch retains the legacy runtime compatibility bridge; the Moodle 6.0-compatible branch intentionally removes it. See the `[6.0]` entry above and [docs/element_authoring.md](docs/element_authoring.md).

New elements should use:
- `element_interface` — for the core element contract (identity, payload, type)
- `form_element_interface` — required for registered certificate elements (along with `renderable_element_interface`); provides edit-form lifecycle hooks including `build_form()`. Note: `form_buildable_interface` was never released and has been fully replaced by `form_element_interface`.
- `stylable_element_interface` — only when the element supports standard visual styling (`font`, `fontsize`, `colour`, `width`)
- `layout_element_interface` — exposes repository-managed layout values (`posx`, `posy`, `refpoint`, `alignment`) for common PDF/HTML rendering helpers
- `persistable_element_interface` — normalises submitted form data into the JSON payload
- `validatable_element_interface` — validates submitted form data
- `preparable_form_interface` — populates edit-form fields from stored payload
- `restorable_element_interface` — remaps internal references after backup restore
- `copyable_element_interface` — implement `copy_from(\stdClass $source): bool` when an element needs custom logic during copy operations (e.g. copying associated files to a new context); the repository/service layer calls this instead of the deprecated `copy_element()` hook
- Repository/service APIs for persistence and layout changes

Elements using the common renderer helpers (`element_helper::render_content()` / `render_html_content()`) must also implement both `stylable_element_interface` and `layout_element_interface`. Elements with fully custom rendering may implement `renderable_element_interface` directly without these.

An `unknown_element` fallback is used when a requested element type is not registered; it renders gracefully rather than throwing.

No deprecated bundled element implementations are shipped in this release. Deprecated element hooks remain only on the legacy `mod_customcert\element` base class to support third-party plugin migration.

> **Legacy internal state removed**: Third-party elements that accessed protected internal state directly will need to update. In particular, direct access to `$this->element`, `$this->font`, `$this->fontsize`, `$this->colour`, `$this->width`, or magic property fallback (`__get()`) must be replaced with the new getters, payload helpers, and repository-managed layout APIs. Visual values now live in `customcert_elements.data`; layout values are managed separately by the repository/layout services.

#### Template export and import
- Templates can now be exported as a ZIP archive and imported on any Moodle site running this plugin.
- **Export**: from the *Manage templates* page, click the download icon next to any template to download a `.zip` file containing the template structure (pages and elements) and any associated files (e.g. images used by elements).
- **Import**: from the *Manage templates* page, click *Import template* to upload a previously exported `.zip` and recreate the template in the current context.
- New export/import service layer under `mod_customcert\export`:
  - `template_file_manager` — orchestrates ZIP creation and extraction, delegates to `template` for DB writes, and rolls back copied files on failure.
  - `template` / `page` / `element` — transactional DB import of template structure; each level delegates to the next.
  - `template_appendix_manager` — handles copying element-associated files in and out of the ZIP (manifest-driven, with path-traversal and size-limit guards).
  - `template_import_logger_interface` / `template_logger` — collects warnings produced during import (e.g. unknown element types) and surfaces them as Moodle notifications.

#### Service layer
- New service-layer APIs for template/page/element CRUD:
  - `mod_customcert\service\template_service` — orchestrates template/page/element create, update, delete, and move operations (plus DTOs such as `page_update`)
  - `mod_customcert\service\template_repository` — low-level DB access for `customcert_templates`
  - `mod_customcert\service\page_repository` — low-level DB access for `customcert_pages`
  - `mod_customcert\service\element_repository` — low-level DB access for `customcert_elements`
  - `mod_customcert\service\template_duplication_service` — transactional copy of a template with all its pages and elements
  - `mod_customcert\service\template_load_service` — replaces an existing template's pages/elements with content from another template
  - `mod_customcert\service\item_move_service` — handles moving pages and elements by swapping sequences
  - `mod_customcert\service\pdf_generation_service` — PDF generation, preview, and filename computation
- New certificate issuance and delivery services:
  - `mod_customcert\service\certificate_issue_service` — issues certificates and generates unique codes
  - `mod_customcert\service\certificate_download_service` — handles bulk certificate download for instances and site-wide
  - `mod_customcert\service\certificate_time_service` — computes course time for certificate conditions
  - `mod_customcert\service\certificate_email_service` — sends certificate emails to students and teachers
  - `mod_customcert\service\certificate_issuer_service` — orchestrates the scheduled issuance and email pipeline
- New repository classes:
  - `mod_customcert\service\issue_repository` — queries `customcert_issues`
  - `mod_customcert\service\certificate_repository` — queries certificates per user
  - `mod_customcert\service\issue_email_repository` — tracks email send state per issue
- New rendering infrastructure:
  - `mod_customcert\service\element_renderer` — interface for the v2 element rendering pipeline (PDF and HTML surfaces)
  - `mod_customcert\service\pdf_renderer` — `element_renderer` implementation for PDF output
  - `mod_customcert\service\html_renderer` — `element_renderer` implementation for the designer preview

#### Other additions
- `mod_customcert\template::from_record(\stdClass $record)` is now the **preferred** entry point for instantiating a template from a database record; `mod_customcert\template::create(string $name, int $contextid)` is the preferred entry point for creating a new template. The constructor signature has changed to accept `int $id, string $name, int $contextid` individually (previously it accepted a raw `\stdClass $record`) — new code should use `from_record()` rather than calling `new template(...)` directly, though the constructor remains functional.
- `mod_customcert\element\legacy_element_adapter` — internal compatibility adapter used by the factory to expose legacy elements extending `mod_customcert\element` through the new element interfaces. Plugin authors should migrate elements to the new interfaces directly rather than depending on the adapter.
- Static utility methods on `certificate` have been moved to dedicated service/repository classes:
  - `certificate::get_issues()` / `certificate::get_number_of_issues()` / `certificate::get_conditional_issues_sql()` → `issue_repository`
  - `certificate::get_number_of_certificates_for_user()` / `certificate::get_certificates_for_user()` → `certificate_repository`
  - `certificate::get_fonts()` / `certificate::get_font_sizes()` → `element_helper`
  - `certificate::set_protection()` → `form_service`
  - `certificate::upload_files()` → `form_service`
- **Expanded automated tests** covering element API behaviour and upgrade/restore data migration paths.

### Changed

#### Element storage and data format
- `customcert_elements` no longer has `font`, `fontsize`, `colour`, or `width` columns; these values are now stored inside the JSON payload in `customcert_elements.data`.
- `customcert_elements.data` is now treated as a JSON payload:
  - Legacy scalar values are migrated into a JSON envelope (e.g. legacy `"Hello"` → `{ "value": "Hello" }`).
  - Upgrade and restore routines automatically migrate existing data.

Migration impact for element plugins:
- Do NOT read/write `$element->font`, `$element->fontsize`, `$element->colour`, `$element->width` from DB fields (they no longer exist).
- Use element getters (`get_font()`, `get_fontsize()`, `get_colour()`, `get_width()`) which now read from the JSON payload.
- Element plugins should return all relevant keys from `persistable_element_interface::normalise_data()`, including the standard visual keys (`font`, `fontsize`, `colour`, `width`) where applicable; they are no longer merged centrally.

Reserved JSON keys (visuals):
- The following keys are used by core as standard visual fields in `customcert_elements.data`:
  - `width`, `font`, `fontsize`, `colour`
- Element plugins that expose these visual attributes should return them from `normalise_data()` explicitly. Plugins should not use these keys for unrelated element-specific payload data.

#### Editing + persistence flow
- Element edit handlers normalise element-specific data into a JSON payload via `normalise_data()`; visual fields (`font`, `fontsize`, `colour`, `width`) must be returned explicitly by the element's own `normalise_data()` implementation so the stored payload is self-contained.
- Saving elements is hardened to avoid corrupting stored JSON payloads when a caller provides a JSON list/array.

#### Element construction + adapters
- Registered element classes are constructed by the element factory using `new Class(stdClass $record)`. The removed experimental `constructable_element_interface::from_record()` path was never released and is no longer part of the API.
- Factory returns `mod_customcert\element\element_interface`; legacy elements may be wrapped by `mod_customcert\element\legacy_element_adapter`.
  - Avoid `instanceof` checks against legacy concrete classes; prefer `$element->get_type()` and/or `$element->get_inner()`.

#### Element rendering signatures

> **Breaking change for third-party element plugins**: The `render()` and `render_html()` abstract methods on `mod_customcert\element` now have strict typed signatures and return types. Third-party element plugins that override these methods with the old untyped signatures will fail at class-load time with a PHP fatal error, even before the adapter layer can help. Plugins must update their method signatures before upgrading to 5.2. See the before/after signatures below.

- Element render methods are now typed and accept an optional renderer.

Before (legacy):

    public function render($pdf, $preview, $user) { /* ... */ }
    public function render_html() { /* ... */ }

After (5.2+):

    use mod_customcert\service\element_renderer;

    public function render(
        pdf $pdf,
        bool $preview,
        \stdClass $user,
        ?element_renderer $renderer = null
    ): void {}

    public function render_html(?element_renderer $renderer = null): string {}

- `element_helper::render_content()` remains unchanged for backward compatibility, but element plugins must update their method signatures as shown above.

#### Restore / backup compatibility
- Restoring backups created on older versions is supported: legacy `font`/`fontsize`/`colour`/`width` values are merged into the JSON payload during restore.
- Backups created on 5.2+ store visual fields inside JSON and are not guaranteed to restore correctly on older plugin versions (no backwards compatibility guarantee).

### Fixed
- Improved robustness of upgrade/restore migrations:
  - Better handling of missing/partial legacy fields.
  - Safer normalisation of element payloads during restore.
  - Legacy border elements that stored thickness as a scalar `data` value are now migrated so width is preserved correctly.
- `certificate_issue_service::generate_code()` now throws a `moodle_exception` after 10 failed attempts to generate a unique code, preventing an infinite loop in systems with a very large number of issued certificates.
- Web service hardening:
  - `external::save_element()` ignores JSON list payloads for `data` to prevent numeric-key pollution of stored element JSON.
- Fixed issuing certificates to suspended users (#781).

### Security

- Fixed authorization bypass (CVE-2026-30884, CWE-639) where a user with mod/customcert:manage in any
  single course could read and overwrite certificate elements belonging to other courses by supplying
  an arbitrary elementid. Element ownership is now validated against the authorised context/template
  before any read or write operation is performed.

### Deprecated

#### Template methods
The following `template` methods are now shims that emit developer debugging and delegate to service classes. Third-party developers should swap legacy calls for the service methods; the shims will be removed in a future release.
- `template::save()` → `template_service::update()`
- `template::add_page()` / `template::save_page()` → `template_service::add_page()` / `template_service::save_pages()`
- `template::delete()` / `template::delete_page()` / `template::delete_element()` → `template_service::delete()` / `template_service::delete_page()` / `template_service::delete_element()`
- `template::copy_to_template()` → `template_service::copy_to_template()`
- `template::move_item()` → `template_service::move_item()` (service constants are available; raw strings remain supported)
- `template::generate_pdf()` → `pdf_generation_service::generate_pdf()`

#### Certificate methods
The following `certificate` methods are now shims that emit developer debugging and should be replaced with service calls:
- `certificate::issue_certificate()` / `certificate::generate_code()` → `certificate_issue_service::issue_certificate()` / `::generate_code()`
- `certificate::download_all_issues_for_instance()` / `certificate::download_all_for_site()` → `certificate_download_service` equivalents
- `certificate::get_course_time()` → `certificate_time_service::get_course_time()`
- `certificate::get_issues()` / `certificate::get_number_of_issues()` / `certificate::get_conditional_issues_sql()` → `issue_repository`
- `certificate::get_number_of_certificates_for_user()` / `certificate::get_certificates_for_user()` → `certificate_repository`
- `certificate::get_fonts()` / `certificate::get_font_sizes()` → `element_helper`
- `certificate::set_protection()` → `form_service`
- `certificate::upload_files()` → `form_service`

#### Element APIs
Legacy element APIs are still supported but deprecated as of 5.2:
- `element::render_form_elements()` → use `form_element_interface::build_form()` and `element_helper::render_common_form_elements()` for standard fields
- `element::definition_after_data()` → use `preparable_form_interface::prepare_form()`
- `element::validate_form_elements()` → use `validatable_element_interface::validate()`
- `element::save_form_elements()` / `element::save_unique_data()` → use `persistable_element_interface::normalise_data()`
- `element::after_restore()` → use `restorable_element_interface::after_restore_from_backup()`
- `element::copy_element()` → implement `mod_customcert\element\copyable_element_interface::copy_from()` instead; the service layer now calls `copy_from()` directly and no longer invokes `copy_element()`
- `element::delete()` → use `mod_customcert\service\element_repository::delete()` (elements should not delete themselves; deletion is handled by the repository/service layer)
- `\mod_customcert\element_factory::get_element_instance()` remains available as a deprecated backward-compatibility shim that emits a developer debugging notice. New code should use `mod_customcert\service\element_factory::build_with_defaults()->create_from_legacy_record()` or inject `mod_customcert\service\element_factory` directly.

#### Deprecation notes
- Deprecated APIs are expected to continue working during the 5.2 line for most common usage patterns, but **some edge cases may break** — see "Plugin developer migration risks" below. New development should use Element System v2 interfaces.
- New element plugins should not rely on `customcert_elements` legacy columns or legacy element hooks.

### Removed
- DB columns removed from `customcert_elements`:
  - `font`
  - `fontsize`
  - `colour`
  - `width`

- Element removed from the plugin distribution:
  - `daterange` — if you use this element, install it separately before upgrading:
    - Clone it from: https://github.com/mdjnelson/moodle-customcertelement_daterange

### Migration Guide (Third-party element developers)

#### Plugin developer migration risks

While deprecated APIs include shims for backward compatibility, the following changes may affect third-party element plugins:

1. **JSON data format** — The `data` column now stores a JSON object payload. Plugins that previously treated `get_data()` as a plain scalar string must be updated to work with JSON. Use `get_payload()` to decode, or `get_value()` for simple scalar elements.
2. **Save path changes** — Element saves (both from the edit form and via the web service) now route through `persistence_helper::to_json_data()` and `element_repository::save()`. Plugins with custom save-time side effects in `save_form_elements()` or `save_unique_data()` should verify that these are still called via the legacy adapter path.
3. **DB columns removed** — The `font`, `fontsize`, `colour`, and `width` columns no longer exist in `customcert_elements`. Any direct SQL queries referencing these columns will fail.
4. **`normalise_data()` scalar wrapping** — If a `persistable_element_interface` element's `normalise_data()` returns a plain string that is not already a JSON object, it will be wrapped as `{"value": "..."}` before storage. Plugins that return a raw scalar from `normalise_data()` and read it back directly via `get_data()` must switch to `get_value()`.

**Recommendation:** Test your element plugin against 5.2 on a test site before release. Implement the Element System v2 interfaces (Option A below) for the most robust forward compatibility.

#### Option A (Recommended): Adopt Element System v2
Update your element class to implement interfaces as needed:

    class element extends \mod_customcert\element implements
        \mod_customcert\element\form_element_interface,
        \mod_customcert\element\persistable_element_interface,
        \mod_customcert\element\validatable_element_interface,
        \mod_customcert\element\preparable_form_interface {

        public function build_form(\MoodleQuickForm $mform): void {
            // Add element-specific fields.
            $mform->addElement('text', 'myfield', get_string('myfield', 'customcertelement_myplugin'));
            $mform->setType('myfield', PARAM_TEXT);
            $mform->addHelpButton('myfield', 'myfield', 'customcertelement_myplugin');

            // Add standard fields (font, colour, position, width, refpoint, alignment).
            \mod_customcert\element_helper::render_common_form_elements($mform);
        }

        public function normalise_data(\stdClass $formdata): array {
            return [
                'value' => (string)($formdata->myfield ?? ''),
                // Return visual fields explicitly — they are not merged centrally.
                'font'     => (string)($formdata->font ?? ''),
                'fontsize' => (int)($formdata->fontsize ?? 0),
                'colour'   => (string)($formdata->colour ?? ''),
                'width'    => (int)($formdata->width ?? 0),
            ];
        }

        public function validate(array $data): array {
            $errors = [];
            if (empty($data['myfield'])) {
                $errors['myfield'] = get_string('required');
            }
            return $errors;
        }

        public function prepare_form(\MoodleQuickForm $mform): void {
            // Example: populate form values by reading from JSON.
            $payload = $this->get_payload();
            if (is_array($payload) && array_key_exists('value', $payload)) {
                $mform->getElement('myfield')->setValue((string)$payload['value']);
            }
        }
    }

#### Option B: Keep legacy APIs temporarily (not recommended for new plugins)
Existing element plugins may continue using legacy hooks in 5.2, but must be updated to tolerate JSON data and the removal of DB columns:
- Treat `get_data()` as JSON and read your values from the decoded payload (`get_payload()`).
- If you previously depended on DB columns for `font`/`fontsize`/`colour`/`width`, switch to getters (`get_font()`, `get_fontsize()`, `get_colour()`, `get_width()`).

#### Common pitfalls
- Do not assume `get_data()` returns a scalar string; it may be JSON with multiple keys.
- Do not overwrite the whole JSON payload with a single scalar; always normalise to an object payload via Element System v2 interfaces.
- Return standard visual fields (`font`/`fontsize`/`colour`/`width`) from `normalise_data()` when your element exposes them; they are not merged centrally.

## [5.0.2] - 2025-12-18

### Fixed

- Ensure certificates are only emailed to users who can view the certificate and have the 'mod/customcert:receiveissue'
  capability (#732).

## [5.0.1] - 2025-11-30

### Fixed

- Fixed emails not being sent for certificates on the site home page (#693).
- Added customisable filename options for certificates (#684).
- Added missing fields to backups (#705).
- Ensure certificates are issued and emailed only once when emailing is enabled (#671).
- Fixed "grade_item" not found error due to missing required file.
- Fixed language handling for certificates and emails (#717).
- Fixed issue with code dashes being stripped on verification page (#727).
- Allow teachers enrolled as students to receive certificates (#690).
- Standardization of spacing in HTML as in the plain text version of emails (#724).

### Changed

- Hard-coded URL in email is now stored as language string allowing it to be modified/moved (#724).

### Added

- Add setting that adds a button to return to course from the certificate page (#655).
- Added awarded on date to verification page (#566).
- Added webservice to retrieve a list of issued certificates (#644).

## [5.0.0] - 2025-06-07

### Fixed

- Updated subplugins.json file to match Moodle 5.0 format (#688).

## [4.4.6] - 2025-06-07

### Added

- Added choice for code format (#668).
- Added events for adding and deleting certificate issues (#675).

## [4.4.5] - 2025-05-25

### Fixed

- Fixed enrol start date not showing (#410).
- Pass the user's mailformat preference when emailing certificates (#665).

### Added

- Added index to the 'code' column in 'customcert_issues' table (#666).

## [4.4.4] - 2025-02-23

### Fixed

- A SQL error in the issue certificate task on MSSQL and Oracle (#646).
- Issuing a certificate when there are no issues yet (#659).
- Issue in rearrange JS with Modal not closing (#648).

### Added

- ISO 8601 date format (#638).

## [4.4.3] - 2024-10-12

### Fixed

- A SQL error in the issue certificate task on Oracle (#646).
- Verification error when expiry date element is present (#647).

### Added

- Only fetch teachers during the email process when necessary, reducing the number of SQL queries if they are not included (#531). 
- Filter users before process to speed up certificate task (#634).

## [4.4.2] - 2024-09-28

### Fixed

- Mobile app: Stop using deprecated module-description.
- Fixed auto-linking filters moving text element positions if reference point is center (#629).

### Changed

- Mobile app: Update Mobile template to Ionic 7.
- Mobile app: Remove Ionic 3 template.

### Added

- Optimise email certificate task by reducing database reads/writes and introducing
  configurable settings for task efficiency (#531).
- New element `expiry` which when used will display the expiry date on the list of issued certificates 
  and the verification pages.<br />
  Any Custom Certificates that are using the `date` element and selected the expiry dates will
  automatically be upgraded to use this new element (#499).

## [4.4.1] - 2024-05-28

### Fixed

- Major issue with the pop-up window not working in the reposition element page (#483).
- Non-editing teachers being able to see the download certificate link for a user which took them to a blank page (#620).

## [4.4.0] - 2024-05-28

### Added

- Added 'Save and Continue' option when editing image elements (#613).
  This means you can add an image to the filemanager, click 'Save and Continue'
  and then select it in the drop-down avoiding renavigating to the edit element page.
- Added monologo image (#568).

## [4.2.5] - 2024-04-23

### Fixed

- Fixed issue when restoring `date`, `daterange`, `gradeitemname` and `grade` that have been linked to a manual grade item (#582).
- Removed unnecessary set_context() call causing a PHP notice to be shown (#443).
- Ensure we use $CFG->emailfromvia setting (#471).

### Changed

- The downloaded issue report can now be ordered by date sanely (#602).

### Added

- Added ability to download all certificates in the report as a teacher and bulk download all site certificates as an administrator (#205).

## [4.2.4] - 2024-02-08

### Fixed

- Do not make index unique (#601).

## [4.2.3] - 2024-01-31

### Fixed

- Stopped PHP notice caused by the email certificate task (#443).
- Fixed undefined external_format_error in the mobile app (#565).
- Fixed being unable to reposition the course field element if it is empty (#579).
- Fixed incorrect name of mustache variable in email_certificate_html.mustache (#574).
- Fixed passing incorrect course module id value to \mod_customcert\output\email_certificate (#574).
- Delete the pages after deleting the elements otherwise it was breaking in element_deleted::create_from_element() (#571).
- Do not also show the 'My certificates' profile link when the user can not view the content of that page (#585).
- Added missing foreign key relationship for 'userid' in the 'customcert_issues' table (#537).
- Handle missing gradeitems as gracefully as possible, so we don't break the email task (#592).
- Fixed logic breaking the generation of the QR code URL (#545).
- Do not allow non-editing teachers to manage the certificate (#515).
- Ensure the 'verifyany' column length is valid on all sites (#597).
- Fixed events being triggered incorrectly (#570).

### Added

- Added the unique index 'userid-customcertid' to the 'customcert_issues' table (#537).
- Added events on the reposition element page (#599).

## [4.2.2] - 2023-06-08

### Fixed

- Fix TCPDF error when viewing an example PDF from the manage templates page (#558).
- Fix images not displaying on the reposition element page (#562).

### Added

- Added new events (#518).
  - An event for when an element is created.
  - An event for when an element is updated.
  - An event for when an element is deleted.
  - An event for when a page is created.
  - An event for when a page is updated.
  - An event for when a page is deleted.
  - An event for when a template is created. 
  - An event for when a template is updated.
  - An event for when a template is deleted.

## [4.2.1] - 2023-05-30

### Fixed

- Fix course settings error on single activity format (#544).
- Remove debugging message caused by the user field element listing the Skype field (#478).
- Fix deprecated usage of rendering primary buttons (#555).
- Fix usage of deprecated `cron_setup_user` function (#547).
- Fix broken webservice functions used by the mobile app.

## [4.0.3] - 2023-02-07

### Added

- You can now optionally force the language of a certificate (#532).

## [4.0.2] - 2023-01-26

### Fixed

- Fix problem repositioning elements (#500).

## [4.0.1] - 2022-11-07

### Fixed

- Fix problem repositioning elements (#513).
- Fixed title and description shown twice (#521).

## [3.11.2] - 2022-11-07

### Fixed
- Fix places not using the multi-language filter (#433).
- Fix user IDs in the issue table not being mapped during restore (#449).
- Fix emails displaying HTML entities encoded (#457).
- Fix error message when we have custom profile fields (#465).
- Respect multiple languages in manage template page title (#467).
- Add field exist check for alignment field in upgrade script to prevent upgrades from dying.
- Stop using deprecated pipe coreToLocaleString.

### Changed
- User breadcrumbs on the my_certificates.php page changes when a course is specified (#469).

### Added
- You can now choose the course short or full name to display (#415).
- You can now select the alignment for all text elements (#121).
- Ability to add a relative date (#389).

## [3.11.1] - 2021-06-13

### Fixed
- Usage of deprecated functions (#423)

## [3.10.1] - 2021-06-13

### Added
- Usage of github actions (#407).
- The ability to show the description on the course page (#406).
- The ability to choose how to deliver the certificate (#401).

### Fixed
- Managers are now able to download their students' certificates (#412).
- Users being able to view the certificate before the required time set (#403).
- Fixed the issue with displaying PDF when debugging is ON (#420).
- Using incorrect context when sending emails (#402).
- Use `cron_setup_user` when sending emails (#414).

## [3.8.5] - 2020-11-26

### Added

- Added ability to select outcomes in the Grade element (#329).
- The Grade Item Name element now works with all grade items, whereas before it was just activities (#346).
- Added enrolment start and end dates to the date element (#328).
- Added username to userfield form element (#390).

### Changed

- Removed unnecessary and confusing 'exampledata' string.
- Do not email those who can manage the certificate (#376).
- Do not force the PDF to be downloaded, instead send the file inline to the browser (#153).
- Updated the 'emailstudents_help', 'emailteachers_help' and 'emailothers_help' strings to warn users about prematurely emailing the certificate (#276).
- Do not email out certificates that contain no elements (#276).

### Fixed

- Certificates now get marked as viewed via the mobile app (#342).
- Custom fields not displaying properly (#359).
- Fix repositioning elements page when resizing the browser (#343).
- Prevent error when duplicate issues exist when using the code element (#363).
- Implemented get_objectid_mapping for the course_module_viewed.php event to avoid warning (#374).
- Fixed exception being thrown when loading a template that has an image element but no image selected (#369).
- Fixed issue with PDF being generated without a name (#333).

## [3.8.4] - 2020-03-12

### Added

- Added extra Behat steps for new elements (#309).

### Changed

- When copying a site template the site images are also copied to the course context and then those copied images are used.
  Before, the elements would simply point to the site images. However, this meant when performing a backup/restore the
  images were not stored in the backup file (#298).

### Fixed

- Fixed the displaying of names of a custom user field (#326).
- Do not allow '0' as a value for width or height in QR code (#321).

## [3.8.3] - 2020-03-09

### Fixed

- Fixed foreign key violation (#331).

## [3.8.2] - 2019-12-16

### Added

- Added subplugins.json file (#312).
- Re-added 'code' column to user report (#264).
- Add 'userfullname' variable for email subject (#316).

### Fixed

- Do not fail if multiple certificate issues (#304) and (#295).

## [3.7.1] - 2019-06-17

### Added

- Added new custom course field element (#274).
- Added ability to specify the current date for date related elements (#289).

### Changed

- String improvements for the 'Date range' element.

### Fixed

- Use negative numbers for constants in the 'Date range' element. The reason being that we may have a module
  that has an id matching one of these positive values. Sites which are using the 'Date range' element (sites
  which are **not** using this element do **not** have to do anything) will need to re-edit each element, select
  the date item again and save. An upgrade step was not created because it is impossible to tell if the site does
  actually want the constant or if they actually want the date for the module.

## [3.6.2] - 2019-05-28

### Changed

- Always send emails from the 'noreplyuser' (#165).

### Added

- Added QR code element (#146).
- Added Date range element (#185).
- Added the number of certificates issued above the report (#266).
- Added new capability to control who can be issued a certificate (#270).

### Fixed

- Failures when running unit tests for multiple activities (#282).
- Check that a certificate is valid before downloading on 'My certificates' page (#269).

## [3.6.1] - 2018-12-31

### Changed

- Make it clear what element values are just an example when previewing the PDF (#144).

### Fixed

- Missing implementation for privacy provider (#260).
- Use course module context when calling format_string/text (#200).
- Exception being thrown when adding the 'teachername' element to site template (#261).

## [3.5.5] - 2018-12-20
### Added

- GDPR: Add support for removal of users from a context (see MDL-62560) (#252).
- Images can be made transparent (#186).
- Set default values of activity instance settings (#180).
- Allow element plugins to control if they can be added to a certificate (#225).
- Allow element plugins to have their own admin settings (#213).
- Added plaintext language variants for email bodies (#231).
- Added possibility to selectively disable activity instance settings (#179).

### Changed

- Allow verification of deleted users (#159).
- The 'element' field in the 'customcert_elements' table has been changed from a Text field to varchar(255) (#241).
- The 'Completion date' option in the 'date' element is only displayed when completion is enabled (#160).
- Instead of assuming 2 decimal points for percentages, we now make use of the decimal value setting, which the
  function `grade_format_gradevalue` does by default if no decimal value is passed.

### Fixed

- Issue with scales not displaying correctly (#242).
- The report now respects the setting 'Show user identity' (#224).
- Removed incorrect course reset logic (#223).
- Description strings referring to the wrong setting (#254).

## [3.5.4] - 2018-07-13
### Fixed

- Use custom fonts if present (#211).
- Fix broken SQL on Oracle in the email certificate task (#187).
- Fixed exception when clicking 'Add page' when template has not been saved (#154).
- Only email teachers who are enrolled within the course (#176).
- Only display teachers who are enrolled within the course in the dropdown (#171).

### Changed

- Multiple UX improvements to both the browser and mobile views (#207).
  - One big change here is combining the report and activity view page into one.
- Allow short dates with leading zeros (#210).

## [3.5.3] - 2018-06-26
### Fixed

- Respect filters in the 'My certificates' and 'Verify certificate' pages (#197).
- Fixed reference to 'mod/certificate' capability.

### Changed

- Multiple UX improvements to both the browser and mobile views (#203).

## [3.5.2] - 2018-06-07
### Fixed

- Hotfix to prevent misalignment of 'text' elements after last release (#196).

## [3.5.1] - 2018-06-06
### Added
- Mobile app support (#70).
```
    This allows students to view the activity and download
    their certificate. It also allows teachers to view the
    list of issued certificates, with the ability to revoke
    any.

    This is for the soon-to-be released Moodle Mobile v3.5.0
    (not to be confused with your Moodle site version) and
    will not work on Mobile versions earlier than this.

    If you are running a Moodle site on version 3.4 or below
    you will need to install the local_mobile plugin in order
    for this to work.

    If you are running a Moodle site on version 3.0 or below
    then you will need to upgrade.
```
- More font sizes (#148).
- Added new download icon.
```
    This was done because the core 'import' icon was mapped
    to the Font Awesome icon 'fa-level-up' which did not look
    appropriate. So, a new icon was added and that was mapped
    to the 'fa-download' icon.
```
### Fixed
- No longer display the 'action' column and user picture URL when downloading the user report (#192).
- Elements no longer ignore filters (#170).

## [3.4.1] - 2018-05-17
### Added
- GDPR Compliance (#189).

### Fixed
- Race condition on certificate issues in scheduled task (#173).
- Ensure we backup the 'verifyany' setting (#169).
- Fixed encoding content links used by restore (#166).

## [3.3.9] - 2017-11-13
### Added
- Added capability ```mod/customcert:verifyallcertificates``` that provides a user with the ability to verify any certificate
  on the site by simply visiting the ```mod/customcert/verify_certificate.php``` page, rather than having to go to the
  verification link for each certificate.
- Added site setting ```customcert/verifyallcertificates``` which when enabled allows any person (including users not logged in)
  to be able to verify any certificate on the site, rather than having to go to the verification link for each certificate.
  However, this only applies to certificates where ```Allow anyone to verify a certificate``` has been set to ```Yes``` in the
  certificate settings.
- You can now display the grade and date of all grade items, not just the course and course activities.
- Text has been added above the ```My certificates``` list to explain that it contains certificates that have been issued to
  avoid confusion as to why certificates may not be appearing.

### Changed
- The course full name is now used in emails.

### Fixed
- Added missing string used in course reset.

## [3.3.8] - 2017-09-04
### Added
- New digital signature element (uses existing functionality in the TCPDF library).
- Ability to duplicate site templates via the manage templates page.
- Ability to delete issued certificates for individual users on the course report page.

### Changed
- Removed usage of magic getter and abuse of ```$this->element```. The variable ```$this->element``` will still be
  accessible by any third-party element plugins, though this is discouraged and the appropriate ```get_xxx()```
  method should be used instead. Using ```$this->element``` in ```definition_after_data()``` will no longer work.
  Please explicitly set the value of any custom fields you have in the form.

### Fixed
- Added missing ```confirm_sesskey()``` checks.
- Minor bug fixes.

## [3.3.7] - 2017-08-11
### Added
- Added much needed Behat test coverage.

### Changed
- Minor language string changes.
- Made changes to the UI when editing a certificate.
  - Moved the 'Add element' submit button below the list of elements.
  - Added icon next to the 'Delete page' link.
  - Changed the 'Add page' button to a link, added an icon and moved it's location to the right.
  - Do not make all submit buttons primary. MDL-59740 needs to be applied to your Moodle install in order to notice the change.

### Fixed
- Issue where the date an activity was graded was not displaying at all.

## [3.3.6] - 2017-08-05
### Changed
- Renamed the column 'size' in the table 'customcert_elements' to 'fontsize' due to 'size' being a reserved word in Oracle.
