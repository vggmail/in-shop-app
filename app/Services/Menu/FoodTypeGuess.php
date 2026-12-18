<?php

namespace App\Services\Menu;

/**
 * Veg is the default. An item nobody marked must not get the green mark when
 * its name (or its category) clearly says meat, fish or egg.
 */
final class FoodTypeGuess
{
    private const NOT_VEG = 'non[\s_-]?veg(?:etarian)?|nonveg|नॉन[\s-]?वेज';

    private const MEAT = 'chicken|chiken|murgh?|mutton|lamb|keema|kheema|gosht|meat|meatball|beef|pork|ham|bacon|pepperoni|salami|sausage|turkey|duck|'
        .'fish|machh?li|prawn|jhinga|shrimp|crab|tuna|salmon|squid|lobster|seafood|चिकन|मटन|मछली|कीमा';

    private const EGG = 'egg|anda|omelett?e?|अंडा|अंडे|आमलेट';

    /** "Soya Keema", "Veg Chicken": the word before says it is not meat. */
    private const MOCK = '(?:veg|vegan|vegetarian|soya|soy|mock|plant[\s-]based|eggless)';

    public static function for(?string $name, ?string $category = null): string
    {
        $type = self::read((string) $name);
        if ($type !== 'veg' || $category === null) {
            return $type;
        }
        // "Non-Veg Starters" marks its items, "Veg & Non-Veg Pizza" says nothing about them,
        // and "Veg Biryani" is veg wherever it stands
        $veg = '/'.self::word('veg|vegan|vegetarian|paneer').'/iu';

        return preg_match($veg, self::strip((string) $name)) || preg_match($veg, self::strip($category)) ? 'veg' : self::read($category);
    }

    private static function read(string $text): string
    {
        if (preg_match('/'.self::word(self::NOT_VEG).'/iu', $text)) {
            return 'non_veg';
        }
        $text = preg_replace('/'.self::word(self::MOCK.'[\s-]+(?:'.self::MEAT.'|'.self::EGG.')').'/iu', ' ', $text);

        return match (true) {
            (bool) preg_match('/'.self::word(self::MEAT).'/iu', $text) => 'non_veg',
            (bool) preg_match('/'.self::word(self::EGG).'/iu', $text) => 'egg',
            default => 'veg',
        };
    }

    private static function strip(string $text): string
    {
        return preg_replace('/'.self::word(self::NOT_VEG).'/iu', ' ', $text);
    }

    /** Whole words only (also in Hindi), with a plural s: "Eggplant" is no egg, "Hamburger" no ham. */
    private static function word(string $words): string
    {
        return '(?<![\p{L}\p{M}])(?:'.$words.')s?(?![\p{L}\p{M}])';
    }
}
