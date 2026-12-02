# Developing the Workflow - Category plugin

## Layout

`src/` is the root of the installable package, laid out as it will be on a site:

```
src/
  category.xml                         the manifest; <files folder="plugins/workflow/category">
  script.php                           install script (a service provider): Joomla 6.2.1 / PHP 8.3 checks;
                                       leaves the plugin disabled on install
  media/plg_workflow_category/js/      disable-category-batch.js (the batch dialog's category)
  plugins/workflow/category/
    services/provider.php              the composition root: builds the plugin lazily
    forms/action.xml                   the transition actions: category, chooser groups, categories to choose from
    language/en-GB/                    plg_workflow_category(.sys).ini
    src/
      Extension/Category.php           the plugin: the events
      Policy/CategoryPolicy.php        the decisions (who sets the category, to what), plain PHP
      Workflow/WorkflowFilter.php      included / excluded workflows, plain PHP
      Workflow/WorkflowFilterTrait.php Joomla's WorkflowPluginTrait + the workflow filter
      Field/WorkflowsField.php         list of all workflows (type="Workflows")
      Field/WorkflowcategoriesField.php categories of the components with workflows (start categories)
      Rule/WorkflowlistsRule.php       no workflow both included and excluded
      Rule/CategoryworkflowsRule.php   the above, and only workflows of components with categories
      Rule/StartcategoriesRule.php     one start category per workflow, of that workflow
tests/
  Unit/                                PHPUnit, no Joomla, no database
  Support/Package.php                  where the package's parts are, read from the manifest
  cypress/                             specs against the development site
build/build.php                        zips src/ into build/plg_workflow_category-<version>.zip
tools/                                 install-local.php, setup-test-site.php, add-update.php, phpstan-bootstrap.php
updates.xml                            the update server (Joomla reads it from main)
```

The namespace is `Yepr\Plugin\Workflow\Category`.

Form field and rule type names are one capitalised word (`Workflows`, `Workflowlists`):
Joomla's `FormHelper` turns CamelCase into sub-namespaces.

## The events

| Event | What the plugin does |
|---|---|
| `onContentPrepareForm` | transition form: adds the actions (only in a workflow the plugin works in, of a component with categories); item form: category read-only, unless the user may choose it in a transition from the current stage |
| `onContentBeforeSave` | new item: the start category of its workflow; existing item: undoes a category change, unless the user may choose it with the transition they save with |
| `onWorkflowAfterTransition` | moves the items to the transition's category, except an item whose category the user just chose |
| `onAfterDisplay` | list view: disables the category in the batch dialog |
| `onBeforeBatch` | keeps items in their category on a batch move — only effective if Joomla loads workflow plugins for a batch, which 6.2 does not |

The frontend edit form saves with context `com_content.form`; the plugin takes the context
from the table (`getTypeAlias()`), which is `com_content.article` in both.

## The development site

`/joomla` holds Joomla 6.2.2, installed and git-ignored:

- URL: http://localhost/plg_workflow_category/joomla (WAMP's Apache);
- database `jlatest-workflow-category` (user `root`, no password), table prefix `jwc_`;
- the admin login is the one you install it with (see `cypress.env.json`).

To set it up again from scratch (check the latest stable release first with
`gh release view --repo joomla/joomla-cms --json tagName --jq .tagName`):

```bash
curl -sSL -o joomla.tar.gz https://github.com/joomla/joomla-cms/releases/download/6.2.2/Joomla_6.2.2-Stable-Full_Package.tar.gz
mkdir -p joomla && tar -xzf joomla.tar.gz -C joomla && rm joomla.tar.gz
mysql -uroot -e 'CREATE DATABASE `jlatest-workflow-category`'
php joomla/installation/joomla.php install -n --site-name="Workflow Category dev" --admin-user=Admin --admin-username=<user> --admin-password=<password> --admin-email=admin@example.invalid --db-type=mysqli --db-host=localhost --db-user=root --db-pass= --db-name=jlatest-workflow-category --db-prefix=jwc_
rm -rf joomla/installation
mysql -uroot jlatest-workflow-category -e "UPDATE jwc_guidedtours SET autostart = 0"
composer install-local
php tools/setup-test-site.php
```

The guided tours' auto-start is switched off because the "Welcome to Joomla" tour takes
the browser to the dashboard, away from the form a spec is on.

`tools/setup-test-site.php` switches workflows on for articles and creates (once) a
workflow "Editorial [test]" with Draft, Review and Published, its categories, three
transitions with category actions, and the plugin's parameters: only that workflow, Draft
as start category. The Basic Workflow is left alone, so the specs can check that the
plugin does nothing there. It prints the IDs as JSON; the Cypress specs run it first.

## Commands

| Command | What it does |
|---|---|
| `composer test` | PHPUnit, including `PackageTest` and `SecurityTest` |
| `composer analyse` | PHPStan, level 8 with deprecation rules, against the Joomla in `/joomla` |
| `composer cs` | phpcs: PSR-12, with Joomla's tabs in `src/` |
| `composer cs-fix` | php-cs-fixer on tests, build and tools |
| `composer audit` | known vulnerabilities in the dependencies |
| `composer build` | the package zip in `build/` |
| `composer install-local` | build, then install into `/joomla` through Joomla's CLI |
| `npx cypress run` | the Cypress specs; copy `cypress.env.json.dist` to `cypress.env.json` first |

CI runs test, analyse, cs, audit and build on every push. Cypress needs the development
site, so it is run by hand: 13 specs, about a minute and a half.

## Releasing

1. Bump `<version>` in `src/category.xml` and add the version to `CHANGELOG.md`.
2. Go through the checklist in [security-review.md](security-review.md) and set its "Last
   full review" line to the new version.
3. Run the Cypress specs on the development site.
4. Commit, and push a tag `v<version>`.

The release workflow then checks the tag against the manifest and the review, runs the
checks, builds the package, checks its contents, attaches it to a GitHub release, and adds
the version to `updates.xml` on main (`tools/add-update.php`), from where sites with the
plugin get the update.

## Known limits

- **Batch move and copy.** com_content's `ArticleModel::batchMove()` loads only the system
  plugins and sends no `onBeforeBatch`; `AdminModel::batch()` loads only the content
  plugins. So a workflow plugin is never asked about a batch. The plugin disables the batch
  category in the list view instead, for all items of the component, also those in
  workflows the plugin doesn't work in. That is in the browser only: a request made by hand
  can still batch-move an item (it needs `core.edit` on it and `core.create` in the target
  category), and a batch copy lands in the chosen category, not the start category.
  Fixing this needs core (the proposed change loads the workflow plugins for a batch and
  sends `onBeforeBatch` from com_content's `batchMove()`) or a separate system plugin.
- **A vetoed transition keeps the chosen category.** The choice is accepted in
  `onContentBeforeSave`; com_content runs the transition after the save
  (`workflowAfterSave()`), and no event follows a transition that another plugin stopped.
- **New items** keep an editable category: the category decides the workflow, and only
  then is the start category known.
- **Moving into a category with the same alias** fails (Joomla's unique alias per
  category); the plugin says so and leaves the item where it is.
- The image handling at publication (copying images out of an author's own media folder)
  is not part of this plugin yet: the folder convention is still to be decided.
