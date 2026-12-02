<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Category\Rule;

use Joomla\CMS\Factory;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Form\FormRule;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Workflow\Workflow;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Registry\Registry;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The "start categories": one per workflow, and each one a category whose items
 * end up in that workflow (otherwise the start category would move a new item into
 * another workflow).
 */
final class StartcategoriesRule extends FormRule implements DatabaseAwareInterface
{
	use DatabaseAwareTrait;

	/**
	 * @param   \SimpleXMLElement  $element  The field
	 * @param   mixed              $value    The rows: workflow, category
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
		// Form::validate() reads the value from a Registry, which turns the rows into objects.
		if (\is_object($value)) {
			$value = get_object_vars($value);
		}

		if (!\is_array($value) || $value === []) {
			return true;
		}

		$seen = [];

		foreach ($value as $row) {
			$row        = (array) $row;
			$workflowId = (int) ($row['workflow'] ?? 0);
			$categoryId = (int) ($row['category'] ?? 0);

			if ($workflowId <= 0 || $categoryId <= 0) {
				continue;
			}

			if (isset($seen[$workflowId])) {
				throw new \UnexpectedValueException(
					Text::sprintf('PLG_WORKFLOW_CATEGORY_START_CATEGORIES_DOUBLE', $this->workflowTitle($workflowId))
				);
			}

			$seen[$workflowId] = true;

			$extension = $this->workflowExtension($workflowId);

			if (
				$extension === null
				|| $this->categoryExtension($categoryId) !== explode('.', $extension)[0]
				|| $this->workflowOfCategory($extension, $categoryId) !== $workflowId
			) {
				throw new \UnexpectedValueException(
					Text::sprintf('PLG_WORKFLOW_CATEGORY_START_CATEGORIES_WRONG_WORKFLOW', $this->workflowTitle($workflowId))
				);
			}
		}

		return true;
	}

	private function workflowExtension(int $workflowId): ?string
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('extension'))
			->from($db->quoteName('#__workflows'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $workflowId, ParameterType::INTEGER);

		$extension = $db->setQuery($query)->loadResult();

		return \is_string($extension) && $extension !== '' ? $extension : null;
	}

	/**
	 * The component a category belongs to: com_content, ...
	 */
	private function categoryExtension(int $categoryId): ?string
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('extension'))
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $categoryId, ParameterType::INTEGER);

		$extension = $db->setQuery($query)->loadResult();

		return \is_string($extension) ? $extension : null;
	}

	private function workflowTitle(int $workflowId): string
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('title'))
			->from($db->quoteName('#__workflows'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $workflowId, ParameterType::INTEGER);

		// Joomla shows messages as HTML; a workflow title has no filter of its own.
		return htmlspecialchars(Text::_((string) $db->setQuery($query)->loadResult()), ENT_QUOTES, 'UTF-8') . ' (' . $workflowId . ')';
	}

	/**
	 * The workflow a new item in this category gets.
	 */
	private function workflowOfCategory(string $extension, int $categoryId): ?int
	{
		try {
			$workflow = new Workflow($extension, Factory::getApplication());
			$stageId  = (int) $workflow->getDefaultStageByCategory($categoryId);
		} catch (\Exception) {
			return null;
		}

		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('workflow_id'))
			->from($db->quoteName('#__workflow_stages'))
			->where($db->quoteName('id') . ' = :id')
			->bind(':id', $stageId, ParameterType::INTEGER);

		$workflowId = (int) $db->setQuery($query)->loadResult();

		return $workflowId > 0 ? $workflowId : null;
	}
}
