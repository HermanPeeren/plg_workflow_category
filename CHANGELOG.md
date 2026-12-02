# Changelog

## 1.0.1 (2026-12-02)

Security review: an independent code review and the manual's Security section.

- A category chosen with a transition must exist, belong to the component and not be
  archived or trashed.
- Requires Joomla 6.2.1, which checks the right to create items in the category an item
  is moved to.
- A move that fails logs the reason instead of showing it (it can be a database message).
- The plugin's settings fields have input filters.
- Documented: batch moves and copies are only blocked in the browser; a chosen category
  stays when another plugin stops the transition; the right to execute a moving
  transition is the right to move.

## 1.0.0 (2026-12-02)

First version as its own repository, based on the plugin of joomla/joomla-cms#45968.

- Included / Excluded Workflows: the plugin works only in the workflows you choose; a
  workflow in both lists is refused.
- Only for components with categories; checked in the plugin form and at run time.
- Start categories: per workflow, the category new items start in.
- May Choose the Category: per transition, user groups that choose the category
  themselves when they save with that transition, optionally limited to some categories.
- A category change by anybody else is undone on the server (also for the frontend form).
- Generic for components with categories, instead of com_content only.
- Clear message when a move fails because of a duplicate alias.
- Update server (updates.xml) and releases on GitHub.
