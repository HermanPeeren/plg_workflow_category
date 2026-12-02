# Drafts: workflow plugins per workflow (joomla-cms)

The core change is ready on branch `feature/workflow-plugins-per-workflow` of
HermanPeeren/joomla-cms (based on `6.3-dev`). The order, as for every new joomla-cms
feature:

1. Post the **feature request** (below) in the joomla-cms discussions, category
   "1. Feature Evaluation". Nothing is posted yet.
2. After the maintainers approve it: open the **pull request** with the text below (the PR
   template), the Manual pull request, and the user guide and help texts.

Checked before writing: no feature request, issue or PR asks for this (related, but
different: #35476 per component, closed; #45968 the core category plugin; #48480
automated transitions).

---

## 1. Feature request

**Title:** Workflow plugins: choose the workflows a plugin works in

**Problem**

A workflow plugin (Publishing, Featuring, Notification, or a third-party one) works in
every workflow of a component. A site with several workflows can't say "send
notifications in the *News* workflow, not in *Blog*", or "publish through transitions in
*Editorial*, but let authors publish their own blog posts directly".

**Proposed solution**

Two parameters for every workflow plugin: **Included Workflows** and **Excluded
Workflows**.

- Both empty: the plugin works in all workflows, as now.
- Included workflows set: only in those. Excluded workflows: never in those.
- A workflow can't be in both lists; the plugin form says so.

In a workflow the plugin doesn't work in, its actions don't show on the transitions and
nothing happens. For Publishing and Featuring, the state and featured fields can then be
changed as usual (in the edit form and the list), only for the articles in those
workflows.

**Benefit**

Different workflows can behave differently, without disabling a plugin for the whole
site. Third-party workflow plugins get the same two parameters through
`WorkflowPluginTrait`.

**Backwards compatible**

Yes. Without the new parameters every plugin works as before.

**Implementation**

I have a pull request ready (core, the three core workflow plugins, com_content's list
view and batch move, unit tests, and the documentation in the Manual). I'll submit it
once this is approved.

---

## 2. Pull request (PR template)

**Title:** [6.3] Workflow plugins: included and excluded workflows

```markdown
Pull Request resolves # .

- [x] I read the [Generative AI policy](https://developer.joomla.org/generative-ai-policy.html) and my contribution is either not created with the help of AI or is compatible with the policy and GNU/GPL 2 or later.

### Summary of Changes

Feature request: #TODO (approved).

Workflow plugins get two parameters, **Included Workflows** and **Excluded Workflows**. Both empty: the plugin works in all workflows, as before. Otherwise it works only in the included workflows and never in the excluded ones. A workflow in both lists is refused by the new form rule `Workflowlists`.

- `WorkflowPluginTrait`: `enhanceWorkflowTransitionForm()` only adds a plugin's actions to transitions of workflows it works in. New methods for the plugins' own events: `checkTransitionWorkflow()`, `checkItemWorkflow()`, `checkItemsWorkflow()`, `checkAllWorkflowsOfExtension()`, `checkFunctionalityUsedWorkflow()`, `checkIncludedAndExcludedWorkflows()`, `getWorkflowIdOfItem()`.
- New form field `Workflows` (all workflows: "Basic Workflow (Articles, 1)") and form rule `Workflowlists`.
- `WorkflowServiceTrait::isFunctionalityUsedInWorkflow()`: whether a plugin manages a functionality (e.g. `core.state`) in one workflow; the `onWorkflowFunctionalityUsed` event gets the argument `workflowId`. `Workflow::getWorkflowIdByCategory()`.
- Workflow - Publishing, Featuring and Notification: the two parameters. Publishing and Featuring check the item's workflow in the item form, on save, on state / featured changes and in versioning; their list toolbar buttons are only hidden when they work in all workflows of the component.
- com_content: the state and featured toggles in the article list and saving "featured" follow each article's workflow.
- Batch: models with workflows load the workflow plugins before a batch (`WorkflowBehaviorTrait::workflowBeforeBatch()`), and com_content's `batchMove()` triggers `onBeforeBatch` like `AdminModel::batchMove()`, so a workflow plugin can guard a batch move.
- Unit tests for the rule and the trait's checks.

Backwards compatible: without the new parameters, everything works as before.

### Testing Instructions

1. Articles: Options → Integration: Enable Workflow = Yes.
2. Workflows: create a workflow "Editorial" with stages Draft and Published and a transition "Publish" (Draft → Published) with Publishing = Published and Featuring = Featured. Create a category "Editorial" that uses this workflow. Create an article in it and one in Uncategorised (Basic Workflow).
3. Plugins: Workflow - Publishing and Workflow - Featuring: Included Workflows = Editorial. Save.
4. Transitions: edit a Basic Workflow transition: no Publishing and Featuring options. Edit "Publish" of Editorial: they are there.
5. Articles list: the Basic article's status and featured buttons can be toggled; the Editorial article's are disabled. Select the Editorial article and click Publish in the toolbar: refused ("Please use a workflow transition").
6. Edit the Basic article: Status and Featured are normal fields; change both and save: saved. Edit the Editorial article: they are read-only; run the "Publish" transition: published and featured.
7. Edit the Basic article and run the Basic Workflow transition "Publish & Feature": the status and featured state don't change (the plugins don't work in this workflow).
8. Plugin Workflow - Publishing: put Editorial in both Included and Excluded Workflows and save: refused, with the workflow's name.
9. Empty both lists in both plugins: everything works as before the PR (all workflows).
10. Workflow - Notification: Included Workflows = Editorial: a Basic Workflow transition sends no notification, an Editorial one does.

### Actual result BEFORE applying this Pull Request

A workflow plugin works in all workflows of a component. Publishing and Featuring lock the state and featured fields of all articles.

### Expected result AFTER applying this Pull Request

A workflow plugin works only in the workflows set in its parameters (all workflows when none are set). Publishing and Featuring lock the state and featured fields only of articles in those workflows.

### Link to documentations
Please select:
- [x] Documentation link for guide.joomla.org: TODO
- [ ] No documentation changes for guide.joomla.org needed

- [x] Pull Request link for manual.joomla.org: TODO
- [ ] No documentation changes for manual.joomla.org needed
```

The Manual pull request is ready on branch `docs/workflow-plugins-per-workflow` of
HermanPeeren/Manual-Joomla (base: joomla/Manual `main`): `updates/62-63/new-features.md`
and the new page `docs/building-extensions/plugins/plugin-examples/workflow-plugin.md`
(with a tested example plugin, Workflow - Access). Fill in the core PR number there
("PR: TODO") once the core PR exists.

---

## 3. User guide (guide.joomla.org, edited on the site)

For the page about workflows / workflow plugins:

> ### Workflow plugins in some workflows only
>
> The workflow plugins (Workflow - Publishing, Workflow - Featuring, Workflow -
> Notification) work in all workflows. To use a plugin in some workflows only, open it in
> **System → Plugins** and set:
>
> - **Included Workflows**: the plugin works only in these workflows.
> - **Excluded Workflows**: the plugin does nothing in these workflows.
>
> Leave both empty to use the plugin in all workflows. A workflow can't be in both lists.
>
> In a workflow the plugin doesn't work in, its options are not shown on the transitions,
> and executing a transition doesn't do its action. For Workflow - Publishing and Workflow -
> Featuring this also means: the articles in that workflow can be published and featured
> as without workflows, in the article and in the list of articles.
>
> Example: an "Editorial" workflow where articles are published by a transition, and a
> "Blog" workflow where authors publish their own posts. Set Included Workflows of
> Workflow - Publishing to "Editorial".

---

## 4. Help screens (docs.joomla.org)

The help screen of a workflow plugin's edit form shows the wiki page
`Chunk4x:Extensions_Plugin_Manager_Edit_Workflow_Group` (via
`Help5.x:Plugins:_Name_of_Plugin`). Its current text per plugin is: description,
"Extension Whitelist.", "Extension Blacklist.". Add two lines to each of the three plugins
(Workflow - Featuring, Workflow - Notification, Workflow - Publishing), after "Extension
Blacklist.":

> - **Included Workflows.** The plugin works only in these workflows. Empty: in all
>   workflows, except the excluded ones. (Joomla 6.3 and later)
> - **Excluded Workflows.** The plugin does nothing in these workflows. A workflow cannot be
>   both included and excluded. (Joomla 6.3 and later)

The wiki page uses the Translate extension: edit the English source and mark it for
translation. The page couldn't be read here (Cloudflare check), so the exact wikitext
markup still has to be matched when editing.
