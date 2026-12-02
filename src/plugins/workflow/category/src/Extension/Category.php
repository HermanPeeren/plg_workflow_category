<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Category\Extension;

use Doctrine\Inflector\InflectorFactory;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Categories\CategoryServiceInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\BeforeBatchEvent;
use Joomla\CMS\Event\Model\BeforeSaveEvent;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\View\DisplayEvent;
use Joomla\CMS\Event\Workflow\WorkflowTransitionEvent;
use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Factory\MVCFactoryServiceInterface;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Table\Category as CategoryTable;
use Joomla\CMS\Table\Table;
use Joomla\CMS\Workflow\Workflow;
use Joomla\CMS\Workflow\WorkflowServiceInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Database\ParameterType;
use Joomla\Event\SubscriberInterface;
use Joomla\Registry\Registry;
use Yepr\Plugin\Workflow\Category\Policy\CategoryPolicy;
use Yepr\Plugin\Workflow\Category\Workflow\WorkflowFilterTrait;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * Workflow - Category: transitions set an item's category.
 *
 * In the workflows this plugin works in (see the "included / excluded workflows"
 * parameters):
 *
 * - a transition can move the item to a category;
 * - users in the transition's "may choose the category" groups choose the category
 *   themselves when they save the item with that transition, optionally limited to
 *   some categories;
 * - the category field of the edit form is read-only for everybody else, and a
 *   category change that comes in anyway (another form, a batch move) is undone;
 * - a new item starts in the start category of its workflow, if one is set.
 *
 * In other workflows the plugin does nothing: the category can be edited as usual.
 *
 * Only for components that have categories, and items with a category column.
 */
final class Category extends CMSPlugin implements SubscriberInterface
{
	use DatabaseAwareTrait;
	use WorkflowFilterTrait;

	/**
	 * @var  boolean
	 */
	protected $autoloadLanguage = true;

	/**
	 * Items whose category the user chose in this request, with the transition they
	 * chose it with: the transition then leaves the category alone.
	 *
	 * @var  array<string, int>  "context:id" => transition ID
	 */
	private array $chosenCategory = [];

	/**
	 * @return  array<string, string>
	 */
	public static function getSubscribedEvents(): array
	{
		return [
			'onAfterDisplay'            => 'onAfterDisplay',
			'onBeforeBatch'             => 'onBeforeBatch',
			'onContentBeforeSave'       => 'onContentBeforeSave',
			'onContentPrepareForm'      => 'onContentPrepareForm',
			'onWorkflowAfterTransition' => 'onWorkflowAfterTransition',
		];
	}

	/**
	 * The transition form gets the category actions; the item form a read-only category.
	 */
	public function onContentPrepareForm(PrepareFormEvent $event): void
	{
		$form    = $event->getForm();
		$data    = $event->getData();
		$context = $form->getName();

		if ($context === 'com_workflow.transition') {
			$this->enhanceTransitionForm($form, $data);

			return;
		}

		if ($this->isSupported($context)) {
			$this->adaptItemForm($form, $data, $context);
		}
	}

	/**
	 * Undo a category change the user may not make; give a new item its start category.
	 */
	public function onContentBeforeSave(BeforeSaveEvent $event): void
	{
		$table = $event->getItem();

		if (!$table instanceof Table || !method_exists($table, 'getTypeAlias')) {
			return;
		}

		// The frontend form saves with context "com_content.form": the table knows the item type.
		$context = (string) $table->getTypeAlias();

		if (!$this->isSupported($context)) {
			return;
		}

		$column = $table->getColumnAlias('catid');
		$data   = (array) $event->getData();

		if ($event->getIsNew()) {
			$this->applyStartCategory($table, $column, $context);

			return;
		}

		$pk = (int) $table->{$table->getKeyName()};

		if (!$this->isItemInIncludedWorkflow($context, $pk)) {
			return;
		}

		$original  = $this->storedCategory($table, $pk);
		$submitted = (int) $table->{$column};

		if ($original === null || $submitted === $original) {
			return;
		}

		$transitionId = (int) ($data['transition'] ?? 0);
		$options      = $this->transitionOptions($transitionId, $context, $pk);
		$mayChoose    = $options !== null && $this->userMayChoose($options);
		$allowed      = $options !== null && CategoryPolicy::isAllowedChoice(
			$submitted,
			(array) $options->get('category_choose_categories', []),
			$this->ancestors($submitted)
		) && $this->isUsableCategory($context, $submitted);

		$category = CategoryPolicy::categoryOnSave($original, $submitted, $mayChoose, $allowed);

		if ($category === $submitted) {
			$this->chosenCategory[$context . ':' . $pk] = $transitionId;

			return;
		}

		$table->{$column} = $category;

		$this->app()->enqueueMessage(
			Text::_($mayChoose ? 'PLG_WORKFLOW_CATEGORY_CHOICE_NOT_ALLOWED' : 'PLG_WORKFLOW_CATEGORY_CHANGE_BY_TRANSITION_ONLY'),
			'warning'
		);
	}

	/**
	 * A batch move does not move items that are in a workflow this plugin works in.
	 *
	 * Only effective where workflow plugins are loaded during the batch and the event is
	 * sent. In Joomla 6.2 neither holds for articles: com_content's ArticleModel::batchMove()
	 * loads only the system plugins and sends no onBeforeBatch (a proposed core change does
	 * both). Until then the list view disables the batch category in the browser
	 * (onAfterDisplay()), which is no protection against a hand-made request.
	 */
	public function onBeforeBatch(BeforeBatchEvent $event): void
	{
		$table = $event->getArgument('src');

		if ($event->getArgument('type') !== 'move' || !$table instanceof Table || !method_exists($table, 'getTypeAlias')) {
			return;
		}

		$context = (string) $table->getTypeAlias();

		if (!$this->isSupported($context)) {
			return;
		}

		$pk = (int) $table->{$table->getKeyName()};

		if (!$this->isItemInIncludedWorkflow($context, $pk)) {
			return;
		}

		$original = $this->storedCategory($table, $pk);

		if ($original === null) {
			return;
		}

		$table->{$table->getColumnAlias('catid')} = $original;

		$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_CATEGORY_BATCH_MOVE_SKIPPED', $pk), 'warning');
	}

	/**
	 * The batch category field is disabled in the list view (as core's plugin does).
	 *
	 * Joomla does not load workflow plugins for a batch move, so onBeforeBatch() cannot be
	 * relied on, and the list can hold items of several workflows: the field is disabled
	 * for all of them. Items in other workflows can still be moved in their edit form.
	 */
	public function onAfterDisplay(DisplayEvent $event): void
	{
		if (!$this->app()->isClient('administrator')) {
			return;
		}

		$component = (string) $event->getArgument('extensionName');
		$section   = (string) $event->getArgument('section');

		// The list's context is plural; workflows are about the singular one.
		$singular = InflectorFactory::create()->build()->singularize($section);

		if (!$this->isSupported($component . '.' . $singular)) {
			return;
		}

		$app = $this->app();

		if (!$app instanceof CMSWebApplicationInterface) {
			return;
		}

		$document = $app->getDocument();

		if (!$document instanceof HtmlDocument) {
			return;
		}

		$document->getWebAssetManager()
			->registerAndUseScript(
				'plg_workflow_category.disable-batch',
				'plg_workflow_category/disable-category-batch.js',
				[],
				['defer' => true],
				['core']
			);
	}

	/**
	 * Move the items to the transition's category.
	 */
	public function onWorkflowAfterTransition(WorkflowTransitionEvent $event): void
	{
		$context    = (string) $event->getArgument('extension');
		$transition = $event->getArgument('transition');
		$pks        = (array) $event->getArgument('pks');

		if (!$this->isSupported($context) || !$this->isTransitionIncluded($transition)) {
			return;
		}

		$options = $transition->options instanceof Registry ? $transition->options : new Registry($transition->options ?? '{}');
		$target  = (int) $options->get('category_id', 0);

		if ($target <= 0) {
			return;
		}

		$table = $this->createTable($context);

		if ($table === null) {
			return;
		}

		$column = $table->getColumnAlias('catid');
		$errors = 0;

		foreach ($pks as $pk) {
			$pk = (int) $pk;

			$table->reset();

			if (!$table->load($pk)) {
				$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_CATEGORY_ITEM_NOT_FOUND', $pk), 'warning');
				$errors++;
				continue;
			}

			$userChose = ($this->chosenCategory[$context . ':' . $pk] ?? 0) === (int) $transition->id;
			$category  = CategoryPolicy::categoryOnTransition((int) $table->{$column}, $target, $userChose);

			if ($category === null) {
				continue;
			}

			// The most common reason a move fails, said plainly rather than as "could not be moved".
			if ($this->aliasTakenIn($table, $category)) {
				$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_CATEGORY_ITEM_ALIAS_TAKEN', $pk, $category), 'error');
				$errors++;
				continue;
			}

			$table->{$column} = $category;

			try {
				if (!$table->check() || !$table->store()) {
					$this->app()->enqueueMessage(
						Text::sprintf('PLG_WORKFLOW_CATEGORY_ITEM_UPDATE_FAILED', $pk, $category),
						'error'
					);
					$errors++;
				}
			} catch (\Throwable $e) {
				// The reason (a database error, say) goes to the log, not to the screen.
				Log::add(
					\sprintf('Moving item %d of %s to category %d failed: %s', $pk, $context, $category, $e->getMessage()),
					Log::ERROR,
					'plg_workflow_category'
				);
				$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_CATEGORY_ITEM_UPDATE_FAILED', $pk, $category), 'error');
				$errors++;
			}
		}

		if ($errors > 0) {
			$this->app()->enqueueMessage(Text::plural('PLG_WORKFLOW_CATEGORY_N_ERRORS', $errors), 'warning');
		}
	}

	/**
	 * Does the plugin work for this context?
	 *
	 * The component must use workflows, have categories, and its items a category column;
	 * the component must be allowed by the allowedlist / forbiddenlist parameters.
	 *
	 * @param   string  $context  e.g. com_content.article
	 *
	 * @return  boolean
	 */
	protected function isSupported($context)
	{
		$context = (string) $context;

		if (!$this->checkAllowedAndForbiddenlist($context)) {
			return false;
		}

		$parts = explode('.', $context);

		if (\count($parts) < 2 || $parts[0] === '' || $parts[1] === '') {
			return false;
		}

		try {
			$component = $this->app()->bootComponent($parts[0]);
		} catch (\Exception) {
			return false;
		}

		if (!$component instanceof WorkflowServiceInterface || !$component->isWorkflowActive($context)) {
			return false;
		}

		if (!$component instanceof CategoryServiceInterface) {
			return false;
		}

		$table = $this->createTable($context);

		return $table !== null && $table->hasField($table->getColumnAlias('catid'));
	}

	/**
	 * The category actions, with categories of the workflow's component.
	 *
	 * @param   mixed  $data  The form data
	 */
	private function enhanceTransitionForm(Form $form, mixed $data): void
	{
		$workflow = $this->enhanceWorkflowTransitionForm($form, $data);

		if (!\is_object($workflow)) {
			return;
		}

		$extension = explode('.', (string) $workflow->extension)[0];

		foreach (['category_id', 'category_choose_categories'] as $field) {
			$form->setFieldAttribute($field, 'extension', $extension, 'options');
		}
	}

	/**
	 * The item form: the category is read-only in a workflow this plugin works in,
	 * unless the user may choose it in a transition from the item's current stage.
	 *
	 * @param   mixed  $data  The form data
	 */
	private function adaptItemForm(Form $form, mixed $data, string $context): void
	{
		$table = $this->createTable($context);

		if ($table === null) {
			return;
		}

		$column = $table->getColumnAlias('catid');

		if (!$form->getField($column)) {
			return;
		}

		$id = 0;

		if (\is_object($data) && isset($data->id)) {
			$id = (int) $data->id;
		} elseif (\is_array($data) && isset($data['id'])) {
			$id = (int) $data['id'];
		}

		if ($id === 0) {
			$id = (int) $form->getValue('id');
		}

		if ($id === 0) {
			// A new item: its category decides its workflow, so it stays editable.
			if ($this->hasStartCategories()) {
				$form->setFieldAttribute($column, 'description', 'PLG_WORKFLOW_CATEGORY_NEW_ITEM_START_CATEGORY_NOTE');
			}

			return;
		}

		if (!$this->isItemInIncludedWorkflow($context, $id)) {
			return;
		}

		if ($this->userMayChooseFromCurrentStage($context, $id)) {
			$form->setFieldAttribute($column, 'description', 'PLG_WORKFLOW_CATEGORY_CHOOSE_WITH_TRANSITION_NOTE');

			return;
		}

		$form->setFieldAttribute($column, 'readonly', 'true');
		$form->setFieldAttribute($column, 'description', 'PLG_WORKFLOW_CATEGORY_SET_BY_TRANSITION_NOTE');
	}

	/**
	 * A new item in a workflow with a start category goes there.
	 */
	private function applyStartCategory(Table $table, string $column, string $context): void
	{
		$submitted = (int) $table->{$column};

		if ($submitted <= 0 || !$this->hasStartCategories()) {
			return;
		}

		$workflowId = $this->workflowOfCategory($context, $submitted);

		if ($workflowId === null || !$this->isWorkflowIncluded($workflowId)) {
			return;
		}

		$start = CategoryPolicy::startCategory($this->params->get('start_categories', []), $workflowId);

		if ($start === null || $start === $submitted) {
			return;
		}

		// The start category must lead to the same workflow, or the item would land in another one.
		if ($this->workflowOfCategory($context, $start) !== $workflowId) {
			$this->app()->enqueueMessage(Text::sprintf('PLG_WORKFLOW_CATEGORY_START_CATEGORY_OTHER_WORKFLOW', $start), 'warning');

			return;
		}

		$table->{$column} = $start;
	}

	private function hasStartCategories(): bool
	{
		return !empty((array) $this->params->get('start_categories', []));
	}

	/**
	 * The workflow a new item in this category gets.
	 */
	private function workflowOfCategory(string $context, int $categoryId): ?int
	{
		try {
			$workflow = new Workflow($context, $this->app());
			$stageId  = (int) $workflow->getDefaultStageByCategory($categoryId);
		} catch (\Exception) {
			return null;
		}

		if ($stageId <= 0) {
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

	/**
	 * The category of the item as it is in the database.
	 */
	private function storedCategory(Table $table, int $pk): ?int
	{
		if ($pk <= 0) {
			return null;
		}

		$db     = $this->getDatabase();
		$column = $table->getColumnAlias('catid');
		$key    = $table->getKeyName();
		$query  = $db->createQuery()
			->select($db->quoteName($column))
			->from($db->quoteName($table->getTableName()))
			->where($db->quoteName($key) . ' = :pk')
			->bind(':pk', $pk, ParameterType::INTEGER);

		$value = $db->setQuery($query)->loadResult();

		return $value === null ? null : (int) $value;
	}

	/**
	 * The options of a transition the item can take now, in the item's workflow.
	 */
	private function transitionOptions(int $transitionId, string $context, int $pk): ?Registry
	{
		if ($transitionId <= 0) {
			return null;
		}

		$workflowId = $this->getItemWorkflowId($context, $pk);

		if ($workflowId === null) {
			return null;
		}

		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName(['t.options', 't.from_stage_id']))
			->select($db->quoteName('a.stage_id'))
			->from($db->quoteName('#__workflow_transitions', 't'))
			->join(
				'INNER',
				$db->quoteName('#__workflow_associations', 'a'),
				$db->quoteName('a.extension') . ' = :context AND ' . $db->quoteName('a.item_id') . ' = :pk'
			)
			->where($db->quoteName('t.id') . ' = :id')
			->where($db->quoteName('t.workflow_id') . ' = :workflowId')
			->where($db->quoteName('t.published') . ' = 1')
			->bind(':context', $context)
			->bind(':pk', $pk, ParameterType::INTEGER)
			->bind(':id', $transitionId, ParameterType::INTEGER)
			->bind(':workflowId', $workflowId, ParameterType::INTEGER);

		$row = $db->setQuery($query)->loadObject();

		if (!$row || !\in_array((int) $row->from_stage_id, [-1, (int) $row->stage_id], true)) {
			return null;
		}

		$parts = explode('.', $context);

		if (!$this->app()->getIdentity()?->authorise('core.execute.transition', $parts[0] . '.transition.' . $transitionId)) {
			return null;
		}

		return new Registry((string) $row->options);
	}

	/**
	 * Is the user in one of this transition's "may choose the category" groups?
	 */
	private function userMayChoose(Registry $options): bool
	{
		$user = $this->app()->getIdentity();

		if ($user === null || $user->guest) {
			return false;
		}

		return CategoryPolicy::mayChoose(
			(array) $options->get('category_choose_groups', []),
			$user->getAuthorisedGroups()
		);
	}

	/**
	 * May the user choose the category in any transition from the item's current stage?
	 */
	private function userMayChooseFromCurrentStage(string $context, int $pk): bool
	{
		$db    = $this->getDatabase();
		$query = $db->createQuery()
			->select($db->quoteName('t.id'))
			->from($db->quoteName('#__workflow_transitions', 't'))
			->join(
				'INNER',
				$db->quoteName('#__workflow_associations', 'a'),
				$db->quoteName('a.extension') . ' = :context AND ' . $db->quoteName('a.item_id') . ' = :pk'
			)
			->join('INNER', $db->quoteName('#__workflow_stages', 's'), $db->quoteName('s.id') . ' = ' . $db->quoteName('a.stage_id'))
			->where($db->quoteName('t.workflow_id') . ' = ' . $db->quoteName('s.workflow_id'))
			->where(
				'(' . $db->quoteName('t.from_stage_id') . ' = ' . $db->quoteName('a.stage_id')
				. ' OR ' . $db->quoteName('t.from_stage_id') . ' = -1)'
			)
			->where($db->quoteName('t.published') . ' = 1')
			->bind(':context', $context)
			->bind(':pk', $pk, ParameterType::INTEGER);

		foreach ($db->setQuery($query)->loadColumn() as $transitionId) {
			$options = $this->transitionOptions((int) $transitionId, $context, $pk);

			if ($options !== null && $this->userMayChoose($options)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Can items of this context be put in this category: it exists, belongs to the
	 * component, and is published or unpublished (not archived or trashed)?
	 */
	private function isUsableCategory(string $context, int $categoryId): bool
	{
		if ($categoryId <= 0) {
			return false;
		}

		$extension = explode('.', $context)[0];
		$db        = $this->getDatabase();
		$query     = $db->createQuery()
			->select('COUNT(*)')
			->from($db->quoteName('#__categories'))
			->where($db->quoteName('id') . ' = :id')
			->where($db->quoteName('extension') . ' = :extension')
			->whereIn($db->quoteName('published'), [0, 1])
			->bind(':id', $categoryId, ParameterType::INTEGER)
			->bind(':extension', $extension);

		return (int) $db->setQuery($query)->loadResult() > 0;
	}

	/**
	 * The parents of a category, up to (not including) the root.
	 *
	 * @return  list<int>
	 */
	private function ancestors(int $categoryId): array
	{
		try {
			$path = (new CategoryTable($this->getDatabase()))->getPath($categoryId);
		} catch (\Exception) {
			return [];
		}

		$ids = [];

		foreach ($path as $node) {
			if ((int) $node->id !== $categoryId && (int) $node->parent_id > 0) {
				$ids[] = (int) $node->id;
			}
		}

		return $ids;
	}

	/**
	 * Has another item in this category the same alias as this one?
	 */
	private function aliasTakenIn(Table $table, int $categoryId): bool
	{
		$aliasColumn = $table->getColumnAlias('alias');

		if (!$table->hasField($aliasColumn) || (string) $table->{$aliasColumn} === '') {
			return false;
		}

		$db     = $this->getDatabase();
		$key    = $table->getKeyName();
		$alias  = (string) $table->{$aliasColumn};
		$pk     = (int) $table->{$key};
		$query  = $db->createQuery()
			->select('COUNT(*)')
			->from($db->quoteName($table->getTableName()))
			->where($db->quoteName($aliasColumn) . ' = :alias')
			->where($db->quoteName($table->getColumnAlias('catid')) . ' = :catid')
			->where($db->quoteName($key) . ' <> :pk')
			->bind(':alias', $alias)
			->bind(':catid', $categoryId, ParameterType::INTEGER)
			->bind(':pk', $pk, ParameterType::INTEGER);

		return (int) $db->setQuery($query)->loadResult() > 0;
	}

	/**
	 * The application; the service provider always sets it.
	 */
	private function app(): CMSApplicationInterface
	{
		$app = $this->getApplication();

		if ($app === null) {
			throw new \LogicException('The Workflow - Category plugin has no application.');
		}

		return $app;
	}

	/**
	 * The table of the items in this context: com_content.article → Article.
	 */
	private function createTable(string $context): ?Table
	{
		[$option, $name] = array_pad(explode('.', $context, 2), 2, '');

		try {
			$component = $this->app()->bootComponent($option);

			if (!$component instanceof MVCFactoryServiceInterface) {
				return null;
			}

			$table = $component->getMVCFactory()->createTable(ucfirst($name), 'Administrator');
		} catch (\Exception) {
			return null;
		}

		return $table instanceof Table ? $table : null;
	}
}
