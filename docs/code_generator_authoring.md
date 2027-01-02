# Code generator authoring guide

This guide is for third-party developers who want to add a way of generating certificate codes.
A code generator is a `customcertcode` subplugin. It appears in the **Code generation method**
setting of the site and of each certificate activity.

The `customcertcode` subplugin type is available on the `main` branch (Moodle 6.0) only.

---

## What a generator does, and what it does not

A generator **proposes a candidate code**, and nothing else. Everything else is done by
`mod_customcert\service\certificate_issue_service`:

| Responsibility | Owner |
|---|---|
| Build a candidate string | **Generator** |
| Check that the candidate is a valid code (see [Allowed output](#allowed-output)) | Issue service |
| Check that the code is not already used, and retry if it is | Issue service |
| Store the code, trigger events, notify the user | Issue service |
| Verify a code (the verification page, the QR code) | Issue service and `verify_certificate.php` — it never calls a generator |

The output of a generator is **never trusted**. An invalid candidate, an exception or a return value that is
not a string is discarded and another candidate is requested. After 10 attempts in which no candidate is valid
and unused, issuing fails with a `moodle_exception` (`errorgeneratingcode`) and nothing is stored. Do not
implement your own uniqueness check or retry loop: it cannot be made reliable without the lock and the database
access that the issue service has.

Codes that have already been issued are stored as plain strings, so they stay valid and verifiable when a
generator is changed or uninstalled.

---

## Directory layout

A generator lives under `code/<name>/` inside the `customcert` directory, and its component name is
`customcertcode_<name>`. The name can use lower case letters and digits.

```
code/
  mygenerator/
    classes/
      generator.php                  <- \customcertcode_mygenerator\generator (required)
      privacy/
        provider.php                 <- privacy provider (required, a null_provider is usually enough)
    lang/
      en/
        customcertcode_mygenerator.php   <- 'pluginname' (required) and 'privacy:metadata'
    settings.php                     <- optional site-wide settings (see below)
    tests/
      generator_test.php             <- your tests
    version.php                      <- $plugin->component = 'customcertcode_mygenerator';
```

The string `pluginname` is the name shown in the lists, so it should describe the format, for example
`0123-4567-8901 (Digits with hyphens)`. When it is missing the name of the directory is shown.

Generators are found with `core_component::get_plugin_list('customcertcode')`, as elements are. There is no
registration step. A plugin without the class `\customcertcode_<name>\generator` implementing
`mod_customcert\code\generator_interface` is ignored.

---

## The interface

```php
namespace mod_customcert\code;

interface generator_interface {
    public function generate(generator_context $context): string;
}
```

`generate()` may be called several times for one certificate, as candidates can be rejected or already used. It
may also be called for a [preview](#preview-contract).

### The context

`mod_customcert\code\generator_context` is a small read-only object:

| Property | Type | Meaning |
|---|---|---|
| `customcert` | `stdClass\|null` | The `customcert` activity record, including `id` and `course`. Null for a preview of a template that does not belong to an activity, such as a site template. |
| `user` | `stdClass\|null` | The recipient. Always set when a certificate is issued; null for a preview that has no user. |
| `time` | `int` | The time of issue, or the current time for a preview. |
| `preview` | `bool` | True when the code is a sample that will never be stored. |
| `config` | `array` | The validated settings of this activity, with defaults applied. Empty for a generator without settings. |

Anything else you need, such as the course module or the course context, can be found from
`customcert->id` and `customcert->course` with the usual Moodle APIs.

---

## Calling the issue service

| Method | Use | Generator is called with |
|---|---|---|
| `issue_certificate($certificateid, $userid)` | Issue a certificate. Creates the issue, and its code. | `preview = false` |
| `generate_code($certificateid, $userid, $time)` | Get a code that is checked to be unused, without storing it. The code is not reserved, so `issue_certificate()` checks it again. Throws `errorgeneratingcode` after 10 candidates that are invalid or used. | `preview = false` |
| `generate_preview_code($certificateid, $user)` | Show a sample. No side effects, no uniqueness check, never throws. | `preview = true` |

`generate_code()` keeps the meaning it had, as the replacement of `certificate::generate_code()`. **Migration for
third-party elements:** if an element calls `generate_code()` to show a sample code in a preview, change it to
`generate_preview_code()`. Until it is changed, a preview with a generator that keeps a counter, such as a
sequential one, takes a number from the counter.

---

## Preview contract

The Code element shows a sample code in the template editor and in previews. For these the generator is called
with `$context->preview === true`. **A preview must have no persistent side effects**: a generator must not
consume or increment a counter, write to the database, a cache or a file, or otherwise change state. A sequential
generator should, for example, return `counter + 1` for a preview without storing the new value.

Code that shows a sample, such as a Code element in a preview, must call
`certificate_issue_service::generate_preview_code($certificateid, $user)`. It runs the generator with `preview`
set, does not check the code for use, and never fails. **Do not call `generate_code()` for a preview:** it gives a
code as issuing does, checked to be unused, and may throw.

A preview code is not checked for use and is never stored. If a generator fails during a preview, a random sample
is shown instead, so previews never fail.

Stateless generators, such as the bundled ones, can ignore the flag. A stateful generator must treat
`$context->preview` as the only signal that a call must not change state, and must not guess from anything else.

---

## Allowed output

A candidate is accepted only if all of the following are true:

* it is a non-empty string;
* it has at most **40** characters (`certificate_issue_service::CODE_MAX_LENGTH`, the length of
  `customcert_issues.code`);
* it uses only the characters `A-Z`, `a-z`, `0-9`, underscore (`_`) and hyphen (`-`).

The last rule is because the verification page and the QR code URL clean the code with `PARAM_ALPHANUMEXT`, so
a code with any other character could never be verified. Use `certificate_issue_service::is_valid_code()` to
check a string in your own tests.

Make the random part long enough that collisions are rare. Codes must not be guessable if the verification page is
open to everyone.

---

## Settings for each activity (optional)

A generator that needs settings also implements `mod_customcert\code\configurable_generator_interface`:

```php
public function get_default_config(): array;                                  // name => scalar
public function add_config_fields(MoodleQuickForm $mform, string $prefix): void;
public function validate_config(array $config): array;                        // name => error
public function normalise_config(array $config): array;                      // name => scalar
```

* **Setting names.** A setting name uses only `a-z` and `0-9`, and starts with a letter. The field of a setting is
  named from the name of the plugin and the setting, so an underscore in a setting could make the fields of two
  generators the same. A generator with other names is not used, and a debugging message says why.
* **Fields.** `add_config_fields()` adds fields to the activity form. Name each field `$prefix . $name`, where
  `$name` is a key of `get_default_config()`, and set its type. The plugin sets each default from
  `get_default_config()` and shows the fields only while your generator is selected, so do not call `hideIf()`
  yourself. Do not add `required` rules: the fields of generators that are not selected are submitted empty.
  Use a text type such as `PARAM_RAW_TRIMMED` and reject bad values in `validate_config()`, rather than a strict
  type that silently changes what the user typed.
* **Validation.** `validate_config()` receives the submitted values, with your defaults for any that are
  missing, and returns errors keyed by setting name. It runs when the form is submitted, and again whenever stored
  settings are read, because stored data is not trusted either. Invalid stored settings are not used: issuing
  rejects them (see [Uninstalling, upgrading and missing generators](#uninstalling-upgrading-and-missing-generators)),
  and only previews use the defaults instead. **Validate every value yourself, and do not rely on the form**: values also reach `validate_config()`
  and `normalise_config()` from restored backups and from code that saves an activity without a form, with no
  cleaning by the type of a field, and can be missing or of any type.
* **Normalising.** `normalise_config()` receives valid settings and returns every setting, typed. This is what is
  stored and what the generator is given.
* **Defaults.** `get_default_config()` may read your own site-wide settings, for example
  `get_config('customcertcode_mygenerator', 'prefix')`. Those are copied to a new activity when it is created, and
  changing them later does not change existing activities.

**Do not put secrets, or anything about a recipient, in the settings.** They are part of the activity backup in full,
including when the backup does not include user data.

Settings are stored as **JSON in one nullable text column**, `customcert.codegeneratorconfig`, beside the name of
the generator in `customcert.codegenerator`. This avoids a table for each generator and a schema change when a
generator adds a setting: a setting that is not stored takes its default. Keep settings small scalar values. The
column holds only the settings of the selected generator; they are replaced when another generator is chosen.

Site-wide settings for your generator, if it has any, go in `settings.php` in the directory of the plugin. It is
loaded with a `$settings` page, as for elements, under **Code generator plugins** in the certificate administration.
Validate site-wide defaults when they are saved, for example by extending `admin_setting_configtext` and overriding
`validate()`, as `prefixsuffix` does so that its prefix, suffix and length are checked together. Defaults that were
set in another way, such as with the command line, and are not valid, are ignored by that plugin, which then uses its
own defaults for all of its settings.

---

## Backup, restore and duplication

The name and settings of the generator are part of the activity backup, so duplicating an activity copies them.

When a backup is restored on a site where the generator is **not installed**, the restored activity uses the site
default generator with its default settings, and a warning is added to the restore log. A backup made before the
generator was chosen per activity, and one that has the old numeric code generation method, is restored with the
matching generator or the site default. Values that are in the backup, including null settings, are never replaced
by the site defaults.

Your plugin does not need backup code. The codes of issues are backed up with the issues, as before. Only
generators that are installed, not files left behind by one that was uninstalled, count as installed.

---

## Uninstalling, upgrading and missing generators

* The bundled generators (`alphanumeric`, `digitshyphens` and `prefixsuffix`) cannot be uninstalled. Other
  generators can.
* An activity whose generator is not installed **keeps its stored selection and settings**. When a certificate is
  issued or previewed it uses the site default generator instead, with that generator's own settings. The
  activity edit form lists the missing generator as "*name* (not installed)", so saving the form does not change
  it, and it is replaced only if the user picks another. Nothing is a fatal error.
* **This fallback is a decision, not an oversight.** Stopping every certificate from being issued because a plugin
  was uninstalled would be worse than issuing codes in another format. So that it is not silent, issuing logs a
  debugging notice once for each issue service, which is once for a request but can be more for a task that creates
  a service for each recipient. The settings page of the plugin also lists the generators that certificates use and
  that are not installed, with the number of certificates. It compares the names stored with the certificates to the
  installed plugins, without loading them, so it does not cover a generator that is installed but cannot be loaded,
  or that is not usable. Codes that were issued are never changed.
* Settings that are saved with an activity but cannot be used are different. Only null (nothing saved) means no
  settings, and the defaults of the generator are used. Anything else must be a JSON object, so an empty string, a
  blank string, JSON that cannot be decoded, a list such as `[]`, and settings that are not valid for the generator
  (wrong types, or failing `validate_config()`) cannot be used. An empty object `{}` is valid, and is all defaults.
  Issuing then fails with a `moodle_exception` (`errorinvalidgeneratorconfig`) and stores nothing, as
  a code would be issued that the certificate was not set up for. A certificate with no settings at all uses the
  defaults of the generator. Previews ignore invalid settings and use the defaults. Saving the activity form
  replaces them. A restore that finds them stores the defaults of the generator, and logs a warning.
* If no generator is installed at all, issuing fails with a `moodle_exception` (`errorcodegeneratorunavailable`)
  and previews show a random sample.
* Errors that a generator throws, including when its class is loaded, make it unavailable or are ignored, and do not
  affect other generators. A PHP fatal error, such as a method that is not compatible with the interface, cannot be
  caught and ends the request, so test your plugin before installing it. The administration pages (the site
  setting, the plugin management and the settings of the generators) list the installed plugins without loading any
  generator class, so an administrator can still reach them to uninstall a broken plugin. The pages that need a
  generator, which are the activity form, issuing and previews, load the classes, and are the ones a fatal error
  in a generator would stop.
* When you change the meaning of a setting, handle old stored values in `validate_config()` and
  `normalise_config()` (or accept and ignore them), because old JSON is read as it was stored. Unknown settings
  are ignored.
* Your own site-wide settings are removed when the plugin is uninstalled. The settings stored with activities are
  not, and are ignored while the generator is missing.

---

## Concurrency

Issuing a certificate to a user is done under a lock of the certificate and the user, so one user cannot be issued
two certificates at the same time. Your generator is called under that lock only, never under the lock described
next, so a slow generator delays nobody else.

Codes are not unique in the database: `customcert_issues.code` has a plain index, so that sites with duplicate codes
from before can upgrade. Instead, the issue service serialises the use of a code. For each valid candidate your
generator returns, it takes a short lock that all certificates share, checks that no issue has the code, inserts
the issue and releases the lock, which is always released, whatever happens. The lock is therefore held for one
indexed select and one insert. A candidate that is invalid or already used is discarded and another is requested,
up to 10 times, and no issue is stored unless a valid, unused code was found. If the lock cannot be acquired within
30 seconds, issuing fails with a `moodle_exception` (`errorlockingissue`) and nothing is stored.

The locks are always taken in the same order: the lock of the certificate and the user first, and the shared code
lock inside it. Nothing else is requested while the code lock is held, so they cannot deadlock.

The code lock can expire after 120 seconds on lock types that honour that, and some start counting before the lock
is acquired. If more than half of that has passed by the time the code has been checked, counting from before the lock
was requested, the issue is not stored with that code and another candidate is used.

**Issuing must be done outside a database transaction**, and `issue_certificate()` throws a `coding_exception`, before
it takes any lock, if it is called inside one. An issue stored inside a transaction is not visible to other requests
until it is committed, after the locks are released, so they could be given the same code, or create a second
issue for the user. Core does not issue inside a transaction: the completion override that issues a certificate
commits its own first. Code that overrides completion or issues certificates must do it before starting a
transaction. The transaction that Moodle's PHPUnit tests run in on PostgreSQL is not counted, as it is started by
the test harness, which the service recognises from where the transaction was started; a test that starts its own
transaction after `preventResetByRollback()` is.

The limits of this are:

* The guarantee holds only for certificates issued through `certificate_issue_service::issue_certificate()`, and when
  the site's lock factory is shared by all web servers (as the Moodle lock configuration must be for a cluster).
  Issues inserted by other means are not covered.
* A request that stalls, for longer than what is left of the lifetime of the lock, between the last check of how long
  it has held the lock and the insert can still store a code that another request was given after the lock expired.
  The window is the time between two statements, and only exists on lock types that expire locks.
* A generator's own state is not protected. A generator that hands out values from a counter must make the counter
  atomic itself (for example with its own lock or an atomic database update), because `generate()` is also called
  for candidates that are discarded, and is not run under any lock of yours.

---

## Security and privacy

* **Verification is public when it is enabled.** A code identifies a certificate on the verification page
  (`verify_certificate.php`, and the QR code of a certificate), which shows who the certificate was issued to and is
  available without logging in when the site setting for verifying certificates allows it. A code that can be
  guessed lets anyone list valid certificates and learn who holds them. **Prefer an unguessable random part**, as
  the bundled generators have. Do not build a code from a counter, a date, or the id of the recipient or of the
  certificate alone, and if you must have a predictable format, warn administrators to turn verification off.
* **Do not store secrets, or anything about a recipient, in the settings of an activity.** They are part of the activity backup in full,
  including when the backup does not include user data.
* **Validate every value yourself** in `validate_config()` and `normalise_config()`. Restores and code that saves an
  activity without a form pass values that no form field type has cleaned.

---

## Minimal example

A generator that adds the year to a random string, with a prefix setting:

```php
<?php
// code/yearcode/classes/generator.php
namespace customcertcode_yearcode;

use MoodleQuickForm;
use mod_customcert\code\configurable_generator_interface;
use mod_customcert\code\generator_context;

class generator implements configurable_generator_interface {
    public function generate(generator_context $context): string {
        // Stateless, so the preview flag is not needed.
        return $context->config['prefix'] . userdate($context->time, '%Y') . '-' . random_string(8);
    }

    public function get_default_config(): array {
        return ['prefix' => 'C'];
    }

    public function add_config_fields(MoodleQuickForm $mform, string $prefix): void {
        $mform->addElement('text', $prefix . 'prefix', get_string('prefix', 'customcertcode_yearcode'));
        $mform->setType($prefix . 'prefix', PARAM_RAW_TRIMMED);
    }

    public function validate_config(array $config): array {
        $prefix = $config['prefix'] ?? '';
        $valid = is_string($prefix) && strlen($prefix) <= 10 && clean_param($prefix, PARAM_ALPHANUMEXT) === $prefix;
        return $valid ? [] : ['prefix' => get_string('invalidprefix', 'customcertcode_yearcode')];
    }

    public function normalise_config(array $config): array {
        return ['prefix' => (string)($config['prefix'] ?? 'C')];
    }
}
```

`lang/en/customcertcode_yearcode.php` needs `pluginname`, `prefix`, `invalidprefix` and `privacy:metadata`;
`version.php` needs the component `customcertcode_yearcode`; and `classes/privacy/provider.php` is a
`null_provider`.

A stateful generator is the same, except that it returns the next number without storing it when
`$context->preview` is true.

---

## Testing your generator

* Test `generate()` with a `generator_context` built directly, for a normal issue and for `preview: true`.
* Assert that the output passes `certificate_issue_service::is_valid_code()` for every valid setting, including
  the longest.
* For a stateful generator, assert that a preview leaves the state unchanged.
* The bundled generators under `code/*/tests/` and the fixture `tests/fixtures/customcertcode_testgen/generator.php`
  are examples.

---

## Further reading

- [element_authoring.md](element_authoring.md) — element plugins, which use the same subplugin conventions.
- `code/prefixsuffix/` — the bundled generator with settings, a reference implementation.
