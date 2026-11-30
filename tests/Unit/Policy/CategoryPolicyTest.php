<?php

declare(strict_types=1);

namespace Yepr\Plugin\Workflow\Category\Tests\Unit\Policy;

use PHPUnit\Framework\TestCase;
use Yepr\Plugin\Workflow\Category\Policy\CategoryPolicy;

/**
 * Who sets an item's category, and to what.
 */
final class CategoryPolicyTest extends TestCase
{
    public function testAUserInAChooserGroupMayChoose(): void
    {
        self::assertTrue(CategoryPolicy::mayChoose(['5', '8'], [1, 2, 8]));
    }

    public function testAUserInNoChooserGroupMayNotChoose(): void
    {
        self::assertFalse(CategoryPolicy::mayChoose(['5', '8'], [1, 2, 3]));
    }

    public function testNoChooserGroupsMeansNobodyChooses(): void
    {
        self::assertFalse(CategoryPolicy::mayChoose([], [1, 2, 8]));
        self::assertFalse(CategoryPolicy::mayChoose([''], [1, 2, 8]));
    }

    public function testAnyCategoryMayBeChosenWhenNoneAreListed(): void
    {
        self::assertTrue(CategoryPolicy::isAllowedChoice(12, [], [2]));
    }

    public function testAListedCategoryOrASubcategoryOfOneMayBeChosen(): void
    {
        self::assertTrue(CategoryPolicy::isAllowedChoice(12, ['12'], [2]));
        self::assertTrue(CategoryPolicy::isAllowedChoice(14, ['12'], [12, 2]), 'subcategory of 12');
        self::assertFalse(CategoryPolicy::isAllowedChoice(15, ['12'], [3, 2]));
    }

    public function testNoCategoryIsNoChoice(): void
    {
        self::assertFalse(CategoryPolicy::isAllowedChoice(0, [], []));
    }

    public function testAnUnchangedCategoryStays(): void
    {
        self::assertSame(7, CategoryPolicy::categoryOnSave(7, 7, false, false));
    }

    public function testAChangeWithoutTheRightIsUndone(): void
    {
        self::assertSame(7, CategoryPolicy::categoryOnSave(7, 9, false, true));
    }

    public function testAChangeToACategoryThatMayNotBeChosenIsUndone(): void
    {
        self::assertSame(7, CategoryPolicy::categoryOnSave(7, 9, true, false));
    }

    public function testAChooserKeepsTheirChoice(): void
    {
        self::assertSame(9, CategoryPolicy::categoryOnSave(7, 9, true, true));
    }

    public function testAnEmptySubmittedCategoryKeepsTheOriginal(): void
    {
        self::assertSame(7, CategoryPolicy::categoryOnSave(7, 0, true, true));
    }

    public function testATransitionMovesTheItemToItsCategory(): void
    {
        self::assertSame(9, CategoryPolicy::categoryOnTransition(7, 9, false));
    }

    public function testATransitionWithoutCategoryLeavesTheItem(): void
    {
        self::assertNull(CategoryPolicy::categoryOnTransition(7, 0, false));
    }

    public function testATransitionToTheSameCategoryChangesNothing(): void
    {
        self::assertNull(CategoryPolicy::categoryOnTransition(9, 9, false));
    }

    public function testATransitionLeavesTheCategoryTheUserChose(): void
    {
        self::assertNull(CategoryPolicy::categoryOnTransition(11, 9, true));
    }

    public function testTheStartCategoryOfAWorkflow(): void
    {
        $rows = [
            'start_categories0' => ['workflow' => '1', 'category' => '20'],
            'start_categories1' => (object) ['workflow' => '3', 'category' => '30'],
        ];

        self::assertSame(20, CategoryPolicy::startCategory($rows, 1));
        self::assertSame(30, CategoryPolicy::startCategory((object) $rows, 3));
        self::assertNull(CategoryPolicy::startCategory($rows, 2));
    }

    public function testNoStartCategories(): void
    {
        self::assertNull(CategoryPolicy::startCategory(null, 1));
        self::assertNull(CategoryPolicy::startCategory('', 1));
        self::assertNull(CategoryPolicy::startCategory([['workflow' => '1', 'category' => '']], 1));
    }
}
