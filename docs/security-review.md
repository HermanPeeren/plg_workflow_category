# Security review

The plugin is checked against every point of the Security section of the Joomla
Programmers Manual (<https://manual.joomla.org/docs/next/security/>), including the two
chapters it refers to: server-side form validation and Input.

This review is a **release step**: before a version is tagged, go through the checklist at
the end. The rules that can be checked automatically are tested on every run in
`tests/Unit/SecurityTest.php` (part of `composer test`, so of CI).

Last full review: 1.0.0, 2026-12-02.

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

Exception: the batch dialog. Joomla does not load workflow plugins for a batch move, so
there the category is only disabled in the browser. A hand-made request can batch-move an
item; it needs `core.edit` on the item, as any category change in the edit form outside a
workflow does. See "Known limits".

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
  transition, and edit rights on the item (checked by Joomla before the save).
- Moving an item with a transition is done by the transition, which Joomla only runs for a
  user who may execute it.

## Known limits

- Batch moves are not checked on the server (see above and `docs/development.md`).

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
