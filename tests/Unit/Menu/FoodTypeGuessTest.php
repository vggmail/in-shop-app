<?php

namespace Tests\Unit\Menu;

use App\Services\Menu\FoodTypeGuess;
use PHPUnit\Framework\TestCase;

class FoodTypeGuessTest extends TestCase
{
    /** @dataProvider names */
    public function test_reads_the_food_type_from_name_and_category(string $expected, string $name, ?string $category = null): void
    {
        $this->assertSame($expected, FoodTypeGuess::for($name, $category), $name);
    }

    public static function names(): array
    {
        return [
            ['veg', 'Cheese Pizza'], ['veg', 'Cola'], ['veg', ''], ['veg', 'Paneer Tikka', 'Starters'],
            ['non_veg', 'Chicken Burger'], ['non_veg', 'PEPPERONI PIZZA'], ['non_veg', 'Crispy Prawns'], ['non_veg', 'चिकन बिरयानी'],
            ['non_veg', 'Non-Veg Thali'], ['non_veg', 'Nonveg Platter'], ['non_veg', 'Veg & Chicken Combo'],
            ['egg', 'Egg Roll'], ['egg', 'Masala Omelette'], ['egg', 'अंडा करी'], ['non_veg', 'Egg Chicken Roll'],
            // Words that only look like meat or egg
            ['veg', 'Eggplant Curry'], ['veg', 'Eggless Cake'], ['veg', 'Hamburger'], ['veg', 'Soya Keema'], ['veg', 'Veg Chicken Nuggets'],
            // The category helps when the name says nothing
            ['non_veg', 'Biryani Special', 'Non-Veg Main Course'], ['non_veg', 'Lollipop', 'Chicken'],
            ['veg', 'Margherita', 'Veg & Non-Veg Pizza'], ['veg', 'Veg Biryani', 'Chicken'], ['veg', 'Fries', 'Veg Starters'],
        ];
    }
}
