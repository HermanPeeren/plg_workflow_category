# Security review

The plugin is checked against every point of the Security section of the Joomla
Programmers Manual (<https://manual.joomla.org/docs/next/security/>), including the two
chapters it refers to: server-side form validation and Input.

This review is a **release step**: before a version is tagged, go through the checklist at
the end. The rules that can be checked automatically are tested on every run in
`tests/Unit/SecurityTest.php` (part of `composer test`, so of CI).

Last full review: 1.0.1, 2026-12-02.

## What is input here

1. **The plugin's parameters** (included / excluded workflows, start categories): filled
   in by a user who may manage plugins.
2. **The transition actions** (category, chooser groups, categories to choose from):
   filled in by a user who may edit workflows.
3. **The item form**: the category and the transition, posted by any user who may edit or
   create the item, in the backend or on the frontend. This is the input that matters: the
   plugin decides whether that user may change the category.

There are no own entry points: no controller, no AJAX endpoint, no file uploads, no
superglobals. The plugin only reacts to Joomla's events.

## Fundamentals

### No 1: all user input is evil

| Input | Filtered / validated | Where |
|---|---|---|
| Transition action fields | `integer` / `intarray` filters | `forms/action.xml`; enforced by `SecurityTest::testEveryActionFieldIsFiltered` |
| Included / excluded workflows | Normalised to positive integers; a workflow in both lists refused; only workflows of components with categories | `WorkflowFilter`, `WorkflowlistsRule`, `CategoryworkflowsRule` |
| Start categories | One per workflow; the category must belong to the workflow's component and lead to that workflow | `StartcategoriesRule` |
| The submitted category of an item | Compared with the stored one; a change is only kept for a user in the chooser groups of a transition that is valid for the item now (same workflow, from its current stage or "any", published) and that the user may execute (`core.execute.transition`), and only to an allowed category | `Category::onContentBeforeSave()`, `transitionOptions()`, `CategoryPolicy` |
| The submitted transition | Only used to look up its options, under the conditions above. Executing it stays Joomla's job (with its own permission check) | `Category::transitionOptions()` |

### No 2: client-side security is no security

The read-only category field is a convenience. The rule is enforced on the server, in
`onContentBeforeSave`, whatever the form sends; a Cypress spec posts a changed category
with the field read-only and checks that it is undone.

Exception: the batch dialog. Joomla 6.2 does not load workflow plugins for a batch (and
com_content's batch move sends no `onBeforeBatch`), so there the category is only disabled
in the browser. A hand-made request can batch-move an item; it needs `core.edit` on the item
and `core.create` in the target category, as any category change outside a workflow does.
See "Known limits".

### No 3: don't do your own crypto

There is no cryptography.

### No 4: no security by obscurity

The protections are documented here and in the code.

### No 5: reduce the attack surface

Core is used wherever it exists: the workflow component and its transition permission,
the Form system with its filters and rules, Table classes for storing, the query builder.
No own views, controllers or tables.

## Common vulnerabilities

### XSS

The plugin outputs only language strings (field descriptions and messages) and IDs. Workflow
titles in the plugin form and messages go through `Text::_()`; the list fields escape their
options. `SecurityTest::testMessagesAreLanguageStrings` checks that no message is a raw
variable.

Workflow titles in the form rules' messages are escaped: Joomla shows messages as HTML,
and core's workflow form has no filter on the title.

### SQL injection

All queries use the query builder with bound parameters (`bind()`, `whereIn()`) and quoted
names. `SecurityTest::testQueriesBindTheirValues` checks for `quote()` of variables and
values concatenated into queries.

### Unrestricted file uploads

None.

### CSRF

The plugin has no forms or entry points of its own; Joomla's forms carry and check the
token.

### Direct file access

Every PHP file starts with `defined('_JEXEC') or die;` (checked by `SecurityTest`).

### Dangerous functions

No `eval`, `exec`, `unserialize` etc. (checked by `SecurityTest`).

### Access control

- Changing the plugin or a transition needs the rights to manage plugins / workflows.
- Choosing a category needs: a chooser group of the transition, the right to execute the
  transition, edit rights on the item and the right to create items in the chosen category
  (both checked by Joomla before the save; the latter since 6.2.1, the minimum version).
  The chosen category must exist, belong to the component and not be archived or trashed
  (`Category::isUsableCategory()`).
- Moving an item with a transition is done by the transition, which Joomla only runs for a
  user who may execute it. Like Joomla's own workflow plugins, nothing else is checked:
  the right to execute such a transition is the right to move items into its category.

## Known limits

- Batch moves are not checked on the server, and a batch copy does not use the start
  category (see above and `docs/development.md`).
- A chosen category stays when another plugin stops the transition it was chosen with.

## Reviews

- 1.0.1 (2026-12-02): an independent code review and a walk through the manual's Security
  section. Fixed: the chosen category is checked to exist, to belong to the component and
  not to be archived or trashed; Joomla 6.2.1 is the minimum (its category permission
  check); a failed move logs the reason instead of showing a database message; the
  plugin's settings fields have filters. Documented: batch moves and copies, a vetoed
  transition, "execute transition" as the right to move.

## Release checklist

- [ ] `composer test` passes, including `SecurityTest`.
- [ ] `composer analyse` passes.
- [ ] The Cypress specs pass on the development site.
- [ ] New form fields have a filter, and the values are validated where they are used.
- [ ] New queries use `bind()` / `whereIn()`.
- [ ] New output is a language string or escaped.
- [ ] Any new way to change an item's category is checked on the server.
- [ ] Dependencies: `composer audit` reports nothing.
- [ ] Walk through the manual's Security section once more for anything new.
- [ ] Set "Last full review" above to the version and date.
