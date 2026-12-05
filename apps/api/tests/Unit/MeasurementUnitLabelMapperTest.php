<?php

namespace Tests\Unit;

use App\Services\Settings\MeasurementUnitLabelMapper;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MeasurementUnitLabelMapperTest extends TestCase
{
    public function test_it_maps_localized_labels_and_moves_unknown_units_to_notes(): void
    {
        $mapper = new MeasurementUnitLabelMapper;

        $units = ['pf', 'tsp', 'tbsp', 'cup', 'fl_oz', 'bunch', 'Prise'];
        self::assertSame(['unit' => 'tsp', 'note' => null], $mapper->map('TL', null, 'de', $units));
        self::assertSame(['unit' => 'tbsp', 'note' => null], $mapper->map('EL', null, 'de', $units));
        self::assertSame(['unit' => 'cup', 'note' => null], $mapper->map('Tasse', null, 'de', $units));
        self::assertSame(['unit' => 'pf', 'note' => null], $mapper->map('Pf.', null, 'de', $units));
        self::assertSame(['unit' => 'fl_oz', 'note' => null], $mapper->map('fl. oz.', null, 'de', $units));
        self::assertSame(['unit' => 'bunch', 'note' => null], $mapper->map('bunch', null, 'de', $units));
        self::assertSame(['unit' => 'Prise', 'note' => null], $mapper->map('Prise', null, 'en', $units));
        self::assertSame(['unit' => 'piece', 'note' => null], $mapper->map('Stk.', null, 'de', ['g', 'piece']));
        self::assertSame(['unit' => 'bunch', 'note' => null], $mapper->map('Bund', null, 'de', ['g', 'bunch']));
        self::assertSame(['unit' => 'pinch', 'note' => null], $mapper->map('Prise', null, 'de', ['g', 'pinch']));
        self::assertSame(['unit' => null, 'note' => 'Einheit prüfen: TL'], $mapper->map('TL', null, 'de', ['g']));
        self::assertSame(['unit' => null, 'note' => 'to taste · Check unit: pinch'], $mapper->map('pinch', 'to taste', 'en', ['g']));
        self::assertSame(['unit' => null, 'note' => 'Einheit prüfen: Prise'], $mapper->map('pinch', null, 'de', ['g']));
        $existingNote = str_repeat('x', 159);
        self::assertSame(['unit' => null, 'note' => $existingNote.' · Check unit: pinch'], $mapper->map('pinch', $existingNote, 'en', ['g']));
    }

    public function test_it_refuses_to_truncate_notes_when_a_review_marker_would_exceed_the_limit(): void
    {
        $this->expectException(ValidationException::class);
        (new MeasurementUnitLabelMapper)->map('pinch', str_repeat('x', 255), 'en', ['g']);
    }
}
