# Changelog

## 1.0.0 (not released yet)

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
