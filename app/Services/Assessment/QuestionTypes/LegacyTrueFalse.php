<?php

namespace App\Services\Assessment\QuestionTypes;

/**
 * Đúng / Sai as versions published before đợt 2 froze it: two choices Đúng, Sai and `{"option_keys":[n]}`. Not a type
 * of its own: TrueFalse hands such version questions here, so they are taken and graded exactly as before.
 */
final class LegacyTrueFalse extends ChoiceType
{
    public function key(): string
    {
        return 'true_false';
    }
}
