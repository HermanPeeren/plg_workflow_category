<?php

/**
 * For the Cypress specs: an article's category and workflow stage, as JSON.
 *
 *   php tests/cypress/tools/article-state.php <article id> [<site>]
 *   php tests/cypress/tools/article-state.php last [<site>]      # the newest article
 *   php tests/cypress/tools/article-state.php plugin [<site>]    # the plugin's extension id and params
 */

declare(strict_types=1);

$site   = $argv[2] ?? __DIR__ . '/../../../joomla';
$config = $site . '/configuration.php';

if (!is_file($config)) {
    fwrite(STDERR, "No Joomla site at {$site}.\n");
    exit(1);
}

\define('_JEXEC', 1);
require $config;

$c  = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p  = $c->dbprefix;

if (($argv[1] ?? '') === 'plugin') {
    $row = $db->query("SELECT extension_id, enabled, params FROM {$p}extensions WHERE type = 'plugin' AND folder = 'workflow' AND element = 'category'")->fetch_assoc();
    echo json_encode($row) . "\n";
    exit(0);
}

$id = ($argv[1] ?? '') === 'last'
    ? (int) $db->query("SELECT MAX(id) FROM {$p}content")->fetch_row()[0]
    : (int) ($argv[1] ?? 0);

$statement = $db->prepare(
    "SELECT c.id, c.title, c.catid, c.state, a.stage_id, s.workflow_id
       FROM {$p}content c
       LEFT JOIN {$p}workflow_associations a ON a.item_id = c.id AND a.extension = 'com_content.article'
       LEFT JOIN {$p}workflow_stages s ON s.id = a.stage_id
      WHERE c.id = ?"
);
$statement->bind_param('i', $id);
$statement->execute();

echo json_encode($statement->get_result()->fetch_assoc()) . "\n";
