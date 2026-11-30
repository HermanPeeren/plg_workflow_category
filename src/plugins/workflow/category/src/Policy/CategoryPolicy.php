<?php

/**
 * @package     Yepr.Plugin
 * @subpackage  Workflow.category
 *
 * @copyright   Copyright (C) 2026 Yepr, Herman Peeren. All rights reserved.
 * @license     GNU General Public License version 3 or later; see LICENSE.txt
 */

namespace Yepr\Plugin\Workflow\Category\Policy;

// phpcs:disable PSR1.Files.SideEffects
\defined('_JEXEC') or die;
// phpcs:enable PSR1.Files.SideEffects

/**
 * The plugin's decisions about an item's category, without Joomla.
 *
 * In a workflow the plugin works in:
 *
 * - the category is set by transitions, not by editing the item: a category change
 *   in the edit form is undone,
 * - except by a user in one of the transition's "may choose the category" groups,
 *   who saves the item together with that transition: their choice is kept, and the
 *   transition's own category is not applied over it;
 * - the choice can be limited to some categories (and their subcategories);
 * - a new item starts in the start category of its workflow, if one is set.
 */
final class CategoryPolicy
{
	/**
	 * May this user choose the category in this transition?
	 *
	 * @param   array<mixed>  $chooserGroups  The transition's "may choose the category" groups
	 * @param   array<mixed>  $userGroups     The user's groups (all of them, inherited too)
	 */
	public static function mayChoose(array $chooserGroups, array $userGroups): bool
	{
		return array_intersect(self::ints($chooserGroups), self::ints($userGroups)) !== [];
	}

	/**
	 * Is this category one the user may choose?
	 *
	 * @param   int        $categoryId  The chosen category
	 * @param   array<mixed>  $allowed     The categories that may be chosen; empty: all
	 * @param   array<mixed>  $ancestors   The chosen category's parents, up to the root
	 */
	public static function isAllowedChoice(int $categoryId, array $allowed, array $ancestors): bool
	{
		if ($categoryId <= 0) {
			return false;
		}

		$allowed = self::ints($allowed);

		if ($allowed === []) {
			return true;
		}

		if (\in_array($categoryId, $allowed, true)) {
			return true;
		}

		return array_intersect($allowed, self::ints($ancestors)) !== [];
	}

	/**
	 * The category an item gets when it is saved from its edit form.
	 *
	 * @param   int   $original      The category the item has in the database
	 * @param   int   $submitted     The category in the form
	 * @param   bool  $userMayChoose Whether the user may choose it with the transition they save with
	 * @param   bool  $choiceAllowed Whether the submitted category is one they may choose
	 *
	 * @return  int  The category to store
	 */
	public static function categoryOnSave(int $original, int $submitted, bool $userMayChoose, bool $choiceAllowed): int
	{
		if ($submitted === $original || $submitted <= 0) {
			return $original;
		}

		return $userMayChoose && $choiceAllowed ? $submitted : $original;
	}

	/**
	 * The category a transition moves an item to.
	 *
	 * @param   int   $current        The item's category now
	 * @param   int   $transitionCat  The transition's category; 0: none
	 * @param   bool  $userChose      Whether the user chose the category with this transition
	 *
	 * @return  int|null  The new category, or null to leave it as it is
	 */
	public static function categoryOnTransition(int $current, int $transitionCat, bool $userChose): ?int
	{
		if ($userChose || $transitionCat <= 0 || $transitionCat === $current) {
			return null;
		}

		return $transitionCat;
	}

	/**
	 * The start category for a workflow, from the "start categories" parameter.
	 *
	 * @param   mixed  $rows        The subform value: rows with `workflow` and `category`
	 * @param   int    $workflowId  The workflow
	 *
	 * @return  int|null  null when no start category is set for this workflow
	 */
	public static function startCategory(mixed $rows, int $workflowId): ?int
	{
		if (!\is_array($rows) && !\is_object($rows)) {
			return null;
		}

		foreach ((array) $rows as $row) {
			$row = (array) $row;

			if ((int) ($row['workflow'] ?? 0) === $workflowId && (int) ($row['category'] ?? 0) > 0) {
				return (int) $row['category'];
			}
		}

		return null;
	}

	/**
	 * @param   array<mixed>  $values
	 *
	 * @return  list<int>
	 */
	private static function ints(array $values): array
	{
		$ints = [];

		foreach ($values as $value) {
			if (is_numeric($value) && (int) $value > 0) {
				$ints[] = (int) $value;
			}
		}

		return array_values(array_unique($ints));
	}
}
