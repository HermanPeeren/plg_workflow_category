<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Category\Rule;

use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Category\Workflow\WorkflowFilter;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The "included workflows" of the Category plugin:
 *
 * - no workflow both included and excluded (the Workflowlists rule), and
 * - only workflows of components that have categories: the plugin cannot do anything
 *   in the others.
 */
final class CategoryworkflowsRule extends FormRule implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * @param   \SimpleXMLElement  $element  The field
	 * @param   mixed              $value    The field's value
	 * @param   ?string            $group    The field's group (params)
	 * @param   ?Registry          $input    All the submitted data
	 * @param   ?Form              $form     The form
	 *
	 * @return  boolean
	 *
	 * @throws  \UnexpectedValueException
	 */
	public function test(\SimpleXMLElement $element, $value, $group = null, ?Registry $input = null, ?Form $form = null)
	{
		$lists = new WorkflowlistsRule();
		$lists->setDatabase($this->getDatabase());

		if (!$lists->test($element, $value, $group, $input, $form)) {
			return false;
		}

		$ids = (new WorkflowFilter($value, []))->included();

		if ($ids === []) {
			return true;
		}

		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName(['id', 'title', 'extension']))
			->from($db->quoteName('#__workflows'))
			->whereIn($db->quoteName('id'), $ids);

		$without = [];

		foreach ($db->setQuery($query)->loadObjectList() as $workflow) {
			$option = explode('.', (string) $workflow->extension)[0];

			try {
				$component = Factory::getApplication()->bootComponent($option);
			} catch (\Exception) {
				$component = null;
			}

			if (!$component instanceof CategoryServiceInterface) {
				// Joomla shows messages as HTML; a workflow title has no filter of its own.
				$without[] = htmlspecialchars(Text::_((string) $workflow->title) . ' (' . $workflow->extension . ')', ENT_QUOTES, 'UTF-8');
			}
		}

		if ($without !== []) {
			throw new \UnexpectedValueException(Text::sprintf('PLG_WORKFLOW_CATEGORY_WORKFLOWS_WITHOUT_CATEGORIES', implode(', ', $without)));
		}

		return true;
	}
}
