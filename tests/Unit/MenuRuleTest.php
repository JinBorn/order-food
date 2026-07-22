<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\MealMenu\MenuRule;
use App\Shared\Exception\ValidationException;
use PHPUnit\Framework\TestCase;

final class MenuRuleTest extends TestCase
{
    public function testChooseRuleRequiresPositiveCount(): void
    {
        $this->expectException(ValidationException::class);
        MenuRule::create(MenuRule::CHOOSE, 0, null, null);
    }

    public function testCombinationRequiresPositiveMeatAndVegetableCounts(): void
    {
        $this->expectException(ValidationException::class);
        MenuRule::create(MenuRule::MEAT_VEGETABLE, null, 2, 0);
    }

    public function testMainCombinationAllowsMultipleMainCandidates(): void
    {
        $rule = MenuRule::create(MenuRule::MAIN_MEAT_VEGETABLE, null, 2, 1);
        $rule->validateCounts([
            MenuRule::CATEGORY_MAIN => 2,
            MenuRule::CATEGORY_MEAT => 3,
            MenuRule::CATEGORY_VEGETABLE => 1,
        ]);

        self::assertSame('主菜选 1 + 2 荤 + 1 素', $rule->description());
    }

    public function testMainCombinationRequiresAtLeastOneMainCandidate(): void
    {
        $rule = MenuRule::create(MenuRule::MAIN_MEAT_VEGETABLE, null, 1, 1);

        $this->expectException(ValidationException::class);
        $rule->validateCounts([
            MenuRule::CATEGORY_MAIN => 0,
            MenuRule::CATEGORY_MEAT => 1,
            MenuRule::CATEGORY_VEGETABLE => 1,
        ]);
    }

    public function testInsufficientCandidatesCannotPublish(): void
    {
        $rule = MenuRule::create(MenuRule::MEAT_VEGETABLE, null, 2, 1);
        $this->expectException(ValidationException::class);
        $rule->validateCounts([
            MenuRule::CATEGORY_MEAT => 1,
            MenuRule::CATEGORY_VEGETABLE => 2,
        ]);
    }
}
