# Draft: joomla-cms pull request

Branch `feature/workflow-plugins-per-workflow` on HermanPeeren/joomla-cms, based on
`6.3-dev`. Not opened yet: to be reviewed first. Checked before: no issue or PR asks for
per-workflow include/exclude (related: #35476 closed, per component; #45968 open, the
category plugin; #48480 open, automated transitions, also changes WorkflowPluginTrait).

Open it with:

```
gh pr create --repo joomla/joomla-cms --base 6.3-dev --head HermanPeeren:feature/workflow-plugins-per-workflow
```

---

### Summary of Changes

A workflow plugin now works in every workflow of the components it supports. Sites with
several workflows often want an action only in some of them: notify the editors in the
"News" workflow but not in "Blog", or publish in one workflow and leave publishing manual
in another.

This adds two optional parameters to workflow plugins, **Included Workflows** and
**Excluded Workflows**:

- both empty: the plugin works in all workflows, as now (no change for existing sites);
- included not empty: only in those workflows;
- excluded: never in those workflows.

A workflow cannot be in both lists: the new `Workflowlists` form rule refuses it and names
the workflows. Should it happen anyway, exclusion wins.

Changes:

- `WorkflowPluginTrait`: `checkIncludedAndExcludedWorkflows(int $workflowId)` and
  `checkTransitionWorkflow($transition)`. `enhanceWorkflowTransitionForm()` adds a
  plugin's actions only to transitions of workflows the plugin works in.
- New form field `Workflows` (all workflows: "Basic Workflow (Articles, 1)") and form rule
  `Workflowlists`.
- The notification, publishing and featuring plugins get both parameters and check them in
  `onWorkflowBeforeTransition` / `onWorkflowAfterTransition`.
- Unit test for the rule.

Third-party workflow plugins using the trait get the check for their transition form for
free; they add the two fields to their manifest and call `checkTransitionWorkflow()` in
their transition events.

### Testing Instructions

1. Enable workflows for articles. Create a second workflow, e.g. "Editorial", with a
   transition that has a notification.
2. In Plugins → Workflow - Notification, set Included Workflows to "Editorial".
3. Edit a transition of the Basic Workflow: the Notification tab is gone. Edit one of
   "Editorial": it is there.
4. Run a transition in each workflow: only the "Editorial" one sends a notification.
5. Put "Editorial" in both lists and save the plugin: the save is refused with a message
   naming the workflow.
6. Empty both lists: everything works as before.

Repeat 2–4 for Publishing and Featuring.

### Actual result BEFORE applying this Pull Request

Workflow plugins act in all workflows of a component.

### Expected result AFTER applying this Pull Request

Workflow plugins act only in the workflows set in their parameters; with no workflows set,
as before.

### Points for the maintainers

- **Publishing and featuring** also act outside transitions: they make the item's state /
  featured field read-only and block other changes (`onContentPrepareForm`,
  `onContentBeforeChangeState`, `onContentBeforeSave`, ...), based on "functionality used"
  per component, not per workflow. This PR limits only their transitions. Limiting the rest
  per workflow means looking up the item's workflow in those events; I can add that if
  wanted, but it changes what "functionality used" means.
- **Batch move** (not in this PR): `AdminModel::batchMove()` imports only the content and
  system plugins, so a workflow plugin's `onBeforeBatch` never runs for a batch move.
  `workflowCleanupBatchMove()` does import them. Importing the workflow group in
  `batchMove()` when workflows are on would let workflow plugins guard it.

### Link to documentations

- [ ] Docs PR for the manual (workflow plugins: the two parameters and the trait methods)
- [ ] No documentation changes for docs.joomla.org needed
