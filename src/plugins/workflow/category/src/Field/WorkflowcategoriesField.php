<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Category\Field;

use Joomla\CMS\Form\Field\GroupedlistField;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The categories of every component that has workflows, grouped by component, for the
 * "start categories" parameter (the plugin's configuration is not tied to one component).
 */
final class WorkflowcategoriesField extends GroupedlistField
{
	/**
	 * @var  string
	 */
	protected $type = 'Workflowcategories';

	/**
	 * @return  array<string, array<int, object>>
	 */
	protected function getGroups()
	{
		$groups = parent::getGroups();

		try {
			$db = $this->getDatabase();

			$extensions = $db->createQuery()
				->select('DISTINCT ' . $db->quoteName('extension'))
				->from($db->quoteName('#__workflows'));

			$options = [];

			foreach ($db->setQuery($extensions)->loadColumn() as $extension) {
				$options[] = explode('.', (string) $extension)[0];
			}

			$options = array_values(array_unique($options));

			if ($options === []) {
				return $groups;
			}

			$query = $db->createQuery()
				->select($db->quoteName(['id', 'title', 'level', 'extension', 'published']))
				->from($db->quoteName('#__categories'))
				->whereIn($db->quoteName('extension'), $options, \Joomla\Database\ParameterType::STRING)
				->where($db->quoteName('published') . ' IN (0, 1)')
				->order($db->quoteName(['extension', 'lft']));

			$rows = $db->setQuery($query)->loadObjectList();
		} catch (\Exception) {
			return $groups;
		}

		foreach ($rows as $row) {
			$group = Text::_(strtoupper((string) $row->extension));
			$text  = str_repeat('- ', max(0, (int) $row->level - 1)) . $row->title;

			if ((int) $row->published === 0) {
				$text .= ' [' . Text::_('JUNPUBLISHED') . ']';
			}

			$groups[$group][] = HTMLHelper::_('select.option', (string) (int) $row->id, $text);
		}

		return $groups;
	}
}
