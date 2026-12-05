<?php

namespace App\Services\Settings;

use Illuminate\Validation\ValidationException;

class MeasurementUnitLabelMapper
{
    private const LABELS = [
        'pf' => ['pf.', 'pf.'],
        'tsp' => ['tsp', 'tl'],
        'tbsp' => ['tbsp', 'el'],
        'cup' => ['cup', 'tasse'],
        'fl_oz' => ['fl oz', 'fl. oz.'],
        'piece' => ['piece', 'pieces', 'pc', 'pcs', 'stk', 'stk.', 'stück', 'stücke'],
        'bunch' => ['bunch', 'bunches', 'bund', 'bünde', 'bündel'],
        'pinch' => ['pinch', 'pinches', 'prise', 'prisen'],
    ];

    /** @return array{unit: ?string, note: ?string} */
    public function map(?string $unit, ?string $note, string $language, array $units): array
    {
        $text = trim((string) $unit);
        if ($text === '') {
            return ['unit' => null, 'note' => $note];
        }

        foreach ($units as $key) {
            if (mb_strtolower($text) === mb_strtolower($key)) {
                return ['unit' => $key, 'note' => $note];
            }
            $normalizedKey = mb_strtolower($key);
            if (isset(self::LABELS[$normalizedKey]) && in_array(mb_strtolower($text), self::LABELS[$normalizedKey], true)) {
                return ['unit' => $key, 'note' => $note];
            }
        }

        $legacyLabel = match (mb_strtolower($text)) {
            'piece', 'pieces', 'pc', 'pcs', 'stk', 'stk.', 'stück', 'stücke' => $language === 'de' ? 'Stk.' : 'pc',
            'bunch', 'bunches', 'bund', 'bünde', 'bündel' => $language === 'de' ? 'Bund' : 'bunch',
            'pinch', 'pinches', 'prise', 'prisen' => $language === 'de' ? 'Prise' : 'pinch',
            default => $text,
        };
        $marker = ($language === 'de' ? 'Einheit prüfen: ' : 'Check unit: ').$legacyLabel;
        $separator = $note !== null && $note !== '' ? ' · ' : '';
        $mappedNote = ($note !== null && $note !== '' ? $note : '').$separator.$marker;
        if (mb_strlen($mappedNote) > 255) {
            throw ValidationException::withMessages([
                'note' => $language === 'de'
                    ? 'Die Notiz ist zu lang, um den Einheiten-Prüfhinweis anzufügen.'
                    : 'The note is too long to append the unit review marker.',
            ]);
        }

        return ['unit' => null, 'note' => $mappedNote];
    }
}
