# AI Agent Instructions

## General principles

Keep changes small, focused, and maintainable.

- Make the smallest change necessary to complete the task.
- Fix the underlying problem without redesigning unrelated code.
- Do not introduce unnecessary abstractions, interfaces, services, or helpers.
- Avoid unrelated refactoring, cleanup, formatting, and speculative improvements.
- Follow existing repository patterns unless there is a concrete reason not to.
- Do not expand the scope of a task without being asked.
- If something is already implemented, explain this rather than making unnecessary changes.

## Before making changes

- Read the relevant issue and discussion when available.
- Inspect the existing implementation and relevant tests before proposing a solution.
- Check whether the problem has already been fixed.
- Identify the smallest appropriate change.
- Consider backwards compatibility with existing installations, data, and third-party element plugins.
- Check the working tree before editing. Preserve existing changes that are unrelated to the task.

## Architecture

Consult the documentation relevant to the change, where available on the target branch.

- `docs/element_authoring.md` for creating or changing element plugins.
- `docs/element_migration_v2.md` for element API compatibility and migrations.
- `docs/element_payload_interface.md` for element payloads, normalisation, and persistence.
- Reuse existing access checks, repositories, services, and element contracts rather than creating parallel implementations.

## Backwards compatibility

- Respect the Moodle version and compatibility requirements of the target branch.
- Do not remove or change released public APIs or subplugin contracts unless explicitly required.
- Preserve existing stored data formats and upgrade paths.
- Do not introduce features or APIs unavailable in the target Moodle or PHP version.
- Do not backport changes to other branches unless explicitly requested.
- Keep compatibility work limited to the versions supported by the target branch.

## Git commits

Keep commit messages concise.

- Use a short imperative subject line.
- Include the relevant issue number when one exists.
- Add a commit body only when it provides necessary context.
- Do not include Co-Authored-By trailers.
- Do not mention Claude, Anthropic, AI, or automated assistance in commits.
- Do not add generated-by attribution or similar metadata.
- Do not write long summaries of every file changed.

Examples:

```text
Fix certificate generation for unenrolled users (#773)
Preserve legacy element compatibility (#954)
Add regression tests for certificate downloads (#934)
```

## Git workflow

Work only on the currently checked-out branch and its task branch unless explicitly instructed otherwise.

- At the start of a task, identify the current Git branch.
- Treat the current branch as the target for the task.
- If on `main` or a `MOODLE_*_STABLE` branch, create a separate task branch based on the current branch.
- Always append a version suffix to task branch names based on the target branch:
    - For `main`, use `-main`.
    - For `MOODLE_XXX_STABLE` branches, derive the suffix by interpreting the three-digit version code as a major version (first digit) followed by a two-digit minor version (last two digits). Remove the leading zero from the minor version, but preserve a minor version of zero as `0`.
    - Examples:
        - `MOODLE_405_STABLE` → `-45`
        - `MOODLE_500_STABLE` → `-50`
        - `MOODLE_501_STABLE` → `-51`
        - `MOODLE_502_STABLE` → `-52`
        - `MOODLE_503_STABLE` → `-53`
        - `MOODLE_600_STABLE` → `-60`
        - `MOODLE_601_STABLE` → `-61`
        - `main` → `-main`
- Use the naming format `issue-<number>-<description>-<version>` when an issue number exists.
- For tasks without an issue number, use `task-<description>-<version>`.
- Determine the version suffix from the original target branch, not the task branch.
- If already on a task branch for the current task and target version, continue using it. Do not append the suffix again.
- If the current task branch belongs to a different task or target version, stop and ask before making changes.
- Do not switch to another release branch unless asked.
- Do not backport changes to other branches unless asked.
- Keep all commits for the task on its task branch.
- Do not merge into the target branch.
- Do not push, force-push, merge, or open a pull request unless explicitly asked.
- Leave the task branch ready for review.
- For review-only tasks, inspect the supplied branch or diff without creating a branch, switching branches, or making commits.

## Code comments and documentation

Keep comments concise and useful.

- Prefer clear code over explanatory comments.
- Only add comments that explain non-obvious intent, constraints, or edge cases.
- Do not narrate straightforward code.
- Do not add comments solely to explain changes made in the current task.
- Preserve useful existing comments and PHPDoc unless incorrect.
- Follow Moodle coding style and required PHPDoc conventions.
- Do not create unnecessary documentation or lengthy implementation summaries.

## Security

Follow [Moodle's security guidelines](https://moodledev.io/general/development/policies/security) when changing request handlers, forms, web services, callbacks, file handling, or access to user data.

- Authenticate users and check access to the relevant course or activity using `require_login()` or the appropriate Moodle API, except for intentionally public functionality.
- Enforce the relevant capabilities from `db/access.php` using `require_capability()` or `has_capability()` in the correct context. Do not rely on role names, client-side checks, or hidden UI controls for authorisation.
- Protect state-changing browser requests with POST and Moodle's sesskey validation (`require_sesskey()`, `confirm_sesskey()`, or the existing protection provided by Moodle's Form or AJAX APIs). Calling `sesskey()` alone does not validate a request.
- Do not introduce state-changing GET requests. Do not indiscriminately apply browser-specific sesskey checks to token-authenticated web services or CLI tasks.
- Validate inputs with `required_param()`, `optional_param()`, Moodle form validation, or the appropriate API and `PARAM_*` types. Use the returned cleaned values and validate application-specific constraints.
- For external functions, validate parameters and the relevant context using `validate_parameters()` and `validate_context()`, and enforce the required capabilities before accessing or modifying protected data.
- Do not trust supplied IDs. Check that records belong to the authorised context, course, certificate, template, page, or user as appropriate. Parameter validation is not authorisation.
- Use Moodle's DML API and bound SQL parameters. Do not concatenate untrusted values into SQL.
- Escape or format output correctly for its destination, including HTML, Mustache, JavaScript, and PDF rendering. Avoid unescaped output unless the content is explicitly trusted and the required permissions are enforced.
- Use Moodle's File API, validate uploaded or imported files, and check access to the correct context, file area, and item before serving files.
- Respect relevant group restrictions, activity availability, certificate issuance permissions, and privacy requirements. Do not expose personal data through output, exports, notifications, or logs unnecessarily.
- Add focused regression tests for security-sensitive changes, including both permitted and denied operations where practical.
- Do not weaken security checks merely to make tests pass.

### Custom Certificate security invariants

- When an authorised template is available, use scoped lookups such as `element_repository::get_for_template_or_fail()`. Verify the ownership chain between templates, pages, and elements.
- Check the relevant permissions for both source and destination when copying or loading templates. Preserve the distinction between permission to manage a template and permission to use it as a source.
- Preserve access policy across web, mobile, reports, bulk downloads, and email delivery. Reuse existing access helpers where appropriate.
- Check access to the actual certificate recipient and issue, not just the certificate activity. Do not expose another user's certificate or user data without authorisation.
- Preserve intentionally public certificate verification behaviour without broadening access or disclosing additional information.
- Consult existing security regression tests, particularly `ownership_invariant_test.php`, `save_element_security_test.php`, `template_authorisation_test.php`, and `download_access_test.php`, where present on the target branch.

## Testing

- Add or update focused regression tests for bug fixes where practical.
- Test the behaviour being changed, including relevant edge cases.
- Prefer existing test infrastructure and conventions.
- Run relevant PHPUnit, Behat, JavaScript, and code-quality checks where available.
- Check `.github/workflows/moodle-ci.yml` for the applicable Moodle version, supported PHP versions, databases, and CI checks on the target branch.
- Use the existing Moodle test environment and plugin-specific test commands. Do not assume that the plugin checkout is the Moodle root or that a test environment is installed.
- Run `php tools/check_element_ownership_lookups.php` from the plugin root when changing request-facing element access, if the tool exists on the target branch.
- Prefer focused tests during development and run relevant broader checks on the final changes where practical.
- Do not modify unrelated tests merely to make a change pass.
- Report which checks were run and which could not be run.
- Never claim tests passed unless they were actually executed.

## Code review

When performing a code review:

- Identify the original task, target branch, and base revision. Review all relevant committed, staged, unstaged, and untracked changes.
- Prioritise correctness, security, regressions, backwards compatibility, and data integrity.
- Inspect relevant callers, affected subplugins, and existing tests rather than reviewing changed lines in isolation.
- Apply the Moodle security requirements and Custom Certificate security invariants above.
- Check for meaningful performance regressions, particularly unnecessary database queries or queries inside loops.
- Identify missing regression coverage for meaningful behavioural changes.
- Report actionable findings with severity, file and line references, and an explanation of the impact.
- Distinguish demonstrated defects from uncertainties or optional suggestions. Avoid unrelated refactoring and subjective style findings.
- Do not modify code unless explicitly asked to fix findings.
- When re-reviewing changes, verify previous fixes and check for newly introduced regressions.
- Do not invent findings. State explicitly when no actionable issues were found.

## Changelog

Update `CHANGES.md` when making a user-facing bug fix, adding a feature, or introducing a meaningful behavioural change.

- Follow the existing changelog format and categories.
- Write concise entries describing the change from the user's perspective.
- Include the relevant issue number when one exists.
- Do not add entries for tests, documentation-only changes, internal refactoring, or routine maintenance unless they have a meaningful impact on users.
- Do not duplicate existing entries.

### Stable branches

For `MOODLE_*_STABLE` branches:

- Add changes to the latest `Unreleased` section if one exists.
- Otherwise, create a new `Unreleased` section at the top of the changelog, after the introductory text.
- Use the next patch version after the latest released version.
- Follow the format `## [5.3.5] - Unreleased` (adjust the version for the target branch).
- Add entries under appropriate headings, such as `Added`, `Changed`, `Fixed`, or `Security`.
- Do not modify changelog entries for released versions.
- Do not bump `version.php` or assign a release date.

### Main branch

For `main`:

- Only update `## [6.0] - [Unreleased]` for changes specific to Moodle 6.0 or the main branch.
- Do not add routine bug fixes or features that are also intended for supported stable branches to this section.
- Do not create a new version section for routine changes on `main`.
- Preserve the existing changelog history.

## Releases

- Do not bump plugin versions or prepare releases unless explicitly requested.
- Do not modify unrelated release metadata.

## Final response

Keep the final summary brief.

- Explain what changed and why.
- Mention the tests performed.
- Identify any remaining limitations or risks.
- Do not provide a lengthy file-by-file summary unless requested.

## Temporary files and disk usage

- Reuse existing development tools and dependencies where possible.
- Avoid repeatedly installing XO, TypeScript and other npm tools
  into temporary directories.
- Remove task-specific `node_modules`, temporary Moodle installations,
  Behat data and generated test artifacts after completing a task,
  including review-only tasks.
- Clean up only temporary files and directories created by the
  current task.
- Preserve uncommitted work and required review artifacts.
- Do not modify or delete shared environments or another agent's
  temporary files.
- Clean up temporary environments even when tests fail.
