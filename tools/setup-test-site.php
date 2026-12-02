<?php

/**
 * Set up the development site for the Cypress specs.
 *
 *   php tools/setup-test-site.php            # ./joomla
 *   php tools/setup-test-site.php ../site
 *
 * Creates, once (it is safe to run again):
 *
 * - workflows switched on for articles;
 * - a workflow "Editorial [test]" with the stages Draft, Review and Published, and the
 *   transitions Submit (→ Review category), Publish (→ Published category; Super Users
 *   may choose a category under "Editorial [test]") and Back to Draft (→ Draft);
 * - the categories "Editorial [test]" (which uses that workflow) with Draft, Review,
 *   Published and Blog under it;
 * - the plugin, enabled, working only in "Editorial [test]", with Draft as its start
 *   category.
 *
 * The Basic Workflow and the Uncategorised category stay as they are: there the plugin
 * must do nothing. Prints the IDs as JSON, for the specs (tests/cypress/fixtures/site.json).
 *
 * Only for a development site: it writes to the database directly.
 */

declare(strict_types=1);

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Category;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

$site = realpath($argv[1] ?? \dirname(__DIR__) . '/joomla');

if ($site === false || !is_file($site . '/configuration.php')) {
    fwrite(STDERR, "No Joomla site there.\n");
    exit(1);
}

\define('_JEXEC', 1);
\define('JPATH_BASE', $site);

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

$container = Factory::getContainer();
$container->alias('session', 'session.cli')
    ->alias('JSession', 'session.cli')
    ->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\Session::class, 'session.cli')
    ->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

Factory::$application = $container->get(\Joomla\Console\Application::class);

/** @var DatabaseInterface $db */
$db  = $container->get(DatabaseInterface::class);
$now = Factory::getDate()->toSql();

/**
 * The ID of the row with this title, or 0.
 */
$find = static function (string $table, string $title, array $where = []) use ($db): int {
    $query = $db->createQuery()
        ->select($db->quoteName('id'))
        ->from($db->quoteName($table))
        ->where($db->quoteName('title') . ' = :title')
        ->bind(':title', $title);

    foreach ($where as $column => $value) {
        $query->where($db->quoteName($column) . ' = ' . (int) $value);
    }

    return (int) $db->setQuery($query)->loadResult();
};

$insert = static function (string $table, array $row) use ($db): int {
    $object = new stdClass();

    foreach ($row as $column => $value) {
        $object->{$column} = $value;
    }

    $db->insertObject($table, $object);

    return (int) $db->insertid();
};

// Workflows on for articles.
$query = $db->createQuery()
    ->select($db->quoteName(['extension_id', 'params']))
    ->from($db->quoteName('#__extensions'))
    ->where($db->quoteName('element') . ' = ' . $db->quote('com_content'))
    ->where($db->quoteName('type') . ' = ' . $db->quote('component'));
$content = $db->setQuery($query)->loadObject();
$params  = new Registry($content->params);
$params->set('workflow_enabled', 1);
$row = (object) ['extension_id' => $content->extension_id, 'params' => $params->toString()];
$db->updateObject('#__extensions', $row, 'extension_id');

// The workflow and its stages.
$workflowId = $find('#__workflows', 'Editorial [test]');

if ($workflowId === 0) {
    $workflowId = $insert('#__workflows', [
        'asset_id' => 0, 'published' => 1, 'title' => 'Editorial [test]', 'description' => '',
        'extension' => 'com_content.article', 'default' => 0, 'ordering' => 2,
        'created' => $now, 'created_by' => 0, 'modified' => $now, 'modified_by' => 0,
    ]);
}

$stages = [];

foreach (['Draft' => 1, 'Review' => 0, 'Published' => 0] as $title => $default) {
    $stages[$title] = $find('#__workflow_stages', $title, ['workflow_id' => $workflowId])
        ?: $insert('#__workflow_stages', [
            'asset_id' => 0, 'ordering' => \count($stages) + 1, 'workflow_id' => $workflowId, 'published' => 1,
            'title' => $title, 'description' => '', 'default' => $default,
        ]);
}

// The categories.
$category = static function (string $title, int $parentId, array $params) use ($db, $find): int {
    $id = $find('#__categories', $title, ['parent_id' => $parentId]);

    if ($id > 0) {
        return $id;
    }

    $table = new Category($db);
    $table->setLocation($parentId, 'last-child');
    $table->bind([
        'title'       => $title,
        'alias'       => strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', '-', $title), '-')),
        'extension'   => 'com_content',
        'published'   => 1,
        'access'      => 1,
        'language'    => '*',
        'description' => '',
        'params'      => json_encode($params),
        'metadata'    => '{}',
    ]);

    if (!$table->check() || !$table->store()) {
        throw new RuntimeException('Category ' . $title . ' could not be stored.');
    }

    $table->rebuildPath($table->id);

    return (int) $table->id;
};

$editorial  = $category('Editorial [test]', 1, ['workflow_id' => (string) $workflowId]);
$categories = ['Editorial' => $editorial];

foreach (['Draft', 'Review', 'Published', 'Blog'] as $title) {
    $categories[$title] = $category($title, $editorial, ['workflow_id' => 'inherit']);
}

$categories['Uncategorised'] = 2;

// A trashed category under Editorial: within the categories to choose from, but not usable.
$categories['Trashed'] = $category('Trashed [test]', $editorial, ['workflow_id' => 'inherit']);
$db->setQuery(
    $db->createQuery()
        ->update($db->quoteName('#__categories'))
        ->set($db->quoteName('published') . ' = -2')
        ->where($db->quoteName('id') . ' = ' . (int) $categories['Trashed'])
)->execute();

// Another category in the Basic Workflow, to move articles to.
$categories['Other'] = $category('Other [test]', 1, ['workflow_id' => 'use_default']);

// The transitions.
$transitions = [
    'Submit [test]' => [
        $stages['Draft'], $stages['Review'],
        ['publishing' => '0', 'category_id' => (string) $categories['Review']],
    ],
    'Publish [test]' => [
        $stages['Review'], $stages['Published'],
        [
            'publishing'                 => '1',
            'category_id'                => (string) $categories['Published'],
            'category_choose_groups'     => ['8'],
            'category_choose_categories' => [(string) $categories['Editorial']],
        ],
    ],
    'Back to Draft [test]' => [
        -1, $stages['Draft'],
        ['publishing' => '0', 'category_id' => (string) $categories['Draft']],
    ],
];

$transitionIds = [];

foreach ($transitions as $title => [$from, $to, $options]) {
    $id = $find('#__workflow_transitions', $title, ['workflow_id' => $workflowId]);

    if ($id === 0) {
        $id = $insert('#__workflow_transitions', [
            'asset_id' => 0, 'ordering' => \count($transitionIds) + 1, 'workflow_id' => $workflowId, 'published' => 1,
            'title' => $title, 'description' => '', 'from_stage_id' => $from, 'to_stage_id' => $to,
            'options' => json_encode($options),
        ]);
    } else {
        $row = (object) ['id' => $id, 'options' => json_encode($options)];
        $db->updateObject('#__workflow_transitions', $row, 'id');
    }

    $transitionIds[$title] = $id;
}

// The plugin: enabled, only in the Editorial workflow, Draft as start category.
$pluginParams = new Registry([
    'workflows_included' => [(string) $workflowId],
    'workflows_excluded' => [],
    'start_categories'   => ['start_categories0' => ['workflow' => (string) $workflowId, 'category' => (string) $categories['Draft']]],
]);

$pluginJson = $pluginParams->toString();
$query      = $db->createQuery()
    ->update($db->quoteName('#__extensions'))
    ->set($db->quoteName('enabled') . ' = 1')
    ->set($db->quoteName('params') . ' = :params')
    ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
    ->where($db->quoteName('folder') . ' = ' . $db->quote('workflow'))
    ->where($db->quoteName('element') . ' = ' . $db->quote('category'))
    ->bind(':params', $pluginJson, ParameterType::STRING);
$db->setQuery($query)->execute();

echo json_encode([
    'workflow'    => $workflowId,
    'stages'      => $stages,
    'categories'  => $categories,
    'transitions' => $transitionIds,
], JSON_PRETTY_PRINT) . "\n";
