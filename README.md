# Workflow - Category

A Joomla 6 workflow plugin: **transitions set the category of an item**, in the workflows
you choose.

In a workflow the plugin works in:

- a transition can move the item to a category (for instance Draft → Review → Published);
- users in the transition's **"May Choose the Category"** groups choose the category
  themselves when they save the item with that transition (a publisher picks the section
  an article is published in), optionally limited to some categories and their
  subcategories; the transition's own category is then not applied;
- everybody else sees the category field read-only, and a category change that comes in
  anyway is undone;
- a new item starts in the **start category** of its workflow, if one is set.

In the other workflows the plugin does nothing: the category is edited as usual.

## Included and excluded workflows

Like Joomla's own workflow plugins, the plugin can be limited to components (Allowed /
Forbidden Extensions). It can also be limited to workflows:

| Included Workflows | Excluded Workflows | The plugin works in |
|---|---|---|
| empty | empty | all workflows |
| some | empty | only those |
| empty | some | all except those |
| some | some | the included ones that are not excluded |

A workflow cannot be both included and excluded: the plugin form refuses to save that. The
plugin only works in workflows of components that have categories; the form refuses
others in Included Workflows.

This part is a trait that extends Joomla's `WorkflowPluginTrait`
(`src/plugins/workflow/category/src/Workflow/`). It is proposed for Joomla core; until
then every Yepr workflow plugin carries its own copy.

## Installing

Download the zip of the latest [release](https://github.com/HermanPeeren/plg_workflow_category/releases)
and install it in System → Install → Extensions. Updates then come through Joomla's
update system.

The plugin is installed **disabled**: once enabled, it makes the category read-only in
every workflow it works in. So first set:

1. **Included / Excluded Workflows** (Plugins → Workflow - Category);
2. optionally **Start Categories**: per workflow, the category new items start in (it must
   be a category of that workflow);
3. per transition (Workflows → the workflow → Transitions → Actions): the **Category**,
   and optionally **May Choose the Category** and **Categories to Choose From**.

Then enable the plugin.

Requires Joomla 6.2.1 or later and PHP 8.3 or later.

## Known limits

- **Batch move and copy.** Joomla 6.2 does not load workflow plugins during a batch, so
  the plugin cannot check one on the server. It disables the category of the batch dialog
  in the list view, for all items of the component (as core's proposed plugin does), but
  that is in the browser only: a user with edit rights on an item can still batch-move it
  with a request made by hand, and a batch copy does not use the start category. Items in
  other workflows can still be moved in their edit form.
- **A chosen category stays when the transition does not run.** The choice is saved with
  the item; Joomla runs the transition afterwards. If another plugin stops that transition,
  the item keeps the chosen category in its old stage.
- **"Execute transition" is "may move".** A transition that moves items is only checked
  for the right to execute it, as Joomla's own workflow plugins do: give that right only
  to who may move items into its category.
- A transition that moves an item to a category that already has an item with the same
  alias stops with a message; change the alias and run it again.

See [docs/development.md](docs/development.md) for development, and
[docs/security-review.md](docs/security-review.md) for the security review.

## Origin

Based on the plugin proposed for Joomla core in
[joomla/joomla-cms#45968](https://github.com/joomla/joomla-cms/pull/45968) by Dileep Adari,
as used for the workflow of the Joomla User Guide and the Joomla Community Magazine, and
described in the Magazine article
[Custom plugins, part 3: a workflow plugin](https://magazine.joomla.org/issues/2026/july-2026/custom-plugins-part-3-workflow-plugin).

## License

GNU General Public License version 3 or later; see [LICENSE](LICENSE).
