<?php

declare(strict_types=1);

namespace Dusk\Extension\Bundled\ReadingTime;

final class ReadingTime
{
    /** @param list<string> $publishedText */
    public function minutes(array $publishedText): ?int
    {
        $words = 0;
        foreach ($publishedText as $text) {
            // Estimate reading time within the scope of the existing publication limits.
            $count = preg_match_all('/[\p{L}\p{N}]+/u', $text);
            if ($count === false) {
                return null;
            }
            $words += $count;
        }

        return $words === 0 ? null : intdiv($words + 219, 220);
    }
}
