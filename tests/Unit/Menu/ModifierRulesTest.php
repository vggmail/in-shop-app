<?php

namespace Tests\Unit\Menu;

use App\Models\ModifierGroup;
use App\Services\Menu\ModifierRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ModifierRulesTest extends TestCase
{
    public static function choices(): array
    {
        return [
            // min, max, options on sale, chosen, allowed?
            'exactly one, none chosen' => [1, 1, 3, 0, false],
            'exactly one, one chosen' => [1, 1, 3, 1, true],
            'exactly one, two chosen' => [1, 1, 3, 2, false],
            'optional, none' => [0, 3, 5, 0, true],
            'optional, at the maximum' => [0, 3, 5, 3, true],
            'optional, over the maximum' => [0, 3, 5, 4, false],
            'no limit' => [0, null, 9, 9, true],
            'at least two' => [2, null, 4, 1, false],
            'two needed but one left: that one is enough' => [2, 2, 1, 1, true],
            'two needed but one left: it is still needed' => [2, 2, 1, 0, false],
            'needed but all sold out: does not block the item' => [1, 1, 0, 0, true],
        ];
    }

    #[DataProvider('choices')]
    public function test_how_many_may_be_chosen(int $min, ?int $max, int $available, int $picked, bool $allowed): void
    {
        $group = new ModifierGroup(['name' => 'Milk', 'min_select' => $min, 'max_select' => $max]);

        $this->assertSame($allowed, ModifierRules::violation($group, $available, $picked) === null);
    }

    public function test_the_rule_in_words(): void
    {
        $text = fn ($min, $max) => (new ModifierGroup(['min_select' => $min, 'max_select' => $max]))->rule_text;

        $this->assertSame(
            ['Optional', 'Choose up to 3', 'Choose 1', 'Choose 1 to 3', 'Choose at least 2'],
            [$text(0, null), $text(0, 3), $text(1, 1), $text(1, 3), $text(2, null)]
        );
    }
}
